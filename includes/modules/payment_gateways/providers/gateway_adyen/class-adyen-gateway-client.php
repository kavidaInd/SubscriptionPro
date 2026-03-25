<?php
/**
 * Adyen gateway client.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_adyen;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AdyenGatewayClient {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function test_connection(): array {
        return $this->request(
            'POST',
            'checkout/v71/paymentMethods',
            [
                'merchantAccount' => $this->merchant_account(),
                'countryCode'     => 'US',
                'shopperLocale'   => 'en-US',
                'channel'         => 'Web',
                'amount'          => [
                    'currency' => 'USD',
                    'value'    => 100,
                ],
            ]
        );
    }

    public function create_payment_link( array $payload ): array {
        return $this->request( 'POST', 'paymentLinks', $payload );
    }

    public function get_payment_link( string $payment_link_id ): array {
        return $this->request( 'GET', 'paymentLinks/' . rawurlencode( $payment_link_id ) );
    }

    public function create_refund( string $psp_reference, array $payload ): array {
        return $this->request( 'POST', 'payments/' . rawurlencode( $psp_reference ) . '/refunds', $payload );
    }

    public function webhook_hmac_key(): string {
        return (string) $this->plugin->settings->get_option( 'adyen_webhook_hmac_key', '' );
    }

    public function merchant_account(): string {
        $merchant_account = (string) $this->plugin->settings->get_option( 'adyen_merchant_account', '' );

        if ( '' === $merchant_account ) {
            throw new \RuntimeException( __( 'Adyen merchant account is not configured.', 'subscriptionpro' ) );
        }

        return $merchant_account;
    }

    public function client_key(): string {
        return (string) $this->plugin->settings->get_option( 'adyen_client_key', '' );
    }

    public function environment(): string {
        return 'live' === (string) $this->plugin->settings->get_option( 'adyen_environment', 'test' ) ? 'live' : 'test';
    }

    private function request( string $method, string $endpoint, array $payload = [] ): array {
        $api_key = (string) $this->plugin->settings->get_option( 'adyen_api_key', '' );

        if ( '' === $api_key ) {
            throw new \RuntimeException( __( 'Adyen API key is not configured.', 'subscriptionpro' ) );
        }

        $url = trailingslashit( $this->base_url() ) . ltrim( $endpoint, '/' );
        $args = [
            'method'      => strtoupper( $method ),
            'timeout'     => 30,
            'redirection' => 3,
            'headers'     => [
                'x-api-key'    => $api_key,
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ],
        ];

        if ( 'GET' === strtoupper( $method ) ) {
            if ( ! empty( $payload ) ) {
                $url = add_query_arg( $payload, $url );
            }
        } elseif ( ! empty( $payload ) ) {
            $args['body'] = wp_json_encode( $payload );
        }

        $response = wp_remote_request( $url, $args );

        if ( is_wp_error( $response ) ) {
            throw new \RuntimeException( $response->get_error_message() );
        }

        $status_code = (int) wp_remote_retrieve_response_code( $response );
        $body        = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $body        = is_array( $body ) ? $body : [];

        if ( $status_code < 200 || $status_code >= 300 ) {
            $message = (string) ( $body['message'] ?? $body['errorCode'] ?? __( 'Adyen request failed.', 'subscriptionpro' ) );
            throw new \RuntimeException( $message, $status_code > 0 ? $status_code : 500 );
        }

        return $body;
    }

    private function base_url(): string {
        if ( 'live' === $this->environment() ) {
            return 'https://checkout-live.adyenpayments.com/';
        }

        return 'https://checkout-test.adyen.com/';
    }
}
