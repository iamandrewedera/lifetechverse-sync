<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lifetechverse API client.
 *
 * Spec: GET /api/public/wealth-market (no auth), returns
 *   { success: bool, message: string, data: [ ... ] }
 *
 * Each item documented as: { id, entityName, website, logoUrl, backgroundUrl }
 *
 * NOTE: the archive template needs additional fields not in the published spec
 *       (bookingType, memberRate, standardRate, location, tags, redemptionCode,
 *        bookingsRemaining, primaryCategory, isFeatured). We pass these through
 *        if present so the sync works with an extended response shape once the
 *        endpoint is finalised. Mock data exercises the full extended shape.
 */
class LTV_Sync_Api {

    private $config;
    private $logger;

    public function __construct( $config, $logger ) {
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * Returns an array of wealth-market items, or WP_Error on failure.
     */
    public function get_all_items() {
        if ( $this->config->is_using_mock() ) {
            return $this->get_mock_items();
        }

        return $this->fetch_remote();
    }

    /**
     * Real HTTP call to the published endpoint.
     */
    private function fetch_remote() {
        $url = $this->config->get_api_url();

        $this->logger->info( 'API: Fetching wealth-market entities.', array( 'url' => $url ) );

        $response = wp_remote_get( $url, array(
            'timeout' => 30,
            'headers' => array( 'Accept' => 'application/json' ),
        ) );

        if ( is_wp_error( $response ) ) {
            $this->logger->error( 'API: Request failed.', array(
                'error' => $response->get_error_message(),
                'url'   => $url,
            ) );
            return $response;
        }

        $http_code = wp_remote_retrieve_response_code( $response );
        if ( 200 !== $http_code ) {
            $this->logger->error( 'API: Non-200 response.', array(
                'http_code' => $http_code,
                'url'       => $url,
            ) );
            return new WP_Error( 'api_error', "API returned HTTP {$http_code}" );
        }

        $body    = wp_remote_retrieve_body( $response );
        $decoded = json_decode( $body, true );

        if ( JSON_ERROR_NONE !== json_last_error() ) {
            $this->logger->error( 'API: JSON decode failed.', array( 'json_error' => json_last_error_msg() ) );
            return new WP_Error( 'json_error', 'Failed to decode API response' );
        }

        if ( empty( $decoded['success'] ) ) {
            $msg = $decoded['message'] ?? 'API reported success=false';
            $this->logger->error( 'API: Server returned error envelope.', array( 'message' => $msg ) );
            return new WP_Error( 'api_envelope_error', $msg );
        }

        $items = $decoded['data'] ?? array();
        $count = count( $items );
        $this->logger->info( "API: Fetched {$count} wealth-market entities." );

        return $items;
    }

    /**
     * Read bundled mock JSON for development / testing.
     */
    private function get_mock_items() {
        $path = LTV_SYNC_BASE_PATH . 'mock-data/wealth-market.json';

        if ( ! file_exists( $path ) ) {
            $this->logger->error( 'API (mock): Mock file missing.', array( 'path' => $path ) );
            return new WP_Error( 'mock_missing', 'Mock data file not found.' );
        }

        $raw     = file_get_contents( $path );
        $decoded = json_decode( $raw, true );

        if ( JSON_ERROR_NONE !== json_last_error() ) {
            $this->logger->error( 'API (mock): JSON decode failed.', array( 'json_error' => json_last_error_msg() ) );
            return new WP_Error( 'mock_json_error', 'Failed to decode mock data.' );
        }

        $items = $decoded['data'] ?? array();
        $count = count( $items );
        $this->logger->info( "API (mock): Loaded {$count} wealth-market entities from mock file." );

        return $items;
    }
}
