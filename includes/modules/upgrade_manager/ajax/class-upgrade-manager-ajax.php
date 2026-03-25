<?php

namespace SubscriptionPro\modules\upgrade_manager\ajax;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\support\LicenseInfo;
use SubscriptionPro\support\UpgradeManager;

class UpgradeManagerAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions( [
            'subscriptionpro_upgrade_manager_activate_license' => [ $this, 'handle_activate_license' ],
            'subscriptionpro_upgrade_manager_refresh_status'   => [ $this, 'handle_refresh_status' ],
            'subscriptionpro_upgrade_manager_deactivate'       => [ $this, 'handle_deactivate_license' ],
            'subscriptionpro_save_upgrade_manager_settings'    => [ $this, 'handle_save_settings' ],
        ] );
    }

    public function handle_activate_license(): void {
        $this->verify();
        $this->verify_cap( 'manage_options' );

        $license_key = sanitize_text_field( wp_unslash( $_POST['license_key'] ?? '' ) );
        $email       = sanitize_email( wp_unslash( $_POST['license_email'] ?? '' ) );

        if ( '' === $license_key ) {
            $this->send_error( __( 'Enter a license key to activate this site.', 'subscriptionpro' ), 400, 'missing_license_key' );
        }

        $license = LicenseInfo::make()
            ->withKey( $license_key )
            ->withEmail( $email )
            ->activate();

        if ( $license->failed() ) {
            $error = $license->getError();
            $this->send_error(
                $error ? $error->get_error_message() : __( 'License activation failed.', 'subscriptionpro' ),
                400,
                $error ? (string) $error->get_error_code() : 'activation_failed'
            );
        }

        $status = LicenseInfo::make()->force( true )->getStatus();

        $this->send_success( [
            'message'       => __( 'License activated successfully.', 'subscriptionpro' ),
            'status'        => $status,
            'redirect'      => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=upgrade-manager-paid' ),
            'trigger_event' => [
                [
                    'name'   => 'subscriptionpro:license-activated',
                    'detail' => [ 'status' => $status ],
                ],
            ],
        ] );
    }

    public function handle_refresh_status(): void {
        $this->verify();
        $this->verify_cap( 'manage_options' );

        $stored_key   = (string) get_option( LicenseInfo::OPTION_KEY, '' );
        $stored_email = (string) get_option( LicenseInfo::OPTION_EMAIL, '' );
        $license      = LicenseInfo::make()
            ->withKey( $stored_key )
            ->withEmail( $stored_email )
            ->force( true )
            ->heartbeat();

        if ( $license->failed() ) {
            $error = $license->getError();
            $this->send_error(
                $error ? $error->get_error_message() : __( 'Unable to refresh the stored license state.', 'subscriptionpro' ),
                400,
                $error ? (string) $error->get_error_code() : 'sync_failed'
            );
        }

        if ( '' !== $stored_key ) {
            $license->validate();

            if ( $license->failed() ) {
                $error = $license->getError();
                $this->send_error(
                    $error ? $error->get_error_message() : __( 'Unable to refresh license status.', 'subscriptionpro' ),
                    400,
                    $error ? (string) $error->get_error_code() : 'refresh_failed'
                );
            }
        }

        $status = LicenseInfo::make()->force( true )->getStatus();

        $this->send_success( [
            'message'       => __( 'License status refreshed.', 'subscriptionpro' ),
            'status'        => $status,
            'trigger_event' => [
                [
                    'name'   => 'subscriptionpro:license-refreshed',
                    'detail' => [ 'status' => $status ],
                ],
            ],
        ] );
    }

    public function handle_deactivate_license(): void {
        $this->verify();
        $this->verify_cap( 'manage_options' );

        $stored_key = (string) get_option( LicenseInfo::OPTION_KEY, '' );
        if ( '' === $stored_key ) {
            $this->send_error( __( 'No active license was found to deactivate.', 'subscriptionpro' ), 400, 'missing_license' );
        }

        $license = LicenseInfo::make()
            ->withKey( $stored_key )
            ->withEmail( (string) get_option( LicenseInfo::OPTION_EMAIL, '' ) )
            ->deactivate();

        if ( $license->failed() ) {
            $error = $license->getError();
            $this->send_error(
                $error ? $error->get_error_message() : __( 'Unable to deactivate the license.', 'subscriptionpro' ),
                400,
                $error ? (string) $error->get_error_code() : 'deactivate_failed'
            );
        }

        $this->send_success( [
            'message'       => __( 'License deactivated. This site is now using the free framework mode.', 'subscriptionpro' ),
            'redirect'      => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=upgrade-manager-free' ),
            'trigger_event' => [
                [
                    'name'   => 'subscriptionpro:license-deactivated',
                    'detail' => [ 'mode' => 'free' ],
                ],
            ],
        ] );
    }

    public function handle_save_settings(): void {
        $this->verify();
        $this->verify_cap( 'manage_options' );

        $data = $this->sanitize_fields( (array) wp_unslash( $_POST ), [
            'upgrade_manager_show_inline_nudges'   => [ 'type' => 'bool', 'default' => true ],
            'upgrade_manager_external_upgrade_url' => [ 'type' => 'url', 'default' => UpgradeManager::EXTERNAL_UPGRADE_URL ],
            'upgrade_manager_billing_portal_url'   => [ 'type' => 'url', 'default' => '' ],
            'upgrade_manager_support_url'          => [ 'type' => 'url', 'default' => 'https://subscriptionpro.in/' ],
        ] );

        if ( ! $this->plugin->settings->save_module_settings( 'upgrade_manager', $data ) ) {
            $this->send_error( __( 'Failed to save license manager settings.', 'subscriptionpro' ), 500, 'save_failed' );
        }

        $this->send_success( [
            'message'       => __( 'License manager settings saved.', 'subscriptionpro' ),
            'trigger_event' => [
                [
                    'name'   => 'subscriptionpro:upgrade-settings-saved',
                    'detail' => [ 'module' => 'upgrade_manager' ],
                ],
            ],
        ] );
    }
}
