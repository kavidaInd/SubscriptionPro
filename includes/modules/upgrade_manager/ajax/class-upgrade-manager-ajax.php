<?php

namespace SubscriptionPro\modules\upgrade_manager\ajax;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\support\LicenseInfo;

class UpgradeManagerAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions( [
            'subscriptionpro_upgrade_manager_activate_license' => [ $this, 'handle_activate_license' ],
            'subscriptionpro_upgrade_manager_refresh_status'   => [ $this, 'handle_refresh_status' ],
            'subscriptionpro_upgrade_manager_deactivate'       => [ $this, 'handle_deactivate_license' ],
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
            'message'       => sprintf(
                /* translators: 1: current plan label, 2: current license status */
                __( 'License activated successfully. Current plan: %1$s (%2$s).', 'subscriptionpro' ),
                $this->get_plan_label( $status ),
                $this->get_status_label( $status )
            ),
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
            'message'       => sprintf(
                /* translators: 1: current plan label, 2: current license status */
                __( 'License status refreshed. Current plan: %1$s (%2$s).', 'subscriptionpro' ),
                $this->get_plan_label( $status ),
                $this->get_status_label( $status )
            ),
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

    private function get_plan_label( array $status ): string {
        $data       = is_array( $status['data'] ?? null ) ? $status['data'] : [];
        $plan_slug  = sanitize_key( (string) ( $status['plan'] ?? 'free' ) );
        $plan_label = (string) ( $data['plan_label'] ?? $data['plan_name'] ?? $data['tier_name'] ?? $data['license_type_label'] ?? '' );

        if ( '' === $plan_label ) {
            $plan_label = ucwords( str_replace( '_', ' ', $plan_slug ?: 'free' ) );
        }

        return $plan_label;
    }

    private function get_status_label( array $status ): string {
        return ucfirst( (string) ( $status['status'] ?? 'free' ) );
    }

}
