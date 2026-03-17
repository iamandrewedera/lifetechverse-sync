<?php
/**
 * Uninstall — removes plugin options on full uninstall.
 * Does NOT delete wealth-market posts, attachments, or logs (preserve user data).
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$options = array(
    'ltv_sync_settings',
    'ltv_sync_is_processing',
    'ltv_sync_stop',
    'ltv_sync_total',
    'ltv_sync_processed',
    'ltv_sync_last_sync',
);

foreach ( $options as $opt ) {
    delete_option( $opt );
}
