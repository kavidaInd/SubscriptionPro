<?php
/**
 * Mollie webhook handler.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_mollie;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MollieWebhookHandler {

    private Plugin $plugin;

    private MollieGatewayClient $client;

    private BillingEngine $engine;

    private SubscriptionsTable $subscriptions;

    public function __construct( Plugin $plugin, MollieGatewayClient $client, BillingEngine $engine ) {
        $this->plugin        = $plugin;
        $this->client        = $client;
        $this->engine        = $engine;
        $this->subscriptions = new SubscriptionsTable();
    }

    public function handle( array $event ): void {
        unset( $event );

        $payment_id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['id'] ) ) : '';

        if ( '' === $payment_id ) {
            throw new \RuntimeException( __( 'Mollie webhook payload did not contain a payment ID.', 'subscriptionpro' ) );
        }

        $payment      = $this->client->get_payment( $payment_id );
        $status       = strtolower( (string) ( $payment['status'] ?? '' ) );
        $metadata     = is_array( $payment['metadata'] ?? null ) ? $payment['metadata'] : [];
        $subscription = null;

        if ( ! empty( $metadata['subscriptionpro_subscription_id'] ) ) {
            $subscription = $this->subscriptions->find( (int) $metadata['subscriptionpro_subscription_id'] );
        }

        if ( ! $subscription && ! empty( $payment['subscriptionId'] ) ) {
            $subscription = $this->find_subscription_by_gateway_id( (string) $payment['subscriptionId'] );
        }

        if ( ! $subscription ) {
            return;
        }

        switch ( $status ) {
            case 'paid':
                $this->handle_paid( $subscription, $payment );
                break;

            case 'failed':
            case 'expired':
                $this->handle_failed( $subscription, $payment );
                break;

            case 'canceled':
            case 'cancelled':
                $this->handle_cancelled( $subscription, $payment );
                break;
        }
    }

    private function handle_paid( array $subscription, array $payment ): void {
        $amount_data = is_array( $payment['amount'] ?? null ) ? $payment['amount'] : [];
        $amount      = isset( $amount_data['value'] ) ? (float) $amount_data['value'] : (float) ( $subscription['amount'] ?? 0 );
        $currency    = strtoupper( (string) ( $amount_data['currency'] ?? $subscription['currency'] ?? 'EUR' ) );

        $this->engine->record_payment(
            (int) $subscription['id'],
            [
                'gateway'                   => 'mollie',
                'gateway_invoice_id'        => (string) ( $payment['id'] ?? '' ),
                'gateway_payment_intent_id' => (string) ( $payment['id'] ?? '' ),
                'amount'                    => $amount,
                'currency'                  => $currency,
                'paid_at'                   => ! empty( $payment['paidAt'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $payment['paidAt'] ) ) : gmdate( 'Y-m-d H:i:s' ),
                'items'                     => [
                    [
                        'description' => __( 'Mollie subscription payment', 'subscriptionpro' ),
                        'quantity'    => 1,
                        'amount'      => $amount,
                        'item_type'   => 'renewal',
                    ],
                ],
            ]
        );
    }

    private function handle_failed( array $subscription, array $payment ): void {
        $metadata                              = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
        $metadata['dunning_first_failed_at']   = $metadata['dunning_first_failed_at'] ?? gmdate( 'Y-m-d H:i:s' );
        $metadata['mollie_last_failed_id']     = (string) ( $payment['id'] ?? '' );
        $metadata['mollie_last_failed_status'] = (string) ( $payment['status'] ?? '' );

        $this->subscriptions->update(
            (int) $subscription['id'],
            [
                'status'   => 'past_due',
                'metadata' => $metadata,
            ]
        );

        do_action( BillingCoreModule::HOOK_INVOICE_FAILED, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ), $payment );
    }

    private function handle_cancelled( array $subscription, array $payment ): void {
        unset( $payment );
        $this->engine->cancel_subscription( (int) $subscription['id'], true );
    }

    private function find_subscription_by_gateway_id( string $gateway_subscription_id ): ?array {
        if ( '' === $gateway_subscription_id ) {
            return null;
        }

        $rows = $this->subscriptions->find_where(
            [
                'gateway'                 => 'mollie',
                'gateway_subscription_id' => $gateway_subscription_id,
            ],
            1,
            0
        );

        return $rows[0] ?? null;
    }
}
