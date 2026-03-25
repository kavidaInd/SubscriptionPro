<?php
/**
 * Adyen webhook handler.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_adyen;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AdyenWebhookHandler {

    private Plugin $plugin;

    private AdyenGatewayClient $client;

    private BillingEngine $engine;

    private SubscriptionsTable $subscriptions;

    public function __construct( Plugin $plugin, AdyenGatewayClient $client ) {
        $this->plugin        = $plugin;
        $this->client        = $client;
        $this->engine        = new BillingEngine( $plugin );
        $this->subscriptions = new SubscriptionsTable();
    }

    public function handle( array $event ): void {
        $items = is_array( $event['notificationItems'] ?? null ) ? $event['notificationItems'] : [];

        foreach ( $items as $item ) {
            $request_item = is_array( $item['NotificationRequestItem'] ?? null ) ? $item['NotificationRequestItem'] : [];

            if ( empty( $request_item ) ) {
                continue;
            }

            if ( ! $this->verify_item_hmac( $request_item ) ) {
                throw new \RuntimeException( __( 'Adyen webhook HMAC verification failed.', 'subscriptionpro' ) );
            }

            $this->handle_item( $request_item );
        }
    }

    private function handle_item( array $item ): void {
        $event_code = strtoupper( (string) ( $item['eventCode'] ?? '' ) );
        $success    = 'true' === strtolower( (string) ( $item['success'] ?? 'false' ) );
        $reference  = (string) ( $item['merchantReference'] ?? '' );

        $subscription = $this->find_subscription( $reference, (string) ( $item['pspReference'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        if ( 'AUTHORISATION' === $event_code && $success ) {
            $amount_data = is_array( $item['amount'] ?? null ) ? $item['amount'] : [];
            $currency    = strtoupper( (string) ( $amount_data['currency'] ?? $subscription['currency'] ?? 'USD' ) );
            $amount      = $this->from_minor_units( (int) ( $amount_data['value'] ?? 0 ), $currency );

            $this->engine->record_payment(
                (int) $subscription['id'],
                [
                    'gateway'                   => 'adyen',
                    'gateway_invoice_id'        => (string) ( $item['pspReference'] ?? '' ),
                    'gateway_payment_intent_id' => (string) ( $item['pspReference'] ?? '' ),
                    'amount'                    => $amount,
                    'currency'                  => $currency,
                    'paid_at'                   => gmdate( 'Y-m-d H:i:s' ),
                    'items'                     => [
                        [
                            'description' => __( 'Adyen payment', 'subscriptionpro' ),
                            'quantity'    => 1,
                            'amount'      => $amount,
                            'item_type'   => 'renewal',
                        ],
                    ],
                ]
            );

            return;
        }

        if ( 'AUTHORISATION' === $event_code && ! $success ) {
            $this->subscriptions->update(
                (int) $subscription['id'],
                [
                    'status' => 'past_due',
                ]
            );

            do_action( BillingCoreModule::HOOK_INVOICE_FAILED, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ), $item );
            return;
        }

        if ( in_array( $event_code, [ 'CANCELLATION', 'CANCEL_OR_REFUND' ], true ) ) {
            $this->engine->cancel_subscription( (int) $subscription['id'], true );
        }
    }

    private function find_subscription( string $reference, string $psp_reference ): ?array {
        $subscription_id = 0;

        if ( preg_match( '/subscriptionpro-sub-(\d+)/', $reference, $matches ) ) {
            $subscription_id = (int) $matches[1];
        }

        if ( $subscription_id > 0 ) {
            return $this->subscriptions->find( $subscription_id );
        }

        if ( '' !== $psp_reference ) {
            $rows = $this->subscriptions->find_where(
                [
                    'gateway'                 => 'adyen',
                    'gateway_subscription_id' => $psp_reference,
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

    private function verify_item_hmac( array $item ): bool {
        $hmac_key = $this->client->webhook_hmac_key();

        if ( '' === $hmac_key ) {
            return true;
        }

        $additional_data = is_array( $item['additionalData'] ?? null ) ? $item['additionalData'] : [];
        $signature       = (string) ( $additional_data['hmacSignature'] ?? '' );

        if ( '' === $signature ) {
            return false;
        }

        $signed_fields = [
            (string) ( $item['pspReference'] ?? '' ),
            (string) ( $item['originalReference'] ?? '' ),
            (string) ( $item['merchantAccountCode'] ?? '' ),
            (string) ( $item['merchantReference'] ?? '' ),
            (string) ( $item['amount']['value'] ?? '' ),
            (string) ( $item['amount']['currency'] ?? '' ),
            (string) ( $item['eventCode'] ?? '' ),
            (string) ( $item['success'] ?? '' ),
        ];

        $signing_string = implode( ':', array_map( [ $this, 'escape_hmac_value' ], $signed_fields ) );
        $expected       = base64_encode( hash_hmac( 'sha256', $signing_string, base64_decode( $hmac_key ), true ) );

        return hash_equals( $expected, $signature );
    }

    private function escape_hmac_value( string $value ): string {
        return str_replace( [ '\\', ':' ], [ '\\\\', '\\:' ], $value );
    }

    private function from_minor_units( int $amount, string $currency ): float {
        $zero_decimal = [ 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' ];

        if ( in_array( strtoupper( $currency ), $zero_decimal, true ) ) {
            return (float) $amount;
        }

        return round( $amount / 100, 6 );
    }
}
