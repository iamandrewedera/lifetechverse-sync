<?php
defined( 'ABSPATH' ) || exit;

class LTV_Sync_Activator {

    const HOOK     = 'ltv_sync_scheduled_sync';
    const GROUP    = 'ltv-sync';
    const INTERVAL = 1800; // 30 minutes

    public static function activate() {

        if ( function_exists( 'as_next_scheduled_action' ) && function_exists( 'as_schedule_recurring_action' ) ) {
            if ( ! as_next_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
                as_schedule_recurring_action(
                    time() + 60,
                    self::INTERVAL,
                    self::HOOK,
                    array(),
                    self::GROUP
                );
            }
        } else {
            if ( ! wp_next_scheduled( self::HOOK ) ) {
                wp_schedule_event( time() + 60, 'ltv_thirty_minutes', self::HOOK );
            }
        }

        // Logs directory
        if ( ! is_dir( LTV_SYNC_LOGS_DIR ) ) {
            wp_mkdir_p( LTV_SYNC_LOGS_DIR );
        }

        LTV_Sync_CPT::seed_default_terms();
        $cpt = new LTV_Sync_CPT();
        $cpt->register_post_type();
        $cpt->register_taxonomy();

        flush_rewrite_rules();
    }
}

// Register a 30-minute cron schedule as a fallback when Action Scheduler is missing.
add_filter( 'cron_schedules', function ( $schedules ) {
    if ( ! isset( $schedules['ltv_thirty_minutes'] ) ) {
        $schedules['ltv_thirty_minutes'] = array(
            'interval' => 1800,
            'display'  => 'Every 30 Minutes (Lifetechverse Sync)',
        );
    }
    return $schedules;
} );
