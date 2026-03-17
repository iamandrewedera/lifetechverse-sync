<?php
/**
 * Plugin Name: Lifetechverse Wealth Market Sync
 * Description: Syncs Wealth Market entities from the Lifetechverse API into WordPress (post_type=wealth-market).
 * Version: 1.0.0
 * Author: Mash
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

// ─── Constants ──────────────────────────────────────────────────────────────
define( 'LTV_SYNC_VERSION',     '1.0.0' );
define( 'LTV_SYNC_PLUGIN_FILE', __FILE__ );
define( 'LTV_SYNC_BASE_PATH',   plugin_dir_path( __FILE__ ) );
define( 'LTV_SYNC_BASE_URL',    plugin_dir_url( __FILE__ ) );
define( 'LTV_SYNC_LOGS_DIR',    WP_CONTENT_DIR . '/logs/' );

// ─── Autoload classes ───────────────────────────────────────────────────────
require_once LTV_SYNC_BASE_PATH . 'includes/class-ltv-sync-logger.php';
require_once LTV_SYNC_BASE_PATH . 'includes/class-ltv-sync-config.php';
require_once LTV_SYNC_BASE_PATH . 'includes/class-ltv-sync-cpt.php';
require_once LTV_SYNC_BASE_PATH . 'includes/class-ltv-sync-api.php';
require_once LTV_SYNC_BASE_PATH . 'includes/class-ltv-sync-sync.php';
require_once LTV_SYNC_BASE_PATH . 'includes/class-ltv-sync-featured.php';
require_once LTV_SYNC_BASE_PATH . 'includes/class-ltv-sync-template-loader.php';
require_once LTV_SYNC_BASE_PATH . 'includes/class-ltv-sync-activator.php';
require_once LTV_SYNC_BASE_PATH . 'includes/class-ltv-sync-deactivator.php';
require_once LTV_SYNC_BASE_PATH . 'admin/class-ltv-sync-admin.php';

// ─── Activation / Deactivation ──────────────────────────────────────────────
register_activation_hook(   __FILE__, array( 'LTV_Sync_Activator',   'activate'   ) );
register_deactivation_hook( __FILE__, array( 'LTV_Sync_Deactivator', 'deactivate' ) );

// ─── Bootstrap ──────────────────────────────────────────────────────────────
add_action( 'plugins_loaded', function () {

    // CPT + taxonomy register on `init` (runs regardless of admin/front-end)
    new LTV_Sync_CPT();

    // Logger, config, API, sync service
    $logger = new LTV_Sync_Logger();
    $config = new LTV_Sync_Config();
    $api    = new LTV_Sync_Api( $config, $logger );
    $sync   = new LTV_Sync_Sync( $api, $logger );

    // Featured-post single-instance enforcement (save_post hook)
    new LTV_Sync_Featured( $logger );

    // Archive template loader
    new LTV_Sync_Template_Loader();

    // Admin UI
    if ( is_admin() ) {
        new LTV_Sync_Admin( $sync, $logger, $config );
    }

    // Wire the scheduled-sync hook to the sync service
    add_action( 'ltv_sync_scheduled_sync', function () use ( $sync ) {
        $sync->start_sync( 'scheduled' );
    } );
} );
