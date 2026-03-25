<?php
/**
 * Square webhook handler.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_square;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SquareWebhookHandler {

    private Plugin $plugin;

    private SquareGatewayClient $client;

    private BillingEngine $engine;

    private SubscriptionsTable $subscriptions;

    public function __construct( Plugin $plugin, SquareGatewayClient $client ) {
        $this->plugin        = $plugin;
        $this->client        = $client;
        $this->engine        = new BillingEngine( $plugin );
        $this->subscriptions = new SubscriptionsTable();
    }

    public function handle( array $event ): void {
        $this->verify_signature( $event );

        $type    = (string) ( $event['type'] ?? '' );
        $payment = is_array( $event['data']['object']['payment'] ?? null ) ? $event['data']['object']['payment'] : [];

        if ( empty( $payment ) ) {
            return;
        }

        $subscription = $this->find_subscription( $payment );

        if ( ! $subscription ) {
            return;
        }

        if ( in_array( $type, [ 'payment.created', 'payment.updated' ], true ) ) {
            $status = strtoupper( (string) ( $payment['status'] ?? '' ) );

            if ( 'COMPLETED' === $status ) {
                $money    = is_array( $payment['amount_money'] ?? null ) ? $payment['amount_money'] : [];
                $currency = strtoupper( (string) ( $money['currency'] ?? $subscription['currency'] ?? 'USD' ) );
                $amount   = $this->from_minor_units( (int) ( $money['amount'] ?? 0 ), $currency );

                $this->engine->record_payment(
                    (int) $subscription['id'],
                    [
                        'gateway'                   => 'square',
                        'gateway_invoice_id'        => (string) ( $payment['id'] ?? '' ),
                        'gateway_payment_intent_id' => (string) ( $payment['id'] ?? '' ),
                        'amount'                    => $amount,
                        'currency'                  => $currency,
                        'paid_at'                   => ! empty( $payment['updated_at'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $payment['updated_at'] ) ) : gmdate( 'Y-m-d H:i:s' ),
                        'items'                     => [
                            [
                                'description' => __( 'Square payment', 'subscriptionpro' ),
                                'quantity'    => 1,
                                'amount'      => $amount,
                                'item_type'   => 'renewal',
                            ],
                        ],
                    ]
                );

                return;
            }

            if ( in_array( $status, [ 'FAILED', 'CANCELED' ], true ) ) {
                $this->subscriptions->update(
                    (int) $subscription['id'],
                    [
                        'status' => 'past_due',
                    ]
                );

                do_action( BillingCoreModule::HOOK_INVOICE_FAILED, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ), $payment );
            }
        }
    }

    private function verify_signature( array $event ): void {
        unset( $event );

        $signature_key = $this->client->webhook_signature_key();

        if ( '' === $signature_key ) {
            return;
        }

        $signature = isset( $_SERVER['HTTP_X_SQUARE_HMACSHA256_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_X_SQUARE_HMACSHA256_SIGNATURE'] ) ) : '';
        $payload   = file_get_contents( 'php://input' );
        $url       = home_url( '/subscriptionpro/webhook/square/' );

        if ( '' === $signature || ! is_string( $payload ) ) {
            throw new \RuntimeException( __( 'Square webhook signature is missing.', 'subscriptionpro' ) );
        }

        $expected = base64_encode( hash_hmac( 'sha256', $url . $payload, $signature_key, true ) );

        if ( ! hash_equals( $expected, $signature ) ) {
            throw new \RuntimeException( __( 'Square webhook signature verification failed.', 'subscriptionpro' ) );
        }
    }

    private function find_subscription( array $payment ): ?array {
        $note = (string) ( $payment['note'] ?? '' );

        if ( preg_match( '/subscriptionpro-sub-(\d+)/', $note, $matches ) ) {
            $subscription = $this->subscriptions->find( (int) $matches[1] );

            if ( $subscription ) {
                return $subscription;
            }
        }

        $order_id = (string) ( $payment['order_id'] ?? '' );

        if ( '' !== $order_id ) {
            $rows = $this->subscriptions->find_where(
                [
                    'gateway'                 => 'square',
                    'gateway_subscription_id' => $order_id,
                ],
                1,
                0
            );

            if ( ! empty( $rows[0] ) ) {
                return $rows[0];
            }
        }

        return null;
    }

    private function from_minor_units( int $amount, string $currency ): float {
        $zero_decimal = [ 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' ];

        if ( in_array( strtoupper( $currency ), $zero_decimal, true ) ) {
            return (float) $amount;
        }

        return round( $amount / 100, 6 );
    }
}
