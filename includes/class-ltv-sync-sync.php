<?php
defined( 'ABSPATH' ) || exit;

/**
 * Sync engine: pulls wealth-market entities from the API and creates / updates
 * matching `wealth-market` CPT posts.
 *
 * Uses Action Scheduler for batching when available.
 */
class LTV_Sync_Sync {

    private $api;
    private $logger;

    // Action Scheduler hook
    const ACTION_PROCESS_BATCH = 'ltv_sync_process_batch';

    // Batch size — keep small for the wealth-market dataset which is relatively low-volume.
    const BATCH_SIZE = 20;

    // Option keys
    const OPTION_IS_PROCESSING = 'ltv_sync_is_processing';
    const OPTION_STOP          = 'ltv_sync_stop';
    const OPTION_TOTAL         = 'ltv_sync_total';
    const OPTION_PROCESSED     = 'ltv_sync_processed';
    const OPTION_LAST_SYNC     = 'ltv_sync_last_sync';

    // Post meta keys
    const META_EXTERNAL_ID    = '_ltv_wm_id';                 // remote API id
    const META_BG_URL         = '_ltv_wm_background_url';     // remembered background URL
    const META_LOGO_URL       = '_ltv_wm_logo_url';           // remembered logo URL
    const META_LOGO_ATT_ID    = '_ltv_wm_logo_attachment_id';
    const META_ENTITY_DATA    = '_ltv_wm_entity_data';        // raw item snapshot (debug)

    // ACF fields (we set both `meta` and the ACF underscored partner key
    // so values are visible whether or not ACF is active).
    const ACF_IS_FEATURED       = 'is_featured';
    const ACF_BOOKING_TYPE      = 'booking_type';
    const ACF_MEMBER_RATE       = 'member_rate';
    const ACF_STANDARD_RATE     = 'standard_rate';
    const ACF_REDEMPTION_CODE   = 'redemption_code';
    const ACF_BOOKINGS_REMAIN   = 'bookings_remaining';
    const ACF_LOCATION          = 'location';
    const ACF_TAGS              = 'entity_tags';
    const ACF_WEBSITE           = 'website';
    const ACF_SECONDARY_LABEL   = 'secondary_label';
    const ACF_CTA_LABEL         = 'cta_label';
    const ACF_EXPIRES_AT        = 'expires_at';

    public function __construct( $api, $logger ) {
        $this->api    = $api;
        $this->logger = $logger;

        add_action( self::ACTION_PROCESS_BATCH, array( $this, 'process_batch' ), 10, 1 );
    }

    /**
     * Entry point — invoked manually or by the scheduled hook.
     *
     * @param string $source 'manual' (default) or 'scheduled'. Scheduled runs are
     *                       skipped when the `enable_scheduled_sync` setting is off.
     */
    public function start_sync( $source = 'manual' ) {

        if ( 'scheduled' === $source ) {
            $settings = get_option( LTV_Sync_Config::OPTION_KEY, array() );
            $enabled  = array_key_exists( 'enable_scheduled_sync', $settings )
                ? (bool) $settings['enable_scheduled_sync']
                : true; // default ON
            if ( ! $enabled ) {
                $this->logger->info( 'Sync: Scheduled run skipped — auto-sync is disabled in settings.' );
                return;
            }
        }

        // Guard against duplicate runs. If the flag is stuck (older than 10 minutes
        // without progress), treat it as stale and clear it.
        if ( get_option( self::OPTION_IS_PROCESSING, false ) ) {
            $last_sync_raw = get_option( self::OPTION_LAST_SYNC, '' );
            $last_sync_ts  = is_numeric( $last_sync_raw ) ? (int) $last_sync_raw : strtotime( $last_sync_raw . ' UTC' );
            $stale_after   = 10 * MINUTE_IN_SECONDS;
            $looks_stale   = ! $last_sync_ts || ( time() - $last_sync_ts ) > $stale_after;

            $has_pending = false;
            if ( function_exists( 'as_get_scheduled_actions' ) ) {
                $pending = as_get_scheduled_actions( array(
                    'hook'   => self::ACTION_PROCESS_BATCH,
                    'status' => array( 'pending', 'in-progress' ),
                ), 'ids' );
                $has_pending = ! empty( $pending );
            }

            if ( $has_pending && ! $looks_stale ) {
                $this->logger->warning( 'Sync skipped — already in progress.' );
                return;
            }

            $this->logger->warning( sprintf(
                'Sync: Clearing stale processing flag (has_pending=%s, looks_stale=%s).',
                $has_pending ? 'yes' : 'no',
                $looks_stale ? 'yes' : 'no'
            ) );
            update_option( self::OPTION_IS_PROCESSING, false );

            if ( function_exists( 'as_unschedule_all_actions' ) ) {
                as_unschedule_all_actions( self::ACTION_PROCESS_BATCH );
            }
        }

        $this->logger->info( 'Sync: Starting...' );

        update_option( self::OPTION_IS_PROCESSING, true );
        update_option( self::OPTION_STOP,          false );
        update_option( self::OPTION_PROCESSED,     0 );

        $items = $this->api->get_all_items();

        if ( is_wp_error( $items ) ) {
            $this->logger->error( 'Sync: Failed to fetch items.', array( 'error' => $items->get_error_message() ) );
            update_option( self::OPTION_IS_PROCESSING, false );
            return;
        }

        $total = count( $items );
        update_option( self::OPTION_TOTAL, $total );
        update_option( self::OPTION_LAST_SYNC, time() ); // stamp now; refreshed on completion
        $this->logger->info( "Sync: Total entities to process: {$total}" );

        if ( 0 === $total ) {
            $this->logger->info( 'Sync: No entities returned. Nothing to process.' );
            update_option( self::OPTION_IS_PROCESSING, false );
            update_option( self::OPTION_LAST_SYNC, time() );
            return;
        }

        // If Action Scheduler is available, batch & enqueue.
        if ( function_exists( 'as_enqueue_async_action' ) ) {
            $batches = array_chunk( $items, self::BATCH_SIZE );
            foreach ( $batches as $batch ) {
                as_enqueue_async_action(
                    self::ACTION_PROCESS_BATCH,
                    array( 'batch_data' => $batch ),
                    'ltv-sync'
                );
            }
            $this->logger->info( sprintf( 'Sync: Enqueued %d batches.', count( $batches ) ) );
        } else {
            // No Action Scheduler — process inline (fine for small datasets).
            $this->logger->info( 'Sync: Action Scheduler not available. Running inline.' );
            $this->process_batch( $items );
        }
    }

    /**
     * Process a chunk of items. Called either by Action Scheduler or inline.
     */
    public function process_batch( $batch_data ) {
        if ( get_option( self::OPTION_STOP, false ) ) {
            $this->logger->info( 'Sync: Batch skipped — sync was cancelled.' );
            $this->cleanup_after_sync();
            return;
        }

        $processed = (int) get_option( self::OPTION_PROCESSED, 0 );
        $stats     = array( 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0 );

        foreach ( $batch_data as $item ) {
            try {
                $result = $this->create_or_update_entity( $item );
                $stats[ $result ] = ( $stats[ $result ] ?? 0 ) + 1;
            } catch ( \Exception $e ) {
                $stats['errors']++;
                $this->logger->error( 'Sync: Entity processing failed.', array(
                    'item_id' => $item['id'] ?? 'unknown',
                    'error'   => $e->getMessage(),
                ) );
            }

            $processed++;
            update_option( self::OPTION_PROCESSED, $processed );
        }

        $this->logger->info( 'Sync: Batch complete.', $stats );

        $total = (int) get_option( self::OPTION_TOTAL, 0 );
        if ( $processed >= $total ) {
            $this->complete_sync();
        }
    }

    /**
     * Create or update one wealth-market post from an API item.
     */
    private function create_or_update_entity( $data ) {
        $external_id = $data['id']         ?? '';
        $name        = $data['entityName'] ?? '';

        if ( empty( $external_id ) || empty( $name ) ) {
            $this->logger->warning( 'Sync: Skipped item — missing id or entityName.', array(
                'external_id' => $external_id,
            ) );
            return 'skipped';
        }

        // `publish: false` items should NOT appear on the site — unpublish if we have one.
        $is_published = isset( $data['publish'] ) ? (bool) $data['publish'] : true;

        $existing_id = $this->find_existing_by_external_id( $external_id );
        $is_new      = empty( $existing_id );

        if ( ! $is_published && $existing_id ) {
            wp_update_post( array( 'ID' => $existing_id, 'post_status' => 'draft' ) );
            $this->logger->info( "Sync: Unpublished entity (publish=false) '{$name}' (Post ID: {$existing_id})." );
            return 'updated';
        }

        if ( ! $is_published ) {
            return 'skipped';
        }

        $post_data = array(
            'post_type'   => LTV_Sync_CPT::POST_TYPE,
            'post_title'  => sanitize_text_field( $name ),
            'post_status' => 'publish',
        );

        $had_featured_flag = defined( 'LTV_SYNC_BYPASS_FEATURED' );
        if ( ! $had_featured_flag ) {
            define( 'LTV_SYNC_BYPASS_FEATURED', true );
        }

        if ( $is_new ) {
            $post_id = wp_insert_post( $post_data, true );
            if ( is_wp_error( $post_id ) ) {
                throw new \Exception( $post_id->get_error_message() );
            }
            $this->logger->info( "Sync: Created entity '{$name}' (Post ID: {$post_id})." );
        } else {
            $post_data['ID'] = $existing_id;
            $post_id         = wp_update_post( $post_data, true );
            if ( is_wp_error( $post_id ) ) {
                throw new \Exception( $post_id->get_error_message() );
            }
        }

        // External id pointer
        update_post_meta( $post_id, self::META_EXTERNAL_ID, (string) $external_id );

        // Apply all meta / ACF mappings
        $this->apply_acf_fields( $post_id, $data );

        // Categories + primary category
        $this->apply_categories( $post_id, $data );

        // Featured image = backgroundUrl
        if ( ! empty( $data['backgroundUrl'] ) ) {
            $this->sideload_featured_image( $post_id, $data['backgroundUrl'], $name );
        }

        // Logo image (separate)
        if ( ! empty( $data['logoUrl'] ) ) {
            $this->sideload_logo( $post_id, $data['logoUrl'], $name );
        }

        // Snapshot raw payload for debugging
        update_post_meta( $post_id, self::META_ENTITY_DATA, wp_json_encode( $data ) );

        return $is_new ? 'created' : 'updated';
    }

    /**
     * Set ACF + raw meta values from the API payload.
     * Writes both formats — works whether or not ACF is active.
     */
    private function apply_acf_fields( $post_id, $data ) {
        $map = array(
            self::ACF_IS_FEATURED     => ! empty( $data['isFeatured'] ) ? 1 : 0,
            self::ACF_BOOKING_TYPE    => $this->normalize_booking_type( $data['bookingType'] ?? '' ),
            self::ACF_MEMBER_RATE     => isset( $data['memberRate'] )   ? (float) $data['memberRate']   : '',
            self::ACF_STANDARD_RATE   => isset( $data['standardRate'] ) ? (float) $data['standardRate'] : '',
            self::ACF_REDEMPTION_CODE => $data['redemptionCode'] ?? '',
            self::ACF_BOOKINGS_REMAIN => isset( $data['bookingsRemaining'] ) ? (int) $data['bookingsRemaining'] : '',
            self::ACF_LOCATION        => $data['location']        ?? '',
            self::ACF_TAGS            => isset( $data['tags'] ) && is_array( $data['tags'] ) ? implode( '|', $data['tags'] ) : '',
            self::ACF_WEBSITE         => $data['website']         ?? '',
            self::ACF_SECONDARY_LABEL => $data['secondaryLabel']  ?? '',
            self::ACF_CTA_LABEL       => $data['ctaLabel']        ?? '',
            self::ACF_EXPIRES_AT      => $this->normalize_expires_at( $data['expiresAt'] ?? '' ),
        );

        foreach ( $map as $key => $value ) {
            if ( function_exists( 'update_field' ) ) {
                update_field( $key, $value, $post_id );
            } else {
                update_post_meta( $post_id, $key, $value );
            }
        }
    }

    /**
     * Map a free-form bookingType string to one of: rooms | bookings | session.
     */
    private function normalize_booking_type( $raw ) {
        $raw = strtolower( trim( (string) $raw ) );
        if ( in_array( $raw, array( 'room', 'rooms' ),     true ) ) return 'rooms';
        if ( in_array( $raw, array( 'session', 'sessions' ), true ) ) return 'session';
        return 'bookings'; // default
    }

    /**
     * Accept ISO 8601 (`"2026-05-29T14:30:00Z"`), datetime string, or unix int.
     * Store as a unix timestamp for consistent reads — `0` for empty / invalid.
     */
    private function normalize_expires_at( $raw ) {
        if ( empty( $raw ) ) return 0;
        if ( is_numeric( $raw ) ) return (int) $raw;
        $ts = strtotime( (string) $raw );
        return $ts ? $ts : 0;
    }

    /**
     * Assign taxonomy terms and set the primary category.
     */
    private function apply_categories( $post_id, $data ) {
        $primary    = strtolower( trim( $data['primaryCategory'] ?? '' ) );
        $categories = $data['categories'] ?? array();

        if ( ! is_array( $categories ) ) {
            $categories = array();
        }

        // Make sure primary is included in the term list
        if ( $primary && ! in_array( $primary, array_map( 'strtolower', $categories ), true ) ) {
            $categories[] = $primary;
        }

        // Resolve term IDs (create the term if it doesn't exist — safety net)
        $term_ids = array();
        foreach ( $categories as $cat_slug ) {
            $cat_slug = strtolower( trim( $cat_slug ) );
            if ( empty( $cat_slug ) ) {
                continue;
            }

            $term = get_term_by( 'slug', $cat_slug, LTV_Sync_CPT::TAXONOMY );
            if ( ! $term ) {
                // Create from the friendly name if known, else title-case the slug
                $name   = LTV_Sync_CPT::$default_terms[ $cat_slug ] ?? ucwords( str_replace( '-', ' ', $cat_slug ) );
                $result = wp_insert_term( $name, LTV_Sync_CPT::TAXONOMY, array( 'slug' => $cat_slug ) );
                if ( ! is_wp_error( $result ) ) {
                    $term_ids[] = (int) $result['term_id'];
                }
            } else {
                $term_ids[] = (int) $term->term_id;
            }
        }

        if ( ! empty( $term_ids ) ) {
            wp_set_object_terms( $post_id, $term_ids, LTV_Sync_CPT::TAXONOMY, false );
        }

        // Primary term — store under Yoast's key (works if Yoast SEO present) AND a generic fallback
        if ( $primary ) {
            $primary_term = get_term_by( 'slug', $primary, LTV_Sync_CPT::TAXONOMY );
            if ( $primary_term ) {
                update_post_meta( $post_id, '_yoast_wpseo_primary_' . LTV_Sync_CPT::TAXONOMY, (int) $primary_term->term_id );
                update_post_meta( $post_id, '_ltv_wm_primary_term_id', (int) $primary_term->term_id );
            }
        }
    }

    /**
     * Download and set the featured image. Skips if URL is unchanged.
     */
    private function sideload_featured_image( $post_id, $image_url, $name ) {
        $stored = get_post_meta( $post_id, self::META_BG_URL, true );
        if ( $stored === $image_url ) {
            return;
        }

        // Delete the previous attachment if we imported it
        $old_thumb_id = get_post_thumbnail_id( $post_id );
        if ( $old_thumb_id && get_post_meta( $old_thumb_id, '_ltv_sync_imported', true ) ) {
            wp_delete_attachment( $old_thumb_id, true );
        }

        $attachment_id = $this->sideload_remote_image( $image_url, $post_id, $name );

        if ( is_wp_error( $attachment_id ) ) {
            $this->logger->warning( 'Sync: Failed to download background image.', array(
                'post_id' => $post_id,
                'url'     => $image_url,
                'error'   => $attachment_id->get_error_message(),
            ) );
            return;
        }

        set_post_thumbnail( $post_id, $attachment_id );
        update_post_meta( $post_id, self::META_BG_URL, $image_url );
        update_post_meta( $attachment_id, '_ltv_sync_imported', true );
    }

    /**
     * Download and store the logo as a separate attachment (not the featured image).
     */
    private function sideload_logo( $post_id, $image_url, $name ) {
        $stored = get_post_meta( $post_id, self::META_LOGO_URL, true );
        if ( $stored === $image_url ) {
            return;
        }

        $old_logo_id = (int) get_post_meta( $post_id, self::META_LOGO_ATT_ID, true );
        if ( $old_logo_id && get_post_meta( $old_logo_id, '_ltv_sync_imported', true ) ) {
            wp_delete_attachment( $old_logo_id, true );
        }

        $attachment_id = $this->sideload_remote_image( $image_url, $post_id, $name . ' logo' );

        if ( is_wp_error( $attachment_id ) ) {
            $this->logger->warning( 'Sync: Failed to download logo.', array(
                'post_id' => $post_id,
                'url'     => $image_url,
                'error'   => $attachment_id->get_error_message(),
            ) );
            return;
        }

        update_post_meta( $post_id, self::META_LOGO_ATT_ID, $attachment_id );
        update_post_meta( $post_id, self::META_LOGO_URL,    $image_url );
        update_post_meta( $attachment_id, '_ltv_sync_imported', true );
    }

    /**
     * Download a remote image and create an attachment, handling URLs that have
     * query strings or no visible extension (Unsplash, presigned S3 URLs, etc.).
     *
     * Returns attachment ID on success or WP_Error on failure.
     */
    private function sideload_remote_image( $image_url, $post_id, $desc ) {
        if ( ! function_exists( 'media_handle_sideload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        // Download to a temp file.
        $tmp_file = download_url( $image_url, 30 );
        if ( is_wp_error( $tmp_file ) ) {
            return $tmp_file;
        }

        // Determine MIME from the downloaded bytes (NOT from the URL extension).
        $mime = '';
        if ( function_exists( 'mime_content_type' ) ) {
            $mime = mime_content_type( $tmp_file );
        }
        if ( empty( $mime ) && function_exists( 'finfo_open' ) ) {
            $finfo = finfo_open( FILEINFO_MIME_TYPE );
            if ( $finfo ) {
                $mime = (string) finfo_file( $finfo, $tmp_file );
                finfo_close( $finfo );
            }
        }

        // Map MIME → extension (only allow real image types).
        $mime_to_ext = array(
            'image/jpeg'    => 'jpg',
            'image/png'     => 'png',
            'image/gif'     => 'gif',
            'image/webp'    => 'webp',
            'image/avif'    => 'avif',
            'image/svg+xml' => 'svg',
        );
        if ( ! isset( $mime_to_ext[ $mime ] ) ) {
            @unlink( $tmp_file );
            return new WP_Error( 'invalid_mime', "Downloaded file is not a supported image (mime: {$mime})" );
        }
        $ext = $mime_to_ext[ $mime ];

        // Build a clean filename from the URL path, sanitized, with the real extension.
        $url_path = wp_parse_url( $image_url, PHP_URL_PATH );
        $basename = $url_path ? basename( $url_path ) : 'image';
        $basename = preg_replace( '/\.[a-zA-Z0-9]+$/', '', $basename );
        $basename = sanitize_file_name( $basename ?: 'image' ) . '.' . $ext;

        $file_array = array(
            'name'     => $basename,
            'tmp_name' => $tmp_file,
            'type'     => $mime,
        );

        $attachment_id = media_handle_sideload( $file_array, $post_id, sanitize_text_field( $desc ) );

        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $tmp_file );
            return $attachment_id;
        }

        return (int) $attachment_id;
    }

    /**
     * Find an existing post by external Lifetechverse ID.
     */
    private function find_existing_by_external_id( $external_id ) {
        global $wpdb;

        if ( empty( $external_id ) ) {
            return null;
        }

        $post_id = $wpdb->get_var( $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}
             WHERE meta_key = %s AND meta_value = %s
             LIMIT 1",
            self::META_EXTERNAL_ID,
            (string) $external_id
        ) );

        return $post_id ? (int) $post_id : null;
    }

    private function complete_sync() {
        update_option( self::OPTION_IS_PROCESSING, false );
        update_option( self::OPTION_LAST_SYNC,     time() );

        $total     = (int) get_option( self::OPTION_TOTAL, 0 );
        $processed = (int) get_option( self::OPTION_PROCESSED, 0 );
        $this->logger->info( "Sync: Complete. Processed {$processed}/{$total} entities." );
    }

    public function cancel_sync() {
        update_option( self::OPTION_STOP, true );
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( self::ACTION_PROCESS_BATCH );
        }
        $this->cleanup_after_sync();
        $this->logger->info( 'Sync: Cancelled by user.' );
    }

    private function cleanup_after_sync() {
        update_option( self::OPTION_IS_PROCESSING, false );
        update_option( self::OPTION_STOP,          false );
    }

    // Admin UI getters
    public function is_processing() { return (bool) get_option( self::OPTION_IS_PROCESSING, false ); }
    public function get_total()     { return (int)  get_option( self::OPTION_TOTAL,         0 ); }
    public function get_processed() { return (int)  get_option( self::OPTION_PROCESSED,     0 ); }
    public function get_last_sync() { return       get_option( self::OPTION_LAST_SYNC,     '' ); }
}