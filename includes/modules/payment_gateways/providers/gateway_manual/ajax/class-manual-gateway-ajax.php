<?php
/**
 * Manual gateway AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_manual\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\gateway_manual\ManualGatewayModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ManualGatewayAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_manual_approve_payment' => [ $this, 'handle_approve_payment' ],
                'subscriptionpro_manual_reject_payment'  => [ $this, 'handle_reject_payment' ],
            ]
        );
    }

    public function handle_approve_payment(): void {
        $subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_id'] ) ) : 0;

        if ( $subscription_id <= 0 ) {
            $this->send_error( __( 'A valid subscription is required.', 'subscriptionpro' ), 400, 'missing_subscription' );
        }

        $module = $this->plugin->modules->get( 'gateway_manual' );

        if ( ! $module instanceof ManualGatewayModule ) {
            $this->send_error( __( 'Manual gateway module is not available.', 'subscriptionpro' ), 500, 'module_unavailable' );
        }

        $amount   = isset( $_POST['amount'] ) ? (float) wp_unslash( (string) $_POST['amount'] ) : 0;
        $currency = isset( $_POST['currency'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['currency'] ) ) : 'USD';
        $success  = $module->get_approval_service()->approve_payment(
            $subscription_id,
            [
                'amount'   => $amount,
                'currency' => strtoupper( $currency ),
            ]
        );

        if ( ! $success ) {
            $this->send_error( __( 'Manual payment could not be approved.', 'subscriptionpro' ), 400, 'approval_failed' );
        }

        $this->send_success(
            [
                'message' => __( 'Manual payment approved.', 'subscriptionpro' ),
                'reload'  => 150,
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:manual-payment-approved',
                        'detail' => [ 'gateway' => 'manual' ],
                    ],
                ],
            ]
        );
    }

    public function handle_reject_payment(): void {
        $subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_id'] ) ) : 0;
        $reason          = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['reason'] ) ) : '';

        if ( $subscription_id <= 0 ) {
            $this->send_error( __( 'A valid subscription is required.', 'subscriptionpro' ), 400, 'missing_subscription' );
        }

        $module = $this->plugin->modules->get( 'gateway_manual' );

        if ( ! $module instanceof ManualGatewayModule ) {
            $this->send_error( __( 'Manual gateway module is not available.', 'subscriptionpro' ), 500, 'module_unavailable' );
        }

        $success = $module->get_approval_service()->reject_payment( $subscription_id, $reason );

        if ( ! $success ) {
            $this->send_error( __( 'Manual payment could not be rejected.', 'subscriptionpro' ), 400, 'rejection_failed' );
        }

        $this->send_success(
            [
                'message' => __( 'Manual payment rejected.', 'subscriptionpro' ),
                'reload'  => 150,
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:manual-payment-rejected',
                        'detail' => [ 'gateway' => 'manual' ],
                    ],
                ],
            ]
        );
    }
}
