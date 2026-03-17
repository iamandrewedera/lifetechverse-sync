<?php
defined( 'ABSPATH' ) || exit;

/**
 * Plugin configuration.
 * Stores settings in a single wp_options row and exposes typed getters.
 */
class LTV_Sync_Config {

    const OPTION_KEY = 'ltv_sync_settings';

    /**
     * `api_base_url` is a placeholder until Lifetechverse ships the real endpoint.
     * `use_mock_data` lets us develop / test against bundled JSON without a live API.
     */
    private $defaults = array(
        'api_base_url'          => 'https://api.lifetechverse.example/api/public/wealth-market',
        'use_mock_data'         => true,
        'enable_scheduled_sync' => true,
    );

    public function get( $key, $default = null ) {
        $settings = get_option( self::OPTION_KEY, array() );
        $merged   = wp_parse_args( $settings, $this->defaults );

        if ( null !== $default && ! array_key_exists( $key, $merged ) ) {
            return $default;
        }

        return $merged[ $key ] ?? $default;
    }

    public function get_all() {
        $settings = get_option( self::OPTION_KEY, array() );
        return wp_parse_args( $settings, $this->defaults );
    }

    public function set( $key, $value ) {
        $settings         = get_option( self::OPTION_KEY, array() );
        $settings[ $key ] = $value;
        update_option( self::OPTION_KEY, $settings );
    }

    public function save( $settings ) {
        update_option( self::OPTION_KEY, $settings );
    }

    public function get_api_url() {
        return $this->get( 'api_base_url' );
    }

    public function is_using_mock() {
        return (bool) $this->get( 'use_mock_data' );
    }
}
