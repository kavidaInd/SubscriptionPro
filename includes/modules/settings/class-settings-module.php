<?php
/**
 * SettingsModule
 *
 * Exposes settings management as a proper module:
 *   • Boots the Settings service (already initialised by Plugin::init, this
 *     just registers admin-facing hooks).
 *   • Registers all AJAX handlers for saving / importing / exporting settings.
 *   • Registers admin pages through the subscriptionpro_register_admin_pages action.
 *
 * Settings data itself lives in modules\settings\Settings (the service class).
 * This module is the "entry point" that connects that service to WordPress.
 *
 * @package SubscriptionPro\modules\settings
 */

namespace SubscriptionPro\modules\settings;

use SubscriptionPro\modules\core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class SettingsModule extends AbstractModule {

    public function get_id(): string { return 'settings'; }

    public function is_enabled(): bool { return true; }

    public function boot(): void {
        $service = $this->plugin->settings;
        $ajax    = $this->plugin->ajax;

        $owned_actions = [
            'subscriptionpro_export_all_settings'     => [ $service, 'handle_ajax_settings' ],
            'subscriptionpro_reset_all_settings'      => [ $service, 'handle_ajax_settings' ],
            'subscriptionpro_import_settings'         => [ $service, 'handle_ajax_settings' ],
            'subscriptionpro_validate_settings'       => [ $service, 'handle_ajax_settings' ],
            'subscriptionpro_test_all_configurations' => [ $service, 'handle_ajax_settings' ],
            'subscriptionpro_get_setting'             => [ $service, 'handle_ajax_settings' ],
            'subscriptionpro_update_setting'          => [ $service, 'handle_ajax_settings' ],
        ];

        foreach ( $owned_actions as $action => $cb ) {
            $ajax->register_action( $action, $cb );
        }

        // Settings page registration handled via each module's own Settings subpage.
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_pages' ], 20, 1 );

        // Schedule periodic settings cleanup via this module (not the service class).
        $this->schedule_settings_cleanup( $service );

        // Keep in-memory cache in sync after any setting is updated.
        add_action( 'subscriptionpro/settings_updated', function() {
            $this->cache->invalidate_db();
        } );
    }

    /**
     * Schedule the settings cleanup cron if not already registered.
     * Ownership lives here in the module, not in the Settings service class.
     */
    private function schedule_settings_cleanup( $service ): void {
        if ( ! wp_next_scheduled( 'subscriptionpro_settings_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'subscriptionpro_settings_cleanup' );
        }
        add_action( 'subscriptionpro_settings_cleanup', [ $service, 'perform_cleanup' ] );
    }

    public function register_pages( $admin ): void {
    }
}
