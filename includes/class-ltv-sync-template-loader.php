<?php
defined( 'ABSPATH' ) || exit;

/**
 * Serves the plugin's bundled `archive-wealth-market.php` template when the
 * active theme doesn't already provide one.
 */
class LTV_Sync_Template_Loader {

    public function __construct() {
        add_filter( 'template_include', array( $this, 'load_archive_template' ) );
    }

    public function load_archive_template( $template ) {
        // Only intervene for the wealth-market archive
        if ( ! is_post_type_archive( LTV_Sync_CPT::POST_TYPE ) ) {
            return $template;
        }

        // Let the theme win if it provides its own archive-wealth-market.php
        $theme_template = locate_template( array( 'archive-wealth-market.php' ) );
        if ( $theme_template ) {
            return $theme_template;
        }

        $plugin_template = LTV_SYNC_BASE_PATH . 'templates/archive-wealth-market.php';
        if ( file_exists( $plugin_template ) ) {
            return $plugin_template;
        }

        return $template;
    }
}
