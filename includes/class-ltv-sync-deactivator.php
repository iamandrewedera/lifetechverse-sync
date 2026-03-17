<?php
defined( 'ABSPATH' ) || exit;

class LTV_Sync_Deactivator {

    public static function deactivate() {
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( 'ltv_sync_scheduled_sync' );
            as_unschedule_all_actions( 'ltv_sync_process_batch' );
        }

        // wp-cron fallback
        $ts = wp_next_scheduled( 'ltv_sync_scheduled_sync' );
        if ( $ts ) {
            wp_unschedule_event( $ts, 'ltv_sync_scheduled_sync' );
        }

        // Reset transient flags
        delete_option( 'ltv_sync_is_processing' );
        delete_option( 'ltv_sync_stop' );

        flush_rewrite_rules();
    }
}
