<?php
/**
 * Razorpay webhook handler.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_razorpay;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RazorpayWebhookHandler {

    private Plugin $plugin;

    private RazorpayGatewayClient $client;

    private BillingEngine $engine;

    private SubscriptionsTable $subscriptions;

    public function __construct( Plugin $plugin, RazorpayGatewayClient $client, BillingEngine $engine ) {
        $this->plugin        = $plugin;
        $this->client        = $client;
        $this->engine        = $engine;
        $this->subscriptions = new SubscriptionsTable();
    }

    public function handle( array $event ): void {
        $this->verify_incoming_request( $event );

        $event_name = (string) ( $event['event'] ?? '' );
        $payload    = is_array( $event['payload'] ?? null ) ? $event['payload'] : [];

        switch ( $event_name ) {
            case 'subscription.activated':
                $this->handle_subscription_activated( $payload );
                break;

            case 'subscription.charged':
                $this->handle_subscription_charged( $payload );
                break;

            case 'subscription.cancelled':
                $this->handle_subscription_cancelled( $payload );
                break;

            case 'payment.captured':
                $this->handle_payment_captured( $payload );
                break;

            case 'refund.created':
                $this->handle_refund_created( $payload );
                break;
        }
    }

    private function verify_incoming_request( array $event ): void {
        $secret = (string) $this->plugin->settings->get_option( 'razorpay_webhook_secret', '' );

        if ( '' === $secret ) {
            return;
        }

        $signature = isset( $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ) ) : '';
        $payload   = file_get_contents( 'php://input' );
        $payload   = is_string( $payload ) && '' !== $payload ? $payload : wp_json_encode( $event );
        $expected  = hash_hmac( 'sha256', (string) $payload, $secret );

        if ( '' === $signature || ! hash_equals( $expected, $signature ) ) {
            throw new \RuntimeException( __( 'Razorpay webhook signature verification failed.', 'subscriptionpro' ) );
        }
    }

    private function handle_subscription_activated( array $payload ): void {
        $subscription_entity = is_array( $payload['subscription']['entity'] ?? null ) ? $payload['subscription']['entity'] : [];
        $subscription        = $this->find_subscription_by_gateway_id( (string) ( $subscription_entity['id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $this->subscriptions->update(
            (int) $subscription['id'],
            [
                'status' => 'active',
            ]
        );

        do_action( BillingCoreModule::HOOK_SUBSCRIPTION_CREATED, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ) );
    }

    private function handle_subscription_charged( array $payload ): void {
        $payment_entity      = is_array( $payload['payment']['entity'] ?? null ) ? $payload['payment']['entity'] : [];
        $subscription_entity = is_array( $payload['subscription']['entity'] ?? null ) ? $payload['subscription']['entity'] : [];
        $subscription        = $this->find_subscription_by_gateway_id( (string) ( $subscription_entity['id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $currency = strtoupper( (string) ( $payment_entity['currency'] ?? $subscription['currency'] ?? 'INR' ) );
        $amount   = isset( $payment_entity['amount'] ) ? round( ( (float) $payment_entity['amount'] ) / 100, 2 ) : (float) ( $subscription['amount'] ?? 0 );

        $this->engine->record_payment(
            (int) $subscription['id'],
            [
                'gateway'                   => 'razorpay',
                'gateway_invoice_id'        => (string) ( $payment_entity['invoice_id'] ?? $payment_entity['id'] ?? '' ),
                'gateway_payment_intent_id' => (string) ( $payment_entity['id'] ?? '' ),
                'amount'                    => $amount,
                'currency'                  => $currency,
                'paid_at'                   => ! empty( $payment_entity['created_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $payment_entity['created_at'] ) : gmdate( 'Y-m-d H:i:s' ),
                'items'                     => [
                    [
                        'description' => __( 'Razorpay subscription payment', 'subscriptionpro' ),
                        'quantity'    => 1,
                        'amount'      => $amount,
                        'item_type'   => 'renewal',
                    ],
                ],
            ]
        );
    }

    private function handle_subscription_cancelled( array $payload ): void {
        $subscription_entity = is_array( $payload['subscription']['entity'] ?? null ) ? $payload['subscription']['entity'] : [];
        $subscription        = $this->find_subscription_by_gateway_id( (string) ( $subscription_entity['id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $this->engine->cancel_subscription( (int) $subscription['id'], true );
    }

    private function handle_payment_captured( array $payload ): void {
        $payment_entity      = is_array( $payload['payment']['entity'] ?? null ) ? $payload['payment']['entity'] : [];
        $notes               = is_array( $payment_entity['notes'] ?? null ) ? $payment_entity['notes'] : [];
        $subscription        = null;

        if ( ! empty( $notes['subscriptionpro_subscription_id'] ) ) {
            $subscription = $this->subscriptions->find( (int) $notes['subscriptionpro_subscription_id'] );
        }

        if ( ! $subscription && ! empty( $payment_entity['subscription_id'] ) ) {
            $subscription = $this->find_subscription_by_gateway_id( (string) $payment_entity['subscription_id'] );
        }

        if ( ! $subscription ) {
            return;
        }

        $currency = strtoupper( (string) ( $payment_entity['currency'] ?? $subscription['currency'] ?? 'INR' ) );
        $amount   = isset( $payment_entity['amount'] ) ? round( ( (float) $payment_entity['amount'] ) / 100, 2 ) : (float) ( $subscription['amount'] ?? 0 );

        do_action( BillingCoreModule::HOOK_INVOICE_PAID, (int) $subscription['id'], $subscription, $payment_entity );

        $this->subscriptions->update(
            (int) $subscription['id'],
            [
                'status' => 'active',
            ]
        );

        if ( ! empty( $payment_entity['id'] ) ) {
            $this->engine->record_payment(
                (int) $subscription['id'],
                [
                    'gateway'                   => 'razorpay',
                    'gateway_invoice_id'        => (string) ( $payment_entity['invoice_id'] ?? $payment_entity['id'] ),
                    'gateway_payment_intent_id' => (string) $payment_entity['id'],
                    'amount'                    => $amount,
                    'currency'                  => $currency,
                    'paid_at'                   => ! empty( $payment_entity['created_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $payment_entity['created_at'] ) : gmdate( 'Y-m-d H:i:s' ),
                    'items'                     => [
                        [
                            'description' => __( 'Razorpay captured payment', 'subscriptionpro' ),
                            'quantity'    => 1,
                            'amount'      => $amount,
                            'item_type'   => 'renewal',
                        ],
                    ],
                ]
            );
        }
    }

    private function handle_refund_created( array $payload ): void {
        $refund_entity = is_array( $payload['refund']['entity'] ?? null ) ? $payload['refund']['entity'] : [];
        do_action( 'subscriptionpro/billing/refund_processed', $refund_entity );
    }

    private function find_subscription_by_gateway_id( string $gateway_subscription_id ): ?array {
        if ( '' === $gateway_subscription_id ) {
            return null;
        }

        $rows = $this->subscriptions->find_where(
            [
                'gateway'                 => 'razorpay',
                'gateway_subscription_id' => $gateway_subscription_id,
            ],
            1,
            0
        );

        return $rows[0] ?? null;
    }
}
