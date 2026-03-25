<?php
/**
 * Paddle webhook handler.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paddle;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaddleWebhookHandler {

    private Plugin $plugin;

    private PaddleGatewayClient $client;

    private BillingEngine $engine;

    private SubscriptionsTable $subscriptions;

    public function __construct( Plugin $plugin, PaddleGatewayClient $client, BillingEngine $engine ) {
        $this->plugin        = $plugin;
        $this->client        = $client;
        $this->engine        = $engine;
        $this->subscriptions = new SubscriptionsTable();
    }

    public function handle( array $event ): void {
        $this->verify_incoming_request( $event );

        $event_type = (string) ( $event['event_type'] ?? '' );
        $data       = is_array( $event['data'] ?? null ) ? $event['data'] : [];

        switch ( $event_type ) {
            case 'subscription.created':
                $this->handle_subscription_created( $data );
                break;

            case 'subscription.updated':
                $this->handle_subscription_updated( $data );
                break;

            case 'subscription.cancelled':
                $this->handle_subscription_cancelled( $data );
                break;

            case 'transaction.completed':
                $this->handle_transaction_completed( $data );
                break;

            case 'transaction.payment_failed':
                $this->handle_transaction_failed( $data );
                break;
        }
    }

    private function verify_incoming_request( array $event ): void {
        $secret = (string) $this->plugin->settings->get_option( 'paddle_webhook_secret', '' );

        if ( '' === $secret ) {
            return;
        }

        $signature = isset( $_SERVER['HTTP_PADDLE_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_PADDLE_SIGNATURE'] ) ) : '';
        $payload   = file_get_contents( 'php://input' );
        $payload   = is_string( $payload ) && '' !== $payload ? $payload : wp_json_encode( $event );

        if ( '' === $signature || '' === (string) $payload ) {
            throw new \RuntimeException( __( 'Paddle webhook signature is missing.', 'subscriptionpro' ) );
        }

        $calculated = hash_hmac( 'sha256', (string) $payload, $secret );

        if ( ! hash_equals( $calculated, $signature ) ) {
            throw new \RuntimeException( __( 'Paddle webhook signature verification failed.', 'subscriptionpro' ) );
        }
    }

    private function handle_subscription_created( array $data ): void {
        $subscription = $this->find_subscription_by_gateway_id( (string) ( $data['id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $status = $this->map_status( (string) ( $data['status'] ?? '' ) );

        $this->subscriptions->update(
            (int) $subscription['id'],
            [
                'status' => $status,
            ]
        );

        do_action( BillingCoreModule::HOOK_SUBSCRIPTION_CREATED, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ) );
    }

    private function handle_subscription_updated( array $data ): void {
        $subscription = $this->find_subscription_by_gateway_id( (string) ( $data['id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $updates = [
            'status' => $this->map_status( (string) ( $data['status'] ?? '' ) ),
        ];

        if ( ! empty( $data['current_billing_period']['starts_at'] ) ) {
            $updates['current_period_start'] = gmdate( 'Y-m-d H:i:s', strtotime( (string) $data['current_billing_period']['starts_at'] ) );
        }

        if ( ! empty( $data['current_billing_period']['ends_at'] ) ) {
            $updates['current_period_end'] = gmdate( 'Y-m-d H:i:s', strtotime( (string) $data['current_billing_period']['ends_at'] ) );
        }

        $this->subscriptions->update( (int) $subscription['id'], $updates );
    }

    private function handle_subscription_cancelled( array $data ): void {
        $subscription = $this->find_subscription_by_gateway_id( (string) ( $data['id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $this->engine->cancel_subscription( (int) $subscription['id'], true );
    }

    private function handle_transaction_completed( array $data ): void {
        $subscription = $this->find_subscription_from_transaction( $data );

        if ( ! $subscription ) {
            return;
        }

        $details   = is_array( $data['details'] ?? null ) ? $data['details'] : [];
        $totals    = is_array( $details['totals'] ?? null ) ? $details['totals'] : [];
        $currency  = strtoupper( (string) ( $data['currency_code'] ?? $subscription['currency'] ?? 'USD' ) );
        $amount    = (float) ( $totals['total'] ?? $subscription['amount'] ?? 0 );
        $line_item = [
            [
                'description' => __( 'Paddle subscription payment', 'subscriptionpro' ),
                'quantity'    => 1,
                'amount'      => $amount,
                'item_type'   => 'renewal',
            ],
        ];

        $this->engine->record_payment(
            (int) $subscription['id'],
            [
                'gateway'                   => 'paddle',
                'gateway_invoice_id'        => (string) ( $data['id'] ?? '' ),
                'gateway_payment_intent_id' => (string) ( $details['payment_method_id'] ?? '' ),
                'amount'                    => $amount,
                'currency'                  => $currency,
                'paid_at'                   => ! empty( $data['billed_at'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $data['billed_at'] ) ) : gmdate( 'Y-m-d H:i:s' ),
                'items'                     => $line_item,
            ]
        );
    }

    private function handle_transaction_failed( array $data ): void {
        $subscription = $this->find_subscription_from_transaction( $data );

        if ( ! $subscription ) {
            return;
        }

        $metadata                               = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
        $metadata['dunning_first_failed_at']    = $metadata['dunning_first_failed_at'] ?? gmdate( 'Y-m-d H:i:s' );
        $metadata['paddle_last_failed_event']   = (string) ( $data['id'] ?? '' );
        $metadata['paddle_last_failed_reason']  = (string) ( $data['status'] ?? 'payment_failed' );

        $this->subscriptions->update(
            (int) $subscription['id'],
            [
                'status'   => 'past_due',
                'metadata' => $metadata,
            ]
        );

        do_action( BillingCoreModule::HOOK_INVOICE_FAILED, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ), $data );
    }

    private function find_subscription_from_transaction( array $data ): ?array {
        $custom_data = is_array( $data['custom_data'] ?? null ) ? $data['custom_data'] : [];

        if ( ! empty( $custom_data['subscriptionpro_subscription_id'] ) ) {
            return $this->subscriptions->find( (int) $custom_data['subscriptionpro_subscription_id'] );
        }

        if ( ! empty( $data['subscription_id'] ) ) {
            return $this->find_subscription_by_gateway_id( (string) $data['subscription_id'] );
        }

        return null;
    }

    private function find_subscription_by_gateway_id( string $gateway_subscription_id ): ?array {
        if ( '' === $gateway_subscription_id ) {
            return null;
        }

        $rows = $this->subscriptions->find_where(
            [
                'gateway'                 => 'paddle',
                'gateway_subscription_id' => $gateway_subscription_id,
            ],
            1,
            0
        );

        return $rows[0] ?? null;
    }

    private function map_status( string $status ): string {
        $normalized = strtolower( $status );

        switch ( $normalized ) {
            case 'trialing':
            case 'past_due':
            case 'paused':
            case 'cancelled':
            case 'active':
                return $normalized;

            case 'canceled':
                return 'cancelled';

            default:
                return 'active';
        }
    }
}
