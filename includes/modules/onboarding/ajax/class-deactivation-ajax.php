<?php
/**
 * DeactivationAjax - AJAX handlers for the deactivation questionnaire.
 *
 * Registered wp_ajax_ actions:
 *   subscriptionpro_deactivation_submit   - save questionnaire response + optional data wipe
 *   subscriptionpro_deactivation_skip     - skip questionnaire, just deactivate
 *
 * Data removal levels (passed as remove_data param):
 *   none    - deactivate only, keep all data
 *   soft    - remove settings + transients, keep DB tables
 *   full    - remove everything (settings, tables, uploads, options)
 *
 * @package SubscriptionPro\modules\onboarding\ajax
 */

namespace SubscriptionPro\modules\onboarding\ajax;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\onboarding\OnboardingModule;
use SubscriptionPro\support\AjaxResponseBuilder;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class DeactivationAjax {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function register(): void {
        add_action( 'wp_ajax_subscriptionpro_deactivation_submit', [ $this, 'handle_submit' ] );
        add_action( 'wp_ajax_subscriptionpro_deactivation_skip',   [ $this, 'handle_skip'   ] );
    }

    // -------------------------------------------------------------------------

    /**
     * Save the questionnaire and optionally wipe data before deactivating.
     */
    public function handle_submit(): void {
        $this->verify();

        $reason      = sanitize_text_field( wp_unslash( $_POST['reason']      ?? 'no_reason' ) );
        $details     = sanitize_textarea_field( wp_unslash( $_POST['details'] ?? '' ) );
        $remove_data = sanitize_key( wp_unslash( $_POST['remove_data']        ?? 'none' ) );

        // Persist the reason for product analytics.
        update_option( 'subscriptionpro_deactivation_reason', [
            'reason'     => $reason,
            'details'    => $details,
            'removed'    => $remove_data,
            'deactivated_at' => current_time( 'mysql' ),
            'wp_version' => get_bloginfo( 'version' ),
            'site_url'   => get_site_url(),
        ] );

        do_action( 'subscriptionpro/deactivation/questionnaire_submitted', $reason, $details );

        $cleanup_summary = \SubscriptionPro\subscriptionpro_cleanup_data( $remove_data );
        \SubscriptionPro\subscriptionpro_set_cleanup_mode( $remove_data );
        $removed_summary = $this->flatten_cleanup_summary( $cleanup_summary );

        $this->send_success( [
            'message'  => __( 'Thank you for your feedback. Deactivating now...', 'subscriptionpro' ),
            'removed'  => $removed_summary,
            'redirect' => $this->deactivation_url(),
        ] );
    }

    /**
     * Skip questionnaire - just return the deactivation URL.
     */
    public function handle_skip(): void {
        $this->verify();

        \SubscriptionPro\subscriptionpro_set_cleanup_mode( 'none' );
        \SubscriptionPro\subscriptionpro_cleanup_runtime();

        $this->send_success( [
            'message'  => __( 'Deactivating...', 'subscriptionpro' ),
            'redirect' => $this->deactivation_url(),
        ] );
    }

    private function flatten_cleanup_summary( array $summary ): array {
        $flattened = [];

        foreach ( $summary as $items ) {
            if ( ! is_array( $items ) ) {
                continue;
            }

            foreach ( $items as $item ) {
                if ( is_string( $item ) && '' !== $item ) {
                    $flattened[] = $item;
                }
            }
        }

        return array_values( array_unique( $flattened ) );
    }

    // -------------------------------------------------------------------------

    private function deactivation_url(): string {
        $basename = defined( 'SUBSCRIPTIONPRO_BASENAME' ) ? SUBSCRIPTIONPRO_BASENAME : 'subscriptionpro/subscriptionpro.php';

        return add_query_arg(
            [
                'action'   => 'deactivate',
                'plugin'   => $basename,
                '_wpnonce' => wp_create_nonce( 'deactivate-plugin_' . $basename ),
            ],
            admin_url( 'plugins.php' )
        );
    }

    private function verify(): void {
        if ( ! check_ajax_referer( OnboardingModule::NONCE_ACTION, 'nonce', false ) ) {
            $this->send_error( __( 'Security check failed.', 'subscriptionpro' ), 403, 'invalid_nonce' );
        }
        if ( ! current_user_can( 'activate_plugins' ) ) {
            $this->send_error( __( 'Permission denied.', 'subscriptionpro' ), 403, 'forbidden' );
        }
    }

    private function send_success( array $payload ): void {
        $builder = new AjaxResponseBuilder();
        $builder->setSuccess( true );

        if ( isset( $payload['message'] ) ) {
            $builder->setMessage( (string) $payload['message'] );
        }

        if ( ! empty( $payload['redirect'] ) ) {
            $builder->addRedirect( (string) $payload['redirect'] );
        }

        $builder->setData( $payload );
        $builder->sendSuccess();
    }

    private function send_error( string $message, int $status = 400, string $code = 'error' ): void {
        $builder = new AjaxResponseBuilder();
        $builder->setErrorMessage( $message, $code );
        $builder->sendError( $status );
    }
}
