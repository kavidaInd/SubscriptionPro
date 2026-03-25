<?php
/**
 * Plugin lifecycle hooks and cleanup helpers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro;

use SubscriptionPro\core\CacheManager;
use SubscriptionPro\core\DatabaseSchema;
use SubscriptionPro\core\Utils;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function subscriptionpro_get_cleanup_mode(): string {
    $mode = get_option( 'subscriptionpro_cleanup_on_uninstall', 'none' );
    return in_array( $mode, [ 'none', 'soft', 'full' ], true ) ? $mode : 'none';
}

function subscriptionpro_set_cleanup_mode( string $mode ): void {
    $safe_mode = in_array( $mode, [ 'none', 'soft', 'full' ], true ) ? $mode : 'none';
    update_option( 'subscriptionpro_cleanup_on_uninstall', $safe_mode, false );

    if ( is_multisite() ) {
        update_site_option( 'subscriptionpro_cleanup_on_uninstall', $safe_mode );
    }
}

/**
 * Return built-in module manifests sorted by priority.
 *
 * @return array<int, array<string, mixed>>
 */
function subscriptionpro_get_builtin_module_manifests(): array {
    $manifests   = [];
    $modules_dir = SUBSCRIPTIONPRO_PATH . 'includes/modules/';

    foreach ( glob( $modules_dir . '*/module.json' ) ?: [] as $json_file ) {
        $raw = file_get_contents( $json_file );
        if ( ! $raw ) {
            continue;
        }

        $manifest = json_decode( $raw, true );
        if ( ! is_array( $manifest ) || empty( $manifest['id'] ) || empty( $manifest['class'] ) ) {
            continue;
        }

        $manifest['id']       = sanitize_key( $manifest['id'] );
        $manifest['priority'] = (int) ( $manifest['priority'] ?? 50 );
        $manifests[]          = $manifest;
    }

    usort(
        $manifests,
        static function ( array $a, array $b ): int {
            return (int) ( $a['priority'] ?? 50 ) <=> (int) ( $b['priority'] ?? 50 );
        }
    );

    return $manifests;
}

/**
 * Seed safe default module settings for built-in modules.
 *
 * @return string[]
 */
function subscriptionpro_seed_default_module_settings(): array {
    $site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    if ( '' === $site_name ) {
        $site_name = (string) wp_parse_url( home_url(), PHP_URL_HOST );
    }

    $defaults = [
        'billing_core' => [
            'subscriptionpro_billing_currency'            => 'USD',
            'subscriptionpro_billing_invoice_prefix'      => 'INV',
            'subscriptionpro_billing_enable_pdf'          => true,
            'subscriptionpro_billing_dunning_retry_days'  => '3,7,14,21',
            'subscriptionpro_billing_tax_enabled'         => false,
        ],
        'subscriber_dashboard' => [
            'subscriptionpro_subscriber_dashboard_enabled'             => true,
            'subscriptionpro_subscriber_dashboard_enable_cancellation' => true,
            'subscriptionpro_subscriber_dashboard_enable_pausing'      => true,
        ],
        'email_notifications' => [
            'subscriptionpro_email_from_name' => $site_name ?: 'SubscriptionPro',
            'subscriptionpro_email_queue_mode' => 'direct',
        ],
        'affiliate_system' => [
            'subscriptionpro_affiliate_cookie_days'     => 30,
            'subscriptionpro_affiliate_hold_period_days'=> 14,
            'subscriptionpro_affiliate_auto_approve'    => false,
        ],
    ];

    $seeded = [];

    foreach ( $defaults as $storage_key => $data ) {
        $option_key = 'subscriptionpro_' . $storage_key . '_settings';
        $existing   = (array) get_option( $option_key, [] );
        $merged     = $existing;
        $changed    = false;

        foreach ( $data as $key => $value ) {
            if ( ! array_key_exists( $key, $merged ) ) {
                $merged[ $key ] = $value;
                $changed        = true;
            }
        }

        if ( $changed ) {
            update_option( $option_key, $merged, false );
            $seeded[] = $storage_key;
        }
    }

    if ( class_exists( '\SubscriptionPro\modules\settings\Settings' ) ) {
        try {
            \SubscriptionPro\modules\settings\Settings::get_instance()->clear_cache();
        } catch ( \Throwable $e ) {
        }
    }

    return $seeded;
}

/**
 * Clear all scheduled SubscriptionPro hooks.
 *
 * @return string[]
 */
function subscriptionpro_clear_all_cron_hooks(): array {
    $cleared = [];
    $cron    = _get_cron_array();

    if ( ! is_array( $cron ) ) {
        return $cleared;
    }

    foreach ( $cron as $hooks ) {
        if ( ! is_array( $hooks ) ) {
            continue;
        }

        foreach ( array_keys( $hooks ) as $hook ) {
            if ( 0 !== strpos( (string) $hook, 'subscriptionpro_' ) ) {
                continue;
            }

            wp_clear_scheduled_hook( $hook );
            $cleared[] = $hook;
        }
    }

    return array_values( array_unique( $cleared ) );
}

/**
 * Remove plugin-owned options and transients.
 *
 * @return string[]
 */
function subscriptionpro_remove_options_and_transients( bool $include_settings = true ): array {
    global $wpdb;

    $removed = [];

    if ( $include_settings ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like( 'subscriptionpro_' ) . '%'
            )
        );
        $removed[] = 'subscriptionpro_* options';

        if ( is_multisite() ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
                    $wpdb->esc_like( 'subscriptionpro_' ) . '%'
                )
            );
            $removed[] = 'subscriptionpro_* site options';
        }
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_subscriptionpro_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_subscriptionpro_' ) . '%'
        )
    );
    $removed[] = 'subscriptionpro transients';

    if ( is_multisite() ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
                $wpdb->esc_like( '_site_transient_subscriptionpro_' ) . '%',
                $wpdb->esc_like( '_site_transient_timeout_subscriptionpro_' ) . '%'
            )
        );
        $removed[] = 'subscriptionpro site transients';
    }

    return $removed;
}

/**
 * Drop every table owned by a built-in module schema.
 *
 * @return string[]
 */
function subscriptionpro_drop_all_module_tables(): array {
    $dropped = [];

    foreach ( subscriptionpro_get_builtin_module_manifests() as $manifest ) {
        $schema_class = (string) ( $manifest['schema_class'] ?? '' );
        if ( '' === $schema_class || ! class_exists( $schema_class ) ) {
            continue;
        }

        try {
            $schema = new $schema_class();
            if ( method_exists( $schema, 'uninstall' ) ) {
                $schema->uninstall();
                $dropped[] = $manifest['id'];
            }
        } catch ( \Throwable $e ) {
        }
    }

    DatabaseSchema::flush_cache();
    return $dropped;
}

/**
 * Remove plugin upload directories.
 *
 * @return string[]
 */
function subscriptionpro_remove_upload_directories(): array {
    $removed = [];
    $upload  = wp_upload_dir();
    $dirs    = [
        trailingslashit( $upload['basedir'] ) . 'subscriptionpro',
        trailingslashit( $upload['basedir'] ) . 'subscriptionpro-modules',
    ];

    foreach ( $dirs as $dir ) {
        if ( ! is_dir( $dir ) ) {
            continue;
        }

        try {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ( $files as $fi ) {
                $fi->isDir() ? @rmdir( $fi->getRealPath() ) : @unlink( $fi->getRealPath() );
            }

            @rmdir( $dir );
            $removed[] = basename( $dir );
        } catch ( \Throwable $e ) {
        }
    }

    return $removed;
}

/**
 * Flush runtime artifacts only.
 *
 * @return array<string, array>
 */
function subscriptionpro_cleanup_runtime(): array {
    $summary = [
        'crons'      => subscriptionpro_clear_all_cron_hooks(),
        'transients' => subscriptionpro_remove_options_and_transients( false ),
    ];

    try {
        CacheManager::get_instance()->flush_all_plugin_transients();
        Utils::clear_caches();
    } catch ( \Throwable $e ) {
    }

    return $summary;
}

/**
 * Shared cleanup entry point for deactivation/uninstall.
 *
 * @return array<string, array>
 */
function subscriptionpro_cleanup_data( string $mode ): array {
    $safe_mode = in_array( $mode, [ 'none', 'soft', 'full' ], true ) ? $mode : 'none';
    $summary   = subscriptionpro_cleanup_runtime();

    if ( 'none' === $safe_mode ) {
        return $summary;
    }

    $summary['options'] = subscriptionpro_remove_options_and_transients( true );

    if ( 'full' === $safe_mode ) {
        $summary['tables']  = subscriptionpro_drop_all_module_tables();
        $summary['uploads'] = subscriptionpro_remove_upload_directories();
    }

    return $summary;
}

function subscriptionpro_activate(): void {
    if ( version_compare( PHP_VERSION, SUBSCRIPTIONPRO_MIN_PHP, '<' ) ) {
        deactivate_plugins( SUBSCRIPTIONPRO_BASENAME );
        wp_die(
            esc_html(
                sprintf(
                    /* translators: 1: required PHP version, 2: current PHP version */
                    __( 'SubscriptionPro requires PHP %1$s or newer. Current version: %2$s.', 'subscriptionpro' ),
                    SUBSCRIPTIONPRO_MIN_PHP,
                    PHP_VERSION
                )
            )
        );
    }

    add_option( 'subscriptionpro_version', SUBSCRIPTIONPRO_VERSION, '', false );
    subscriptionpro_set_cleanup_mode( 'none' );

    $plugin = Plugin::get_instance();
    $plugin->init();

    if ( isset( $plugin->db_installer ) ) {
        $plugin->db_installer->install_all();
    }

    subscriptionpro_seed_default_module_settings();

    set_transient( 'subscriptionpro_activation_redirect', true, MINUTE_IN_SECONDS );

    flush_rewrite_rules();
}

function subscriptionpro_deactivate(): void {
    flush_rewrite_rules();
}

function subscriptionpro_uninstall(): void {
    $summary = subscriptionpro_cleanup_data( subscriptionpro_get_cleanup_mode() );

    delete_option( 'subscriptionpro_version' );
    delete_option( 'subscriptionpro_cleanup_on_uninstall' );

    if ( is_multisite() ) {
        delete_site_option( 'subscriptionpro_version' );
        delete_site_option( 'subscriptionpro_cleanup_on_uninstall' );
    }

    do_action( 'subscriptionpro/uninstalled', $summary );
}
