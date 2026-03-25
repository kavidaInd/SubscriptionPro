<?php
/**
 * PayPal webhook handler.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paypal;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PayPalWebhookHandler {

    private Plugin $plugin;

    private PayPalGatewayClient $client;

    private BillingEngine $engine;

    private SubscriptionsTable $subscriptions;

    public function __construct( Plugin $plugin, PayPalGatewayClient $client, BillingEngine $engine ) {
        $this->plugin        = $plugin;
        $this->client        = $client;
        $this->engine        = $engine;
        $this->subscriptions = new SubscriptionsTable();
    }

    public function handle( array $event ): void {
        $this->verify_incoming_request( $event );

        $event_type = (string) ( $event['event_type'] ?? '' );
        $resource   = is_array( $event['resource'] ?? null ) ? $event['resource'] : [];

        switch ( $event_type ) {
            case 'BILLING.SUBSCRIPTION.ACTIVATED':
                $this->handle_subscription_activated( $resource );
                break;

            case 'BILLING.SUBSCRIPTION.CANCELLED':
                $this->handle_subscription_cancelled( $resource );
                break;

            case 'BILLING.SUBSCRIPTION.SUSPENDED':
                $this->handle_subscription_suspended( $resource );
                break;

            case 'PAYMENT.SALE.COMPLETED':
                $this->handle_payment_completed( $resource );
                break;

            case 'PAYMENT.SALE.DENIED':
                $this->handle_payment_denied( $resource );
                break;

            case 'BILLING.SUBSCRIPTION.PAYMENT.FAILED':
                $this->handle_payment_failed( $resource );
                break;
        }
    }

    private function verify_incoming_request( array $event ): void {
        $webhook_id = (string) $this->plugin->settings->get_option( 'paypal_webhook_id', '' );

        if ( '' === $webhook_id ) {
            return;
        }

        $headers = [
            'auth_algo'         => isset( $_SERVER['HTTP_PAYPAL_AUTH_ALGO'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_PAYPAL_AUTH_ALGO'] ) ) : '',
            'cert_url'          => isset( $_SERVER['HTTP_PAYPAL_CERT_URL'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['HTTP_PAYPAL_CERT_URL'] ) ) : '',
            'transmission_id'   => isset( $_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] ) ) : '',
            'transmission_sig'  => isset( $_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] ) ) : '',
            'transmission_time' => isset( $_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'] ) ) : '',
        ];

        if ( '' === $headers['cert_url'] || '' === $headers['transmission_sig'] ) {
            throw new \RuntimeException( __( 'PayPal webhook verification headers are missing.', 'subscriptionpro' ) );
        }

        if ( ! $this->is_allowed_paypal_cert_url( $headers['cert_url'] ) ) {
            throw new \RuntimeException( __( 'PayPal certificate URL is not trusted.', 'subscriptionpro' ) );
        }

        $payload = file_get_contents( 'php://input' );
        $payload = is_string( $payload ) ? $payload : wp_json_encode( $event );
        $crc     = crc32( (string) $payload );
        $message = implode(
            '|',
            [
                $headers['transmission_id'],
                $headers['transmission_time'],
                $webhook_id,
                $crc,
            ]
        );

        $certificate_response = wp_remote_get(
            $headers['cert_url'],
            [
                'timeout' => 20,
                'headers' => [
                    'Accept' => 'application/x-pem-file',
                ],
            ]
        );

        if ( is_wp_error( $certificate_response ) ) {
            throw new \RuntimeException( $certificate_response->get_error_message() );
        }

        $certificate = (string) wp_remote_retrieve_body( $certificate_response );

        if ( '' === $certificate ) {
            throw new \RuntimeException( __( 'PayPal certificate could not be downloaded.', 'subscriptionpro' ) );
        }

        $public_key = openssl_pkey_get_public( $certificate );
        $signature  = base64_decode( $headers['transmission_sig'], true );

        if ( ! $public_key || false === $signature ) {
            throw new \RuntimeException( __( 'PayPal signature data is invalid.', 'subscriptionpro' ) );
        }

        $algorithm = 'SHA256' === strtoupper( $headers['auth_algo'] ) || 'SHA256withRSA' === $headers['auth_algo']
            ? OPENSSL_ALGO_SHA256
            : OPENSSL_ALGO_SHA1;

        $verified = openssl_verify( $message, $signature, $public_key, $algorithm );
        openssl_free_key( $public_key );

        if ( 1 !== $verified ) {
            throw new \RuntimeException( __( 'PayPal webhook signature verification failed.', 'subscriptionpro' ) );
        }
    }

    private function handle_subscription_activated( array $resource ): void {
        $subscription = $this->find_subscription_by_gateway_id( (string) ( $resource['id'] ?? '' ) );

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

    private function handle_subscription_cancelled( array $resource ): void {
        $subscription = $this->find_subscription_by_gateway_id( (string) ( $resource['id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $this->engine->cancel_subscription( (int) $subscription['id'], true );
    }

    private function handle_subscription_suspended( array $resource ): void {
        $subscription = $this->find_subscription_by_gateway_id( (string) ( $resource['id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $this->subscriptions->update(
            (int) $subscription['id'],
            [
                'status'      => 'paused',
                'pause_start' => gmdate( 'Y-m-d H:i:s' ),
            ]
        );

        do_action( 'subscriptionpro/billing/subscription_paused', (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ) );
    }

    private function handle_payment_completed( array $resource ): void {
        $subscription = $this->find_subscription_from_resource( $resource );

        if ( ! $subscription ) {
            return;
        }

        $amount_info = is_array( $resource['amount'] ?? null ) ? $resource['amount'] : [];
        $currency    = strtoupper( (string) ( $amount_info['currency'] ?? $subscription['currency'] ?? 'USD' ) );
        $total       = (float) ( $amount_info['total'] ?? $subscription['amount'] ?? 0 );

        $this->engine->record_payment(
            (int) $subscription['id'],
            [
                'gateway'                   => 'paypal',
                'gateway_invoice_id'        => (string) ( $resource['id'] ?? '' ),
                'gateway_payment_intent_id' => (string) ( $resource['parent_payment'] ?? '' ),
                'amount'                    => $total,
                'currency'                  => $currency,
                'paid_at'                   => ! empty( $resource['create_time'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $resource['create_time'] ) ) : gmdate( 'Y-m-d H:i:s' ),
                'items'                     => [
                    [
                        'description' => __( 'PayPal subscription payment', 'subscriptionpro' ),
                        'quantity'    => 1,
                        'amount'      => $total,
                        'item_type'   => 'renewal',
                    ],
                ],
            ]
        );
    }

    private function handle_payment_denied( array $resource ): void {
        $subscription = $this->find_subscription_from_resource( $resource );

        if ( ! $subscription ) {
            return;
        }

        $this->subscriptions->update(
            (int) $subscription['id'],
            [
                'status' => 'past_due',
            ]
        );

        do_action( BillingCoreModule::HOOK_INVOICE_FAILED, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ), $resource );
    }

    private function handle_payment_failed( array $resource ): void {
        $subscription = $this->find_subscription_by_gateway_id( (string) ( $resource['id'] ?? $resource['billing_agreement_id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $metadata                              = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
        $metadata['dunning_first_failed_at']   = $metadata['dunning_first_failed_at'] ?? gmdate( 'Y-m-d H:i:s' );
        $metadata['paypal_last_failed_event']  = (string) ( $resource['id'] ?? '' );
        $metadata['paypal_last_failed_reason'] = (string) ( $resource['reason_code'] ?? '' );

        $this->subscriptions->update(
            (int) $subscription['id'],
            [
                'status'   => 'past_due',
                'metadata' => $metadata,
            ]
        );

        do_action( BillingCoreModule::HOOK_INVOICE_FAILED, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ), $resource );
        do_action( 'subscriptionpro/billing/retry_payment', (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ), $metadata );
    }

    private function find_subscription_from_resource( array $resource ): ?array {
        $subscription_id = (string) ( $resource['billing_agreement_id'] ?? '' );

        if ( '' !== $subscription_id ) {
            $subscription = $this->find_subscription_by_gateway_id( $subscription_id );

            if ( $subscription ) {
                return $subscription;
            }
        }

        $metadata = is_array( $resource['custom'] ?? null ) ? $resource['custom'] : [];

        if ( isset( $metadata['subscriptionpro_subscription_id'] ) ) {
            return $this->subscriptions->find( (int) $metadata['subscriptionpro_subscription_id'] );
        }

        return null;
    }

    private function find_subscription_by_gateway_id( string $gateway_subscription_id ): ?array {
        if ( '' === $gateway_subscription_id ) {
            return null;
        }

        $rows = $this->subscriptions->find_where(
            [
                'gateway'                 => 'paypal',
                'gateway_subscription_id' => $gateway_subscription_id,
            ],
            1,
            0
        );

        return $rows[0] ?? null;
    }

    private function is_allowed_paypal_cert_url( string $url ): bool {
        $parts = wp_parse_url( $url );

        if ( empty( $parts['scheme'] ) || 'https' !== strtolower( (string) $parts['scheme'] ) ) {
            return false;
        }

        $host = strtolower( (string) ( $parts['host'] ?? '' ) );

        return in_array( $host, [ 'api-m.paypal.com', 'api-m.sandbox.paypal.com', 'api.paypal.com', 'api.sandbox.paypal.com' ], true );
    }
}
