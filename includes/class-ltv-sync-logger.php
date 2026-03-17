<?php
defined( 'ABSPATH' ) || exit;

class LTV_Sync_Logger {

    private $log_file;
    private $max_file_size = 5242880; // 5MB
    private $max_files     = 5;

    public function __construct() {
        if ( ! is_dir( LTV_SYNC_LOGS_DIR ) ) {
            wp_mkdir_p( LTV_SYNC_LOGS_DIR );
        }
        $this->log_file = LTV_SYNC_LOGS_DIR . 'ltv_sync.log';
        $this->rotate_logs();
    }

    public function log( $message, $level = 'INFO', $context = array() ) {
        if ( ! is_writable( dirname( $this->log_file ) ) ) {
            return false;
        }

        $timestamp         = current_time( 'mysql' );
        $formatted_message = $this->format_message( $message, $context );
        $log_entry         = sprintf( "[%s] %s: %s\n", $timestamp, strtoupper( $level ), $formatted_message );

        return (bool) file_put_contents( $this->log_file, $log_entry, FILE_APPEND | LOCK_EX );
    }

    public function info( $message, $context = array() )    { return $this->log( $message, 'INFO',    $context ); }
    public function error( $message, $context = array() )   { return $this->log( $message, 'ERROR',   $context ); }
    public function warning( $message, $context = array() ) { return $this->log( $message, 'WARNING', $context ); }

    public function debug( $message, $context = array() ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            return $this->log( $message, 'DEBUG', $context );
        }
        return true;
    }

    private function format_message( $message, $context = array() ) {
        if ( is_array( $message ) || is_object( $message ) ) {
            $message = print_r( $message, true );
        }
        if ( ! empty( $context ) ) {
            $message .= ' Context: ' . print_r( $context, true );
        }
        return $message;
    }

    private function rotate_logs() {
        if ( ! file_exists( $this->log_file ) ) {
            return;
        }
        if ( filesize( $this->log_file ) > $this->max_file_size ) {
            for ( $i = $this->max_files - 1; $i > 0; $i-- ) {
                $old = $this->log_file . '.' . $i;
                $new = $this->log_file . '.' . ( $i + 1 );
                if ( file_exists( $old ) ) {
                    rename( $old, $new );
                }
            }
            rename( $this->log_file, $this->log_file . '.1' );
        }
    }

    public function get_log_contents( $lines = 200 ) {
        if ( ! file_exists( $this->log_file ) ) {
            return '';
        }
        $file = new SplFileObject( $this->log_file );
        $file->seek( PHP_INT_MAX );
        $total      = $file->key();
        $start_line = max( 0, $total - $lines );
        $output     = array();
        $file->seek( $start_line );
        while ( ! $file->eof() ) {
            $output[] = $file->current();
            $file->next();
        }
        return implode( '', $output );
    }

    public function clear_log() {
        if ( file_exists( $this->log_file ) ) {
            return (bool) file_put_contents( $this->log_file, '', LOCK_EX );
        }
        return true;
    }
}
