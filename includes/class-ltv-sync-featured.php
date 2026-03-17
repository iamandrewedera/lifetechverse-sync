<?php
defined( 'ABSPATH' ) || exit;

/**
 * Enforces the rule: only ONE `wealth-market` post can have ACF `is_featured = true`.
 *
 * If a post is saved with is_featured=true, every other wealth-market post has
 * its is_featured flag unset. Hooks both save_post (covers wp_insert_post and
 * the classic editor) and acf/save_post (fires after ACF writes its field values).
 *
 * Use the constant LTV_SYNC_BYPASS_FEATURED to skip enforcement during bulk writes
 * (e.g. the sync routine, which handles featured flags atomically itself).
 */
class LTV_Sync_Featured {

    private $logger;
    private static $running = false;

    public function __construct( $logger ) {
        $this->logger = $logger;

        add_action( 'acf/save_post', array( $this, 'enforce_singleton' ), 20, 1 );
        add_action( 'save_post_' . LTV_Sync_CPT::POST_TYPE, array( $this, 'enforce_singleton' ), 20, 1 );
    }

    /**
     * @param int|string $post_id  Post ID (acf/save_post can pass strings like "options" — we ignore those).
     */
    public function enforce_singleton( $post_id ) {

        if ( self::$running )                                    return;
        if ( defined( 'LTV_SYNC_BYPASS_FEATURED' ) && LTV_SYNC_BYPASS_FEATURED ) return;
        if ( ! is_numeric( $post_id ) )                          return; // acf "options" page id, etc.

        $post_id = (int) $post_id;
        if ( ! $post_id )                                        return;
        if ( wp_is_post_autosave( $post_id ) )                   return;
        if ( wp_is_post_revision( $post_id ) )                   return;
        if ( get_post_type( $post_id ) !== LTV_Sync_CPT::POST_TYPE ) return;

        // Read the *current* is_featured value (ACF or raw meta).
        $is_featured = function_exists( 'get_field' )
            ? (bool) get_field( LTV_Sync_Sync::ACF_IS_FEATURED, $post_id )
            : (bool) get_post_meta( $post_id, LTV_Sync_Sync::ACF_IS_FEATURED, true );

        if ( ! $is_featured ) {
            return;
        }

        self::$running = true;

        // Find every OTHER wealth-market post currently flagged as featured.
        $others = get_posts( array(
            'post_type'      => LTV_Sync_CPT::POST_TYPE,
            'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'post__not_in'   => array( $post_id ),
            'meta_query'     => array(
                array(
                    'key'     => LTV_Sync_Sync::ACF_IS_FEATURED,
                    'value'   => array( '1', 1, true, 'true' ),
                    'compare' => 'IN',
                ),
            ),
            'no_found_rows'  => true,
        ) );

        if ( ! empty( $others ) ) {
            foreach ( $others as $other_id ) {
                if ( function_exists( 'update_field' ) ) {
                    update_field( LTV_Sync_Sync::ACF_IS_FEATURED, 0, $other_id );
                } else {
                    update_post_meta( $other_id, LTV_Sync_Sync::ACF_IS_FEATURED, 0 );
                }
            }

            $this->logger->info( sprintf(
                'Featured enforcer: post #%d set as featured; unset on %d other post(s).',
                $post_id,
                count( $others )
            ) );
        }

        self::$running = false;
    }
}
