<?php
defined( 'ABSPATH' ) || exit;

class LTV_Sync_Admin {

    private $sync;
    private $logger;
    private $config;

    public function __construct( $sync, $logger, $config ) {
        $this->sync   = $sync;
        $this->logger = $logger;
        $this->config = $config;

        add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
        add_action( 'admin_init', array( $this, 'handle_actions' ) );
    }

    public function add_menu_page() {
        add_submenu_page(
            'edit.php?post_type=' . LTV_Sync_CPT::POST_TYPE,
            'Lifetechverse Sync',
            'Sync',
            'manage_options',
            'ltv_sync_settings',
            array( $this, 'render_settings_page' )
        );
    }

    public function handle_actions() {
        if ( ! isset( $_POST['ltv_sync_action'] ) || ! isset( $_POST['ltv_sync_nonce'] ) ) {
            return;
        }
        if ( ! wp_verify_nonce( $_POST['ltv_sync_nonce'], 'ltv_sync_action' ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $action = sanitize_text_field( wp_unslash( $_POST['ltv_sync_action'] ) );

        switch ( $action ) {
            case 'start_sync':
                $this->sync->start_sync();
                $this->add_notice( 'Wealth-market sync has been started.', 'success' );
                break;

            case 'cancel_sync':
                $this->sync->cancel_sync();
                $this->add_notice( 'Sync has been cancelled.', 'warning' );
                break;

            case 'save_settings':
                $this->config->save( array(
                    'api_base_url'          => esc_url_raw( wp_unslash( $_POST['api_base_url'] ?? '' ) ),
                    'use_mock_data'         => ! empty( $_POST['use_mock_data'] ),
                    'enable_scheduled_sync' => ! empty( $_POST['enable_scheduled_sync'] ),
                ) );
                $this->add_notice( 'Settings saved.', 'success' );
                break;

            case 'clear_logs':
                $this->logger->clear_log();
                $this->add_notice( 'Logs cleared.', 'success' );
                break;
        }
    }

    private function add_notice( $message, $type = 'info' ) {
        add_action( 'admin_notices', function () use ( $message, $type ) {
            printf(
                '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
                esc_attr( $type ),
                esc_html( $message )
            );
        } );
    }

    public function render_settings_page() {
        $tab = sanitize_text_field( $_GET['tab'] ?? 'general' );
        $base_url = admin_url( 'edit.php?post_type=' . LTV_Sync_CPT::POST_TYPE . '&page=ltv_sync_settings' );
        ?>
        <div class="wrap">
            <h1>Lifetechverse — Wealth Market Sync</h1>
            <nav class="nav-tab-wrapper">
                <a href="<?php echo esc_url( $base_url . '&tab=general' ); ?>"
                   class="nav-tab <?php echo 'general' === $tab ? 'nav-tab-active' : ''; ?>">Sync</a>
                <a href="<?php echo esc_url( $base_url . '&tab=settings' ); ?>"
                   class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>">Settings</a>
                <a href="<?php echo esc_url( $base_url . '&tab=logs' ); ?>"
                   class="nav-tab <?php echo 'logs' === $tab ? 'nav-tab-active' : ''; ?>">Logs</a>
            </nav>

            <?php
            switch ( $tab ) {
                case 'settings':
                    $this->render_settings_tab();
                    break;
                case 'logs':
                    $this->render_logs_tab();
                    break;
                default:
                    $this->render_general_tab();
            }
            ?>
        </div>
        <?php
    }

    private function render_general_tab() {
        $is_processing = $this->sync->is_processing();
        $total         = $this->sync->get_total();
        $processed     = $this->sync->get_processed();
        $last_sync     = $this->sync->get_last_sync();
        $percentage    = $total > 0 ? round( ( $processed / $total ) * 100 ) : 0;
        $is_mock       = $this->config->is_using_mock();

        $counts    = wp_count_posts( LTV_Sync_CPT::POST_TYPE );
        $published = $counts->publish ?? 0;
        ?>
        <div class="ltv-sync-card">
            <h2>
                Wealth Market Sync
                <?php if ( $last_sync ) : ?>
                    <?php
                    // Support both legacy mysql-string values and new unix-int values.
                    $last_sync_ts = is_numeric( $last_sync ) ? (int) $last_sync : strtotime( $last_sync . ' UTC' );
                    ?>
                    <span class="ltv-last-sync">Last sync: <code><?php echo esc_html( human_time_diff( $last_sync_ts, time() ) ); ?> ago</code></span>
                <?php endif; ?>
            </h2>
            <p>Sync Wealth Market entities from the Lifetechverse API into WordPress.</p>
            <p class="ltv-stat">Currently <strong><?php echo esc_html( $published ); ?></strong> entities published.</p>
            <?php
            $auto_enabled = (bool) $this->config->get( 'enable_scheduled_sync', true );
            $next_run     = function_exists( 'as_next_scheduled_action' )
                    ? as_next_scheduled_action( 'ltv_sync_scheduled_sync', array(), 'ltv-sync' )
                    : wp_next_scheduled( 'ltv_sync_scheduled_sync' );
            ?>
            <?php if ( $auto_enabled ) : ?>
                <p class="ltv-stat ltv-schedule-info">
                    Auto-sync is <strong style="color:#2a8a2a;">ON</strong> — runs every <strong>30 minutes</strong>.
                    <?php if ( $next_run && is_numeric( $next_run ) ) : ?>
                        <br><span style="font-size:12px;">Next run: <code><?php echo esc_html( human_time_diff( time(), (int) $next_run ) ); ?> from now</code></span>
                    <?php endif; ?>
                </p>
            <?php else : ?>
                <p class="ltv-stat ltv-schedule-info" style="color:#996f00; background:#fff8e5; border-left:4px solid #dba617; padding:8px 12px;">
                    Auto-sync is <strong>OFF</strong>. Enable it in the <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . LTV_Sync_CPT::POST_TYPE . '&page=ltv_sync_settings&tab=settings' ) ); ?>">Settings tab</a>, or run a manual sync below.
                </p>
            <?php endif; ?>

            <?php if ( $is_mock ) : ?>
                <p class="ltv-stat ltv-mock-warning">
                    <strong>⚑ Mock-data mode is ON.</strong> Sync uses bundled JSON, not a live API.
                </p>
            <?php endif; ?>

            <?php if ( $is_processing ) : ?>
                <div class="ltv-sync-status processing">
                    <span class="spinner is-active"></span>
                    <span>Syncing... <?php echo esc_html( "{$processed} / {$total} ({$percentage}%)" ); ?></span>
                    <div class="ltv-progress-bar-wrapper">
                        <div class="ltv-progress-bar" style="width: <?php echo esc_attr( $percentage ); ?>%;"></div>
                    </div>
                </div>
                <form method="post" style="margin-top: 15px;">
                    <?php wp_nonce_field( 'ltv_sync_action', 'ltv_sync_nonce' ); ?>
                    <input type="hidden" name="ltv_sync_action" value="cancel_sync">
                    <?php submit_button( 'Cancel Sync', 'delete small', 'submit', false ); ?>
                </form>
            <?php else : ?>
                <form method="post" style="margin-top: 15px;">
                    <?php wp_nonce_field( 'ltv_sync_action', 'ltv_sync_nonce' ); ?>
                    <input type="hidden" name="ltv_sync_action" value="start_sync">
                    <?php submit_button( 'Sync Now', 'primary', 'submit', false ); ?>
                </form>
            <?php endif; ?>
        </div>

        <?php $this->render_card_styles(); ?>

        <?php if ( $is_processing ) : ?>
            <script>setTimeout(function(){ location.reload(); }, 5000);</script>
        <?php endif; ?>
        <?php
    }

    private function render_settings_tab() {
        $settings = $this->config->get_all();
        ?>
        <div class="ltv-sync-card">
            <h2>Settings</h2>
            <form method="post">
                <?php wp_nonce_field( 'ltv_sync_action', 'ltv_sync_nonce' ); ?>
                <input type="hidden" name="ltv_sync_action" value="save_settings">

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="api_base_url">API Endpoint URL</label></th>
                        <td>
                            <input
                                type="url"
                                name="api_base_url"
                                id="api_base_url"
                                class="regular-text"
                                value="<?php echo esc_attr( $settings['api_base_url'] ); ?>"
                                placeholder="https://api.lifetechverse.example/api/public/wealth-market"
                            >
                            <p class="description">Placeholder until the live endpoint is published. No auth required.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Mock data</th>
                        <td>
                            <label>
                                <input type="checkbox" name="use_mock_data" value="1" <?php checked( ! empty( $settings['use_mock_data'] ) ); ?>>
                                Use bundled mock data instead of the live API
                            </label>
                            <p class="description">Useful while the live endpoint is unavailable. Reads <code>mock-data/wealth-market.json</code>.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Scheduled sync</th>
                        <td>
                            <label>
                                <input type="checkbox" name="enable_scheduled_sync" value="1" <?php checked( ! empty( $settings['enable_scheduled_sync'] ) ); ?>>
                                Enable automatic sync every 30 minutes
                            </label>
                            <p class="description">Manual sync from the Sync tab is always available regardless of this setting.</p>
                        </td>
                    </tr>
                </table>

                <?php submit_button( 'Save Settings' ); ?>
            </form>
        </div>
        <?php $this->render_card_styles(); ?>
        <?php
    }

    private function render_logs_tab() {
        $log_contents = $this->logger->get_log_contents( 300 );
        ?>
        <div class="ltv-sync-card" style="max-width: 1100px;">
            <h2>API Logs</h2>
            <form method="post" style="margin-bottom: 12px;">
                <?php wp_nonce_field( 'ltv_sync_action', 'ltv_sync_nonce' ); ?>
                <input type="hidden" name="ltv_sync_action" value="clear_logs">
                <?php submit_button( 'Clear Logs', 'secondary small', 'submit', false ); ?>
            </form>
            <pre class="ltv-log-pre"><?php echo esc_html( $log_contents ?: 'No log entries found.' ); ?></pre>
            <p class="description">Showing the last 300 log entries. Logs auto-rotate at 5MB. File: <code>wp-content/logs/ltv_sync.log</code></p>
        </div>
        <?php $this->render_card_styles(); ?>
        <?php
    }

    private function render_card_styles() {
        ?>
        <style>
            .ltv-sync-card { background:#fff; border:1px solid #ccd0d4; border-radius:4px; margin-top:20px; padding:20px 24px; max-width:720px; }
            .ltv-sync-card h2 { margin-top:0; }
            .ltv-last-sync { float:right; font-size:13px; color:#646970; font-weight:400; }
            .ltv-stat { color:#50575e; margin:4px 0; }
            .ltv-schedule-info { font-style:italic; color:#646970; }
            .ltv-mock-warning { color:#996f00; background:#fff8e5; border-left:4px solid #dba617; padding:8px 12px; margin-top:10px; }
            .ltv-progress-bar-wrapper { background:#e0e0e0; border-radius:4px; height:20px; margin-top:10px; overflow:hidden; width:100%; }
            .ltv-progress-bar { background:#0073aa; height:100%; transition:width .3s ease; border-radius:4px; }
            .ltv-sync-status.processing { display:flex; flex-wrap:wrap; align-items:center; gap:8px; }
            .ltv-log-pre { max-height:560px; overflow-y:auto; background:#1d2327; color:#a7aaad; padding:15px; border-radius:4px; font-size:12px; line-height:1.6; white-space:pre-wrap; word-wrap:break-word; }
        </style>
        <?php
    }
}
