<?php
/**
 * Root plugin singleton for the cloned modular framework.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro;

use SubscriptionPro\core\AjaxManager;
use SubscriptionPro\core\CacheManager;
use SubscriptionPro\core\DatabaseInstaller;
use SubscriptionPro\core\Utils;
use SubscriptionPro\modules\ModuleRegistry;
use SubscriptionPro\modules\settings\Settings;
use SubscriptionPro\support\LicenseInfo;
use SubscriptionPro\support\ModuleIntegrationHub;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Plugin {

    private static ?Plugin $instance = null;

    public CacheManager $cache;

    public Settings $settings;

    public Utils $utils;

    public AjaxManager $ajax;

    public DatabaseInstaller $db_installer;

    public ModuleRegistry $modules;

    public ModuleIntegrationHub $integration_hub;

    public ?LicenseInfo $license = null;

    private bool $booted = false;

    public static function get_instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {
        if ( ! $this->check_requirements() ) {
            return;
        }

        add_action( 'plugins_loaded', [ $this, 'load_textdomain' ], 1 );
        add_action( 'plugins_loaded', [ $this, 'init' ], 10 );
    }

    private function check_requirements(): bool {
        global $wp_version;

        if ( version_compare( PHP_VERSION, SUBSCRIPTIONPRO_MIN_PHP, '<' ) ) {
            add_action( 'admin_notices', [ $this, 'notice_php_version' ] );
            return false;
        }

        if ( version_compare( (string) $wp_version, SUBSCRIPTIONPRO_MIN_WP, '<' ) ) {
            add_action( 'admin_notices', [ $this, 'notice_wp_version' ] );
            return false;
        }

        return true;
    }

    public function load_textdomain(): void {
        load_plugin_textdomain( 'subscriptionpro', false, dirname( SUBSCRIPTIONPRO_BASENAME ) . '/languages' );
    }

    public function init(): void {
        if ( $this->booted ) {
            return;
        }

        $this->cache           = CacheManager::get_instance();
        $this->utils           = new core\Utils();
        $this->settings        = modules\settings\Settings::get_instance( $this );
        $this->ajax            = core\AjaxManager::get_instance();
        $this->db_installer    = new DatabaseInstaller( $this );
        $this->license         = LicenseInfo::instance();
        $this->integration_hub = new ModuleIntegrationHub( $this );
        $this->integration_hub->register();

        $this->modules = new ModuleRegistry( $this );
        $this->modules->boot();

        if ( is_admin() && class_exists( core\Admin::class ) ) {
            core\Admin::get_instance( $this );
            add_action( 'admin_init', [ $this, 'on_admin_init' ] );
        }

        add_filter( 'plugin_action_links_' . SUBSCRIPTIONPRO_BASENAME, [ $this, 'plugin_action_links' ] );
        add_filter( 'plugin_row_meta', [ $this, 'plugin_row_meta' ], 10, 2 );
        add_action( 'subscriptionpro_cleanup_logs', [ $this, 'run_cleanup_logs' ] );
        add_action( 'subscriptionpro_settings_updated', fn() => $this->cache->invalidate_db() );

        if ( class_exists( view\SseStream::class ) ) {
            ( new view\SseStream( $this ) )->register();
        }

        $this->booted = true;

        do_action( 'subscriptionpro_init', $this );
        do_action( 'subscriptionpro_services_registered', $this );
        do_action( 'subscriptionpro/init', $this );
        do_action( 'subscriptionpro/services_registered', $this );

    }

    public function on_admin_init(): void {
        if ( ! current_user_can( $this->get_capability() ) ) {
            return;
        }

        do_action( 'subscriptionpro_admin_init', $this );
        do_action( 'subscriptionpro/admin_init', $this );
    }

    public function run_cleanup_logs(): void {
        try {
            if ( class_exists( core\Logger::class ) ) {
                core\Logger::cleanup_old_logs( [ 'days' => 30 ] );
                core\Logger::cleanup_database_logs( [ 'days' => 90 ] );
            }

            $db_tables = $this->modules->get_db_tables();

            if ( $db_tables ) {
                foreach ( $db_tables->get_registered_keys() as $table_key ) {
                    $table = $db_tables->get_table( $table_key );

                    if ( $table && method_exists( $table, 'delete_old_records' ) ) {
                        $table->delete_old_records( 90 );
                    }
                }
            }

            do_action( 'subscriptionpro/cleanup_logs_completed' );
        } catch ( \Throwable $throwable ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'SubscriptionPro cleanup failed: ' . $throwable->getMessage() );
            }
        }
    }

    public function get_option( string $key, $default = false ) {
        return $this->settings->get_option( $key, $default );
    }

    public function update_option( string $key, $value ): bool {
        return $this->settings->update_option( $key, $value );
    }

    public function get_capability(): string {
        $default = is_multisite() ? 'manage_network_options' : 'manage_options';
        return apply_filters( 'subscriptionpro/capability', $default );
    }

    public function is_booted(): bool {
        return $this->booted;
    }

    public function plugin_action_links( array $links ): array {
        if ( ! current_user_can( $this->get_capability() ) ) {
            return $links;
        }

        array_unshift(
            $links,
            sprintf(
                '<a href="%s">%s</a>',
                esc_url( admin_url( 'admin.php?page=subscriptionpro-dashboard' ) ),
                esc_html__( 'Dashboard', 'subscriptionpro' )
            )
        );

        return $links;
    }

    public function plugin_row_meta( array $links, string $file ): array {
        if ( SUBSCRIPTIONPRO_BASENAME !== $file ) {
            return $links;
        }

        return array_merge(
            $links,
            [
                'docs'    => '<a href="https://subscriptionpro.in/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Website', 'subscriptionpro' ) . '</a>',
                'support' => '<a href="https://subscriptionpro.in/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'subscriptionpro' ) . '</a>',
            ]
        );
    }

    public function notice_php_version(): void {
        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html(
                sprintf(
                    /* translators: 1: required PHP version, 2: current PHP version */
                    __( 'SubscriptionPro requires PHP %1$s or higher. Current version: %2$s.', 'subscriptionpro' ),
                    SUBSCRIPTIONPRO_MIN_PHP,
                    PHP_VERSION
                )
            )
        );
    }

    public function notice_wp_version(): void {
        global $wp_version;

        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html(
                sprintf(
                    /* translators: 1: required WordPress version, 2: current WordPress version */
                    __( 'SubscriptionPro requires WordPress %1$s or higher. Current version: %2$s.', 'subscriptionpro' ),
                    SUBSCRIPTIONPRO_MIN_WP,
                    (string) $wp_version
                )
            )
        );
    }
}
