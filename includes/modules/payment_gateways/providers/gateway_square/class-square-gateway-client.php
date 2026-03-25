<?php
/**
 * Square gateway client.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_square;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SquareGatewayClient {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function test_connection(): array {
        return $this->request( 'GET', 'locations' );
    }

    public function create_payment_link( array $payload ): array {
        return $this->request( 'POST', 'online-checkout/payment-links', $payload );
    }

    public function retrieve_payment( string $payment_id ): array {
        return $this->request( 'GET', 'payments/' . rawurlencode( $payment_id ) );
    }

    public function create_refund( array $payload ): array {
        return $this->request( 'POST', 'refunds', $payload );
    }

    public function webhook_signature_key(): string {
        return (string) $this->plugin->settings->get_option( 'square_webhook_signature_key', '' );
    }

    public function location_id(): string {
        return (string) $this->plugin->settings->get_option( 'square_location_id', '' );
    }

    private function request( string $method, string $endpoint, array $payload = [] ): array {
        $access_token = (string) $this->plugin->settings->get_option( 'square_access_token', '' );

        if ( '' === $access_token ) {
            throw new \RuntimeException( __( 'Square access token is not configured.', 'subscriptionpro' ) );
        }

        $url = trailingslashit( $this->base_url() ) . ltrim( $endpoint, '/' );
        $args = [
            'method'      => strtoupper( $method ),
            'timeout'     => 30,
            'redirection' => 3,
            'headers'     => [
                'Square-Version' => '2025-10-16',
                'Authorization'  => 'Bearer ' . $access_token,
                'Content-Type'   => 'application/json',
                'Accept'         => 'application/json',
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
            $message = __( 'Square request failed.', 'subscriptionpro' );

            if ( ! empty( $body['errors'][0]['detail'] ) ) {
                $message = (string) $body['errors'][0]['detail'];
            }

            throw new \RuntimeException( $message, $status_code > 0 ? $status_code : 500 );
        }

        return $body;
    }

    private function base_url(): string {
        if ( 'live' === (string) $this->plugin->settings->get_option( 'square_environment', 'sandbox' ) ) {
            return 'https://connect.squareup.com/v2/';
        }

        return 'https://connect.squareupsandbox.com/v2/';
    }
}
