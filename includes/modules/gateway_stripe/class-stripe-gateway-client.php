<?php
/**
 * Stripe API client.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_stripe;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StripeGatewayClient {

    private Plugin $plugin;

    private string $base_url = 'https://api.stripe.com/v1/';

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function create_customer( array $data ): array {
        return $this->request( 'POST', 'customers', $data );
    }

    public function create_payment_method( array $data ): array {
        return $this->request( 'POST', 'payment_methods', $data );
    }

    public function create_subscription( array $data ): array {
        return $this->request( 'POST', 'subscriptions', $data );
    }

    public function cancel_subscription( string $subscription_id, array $data = [] ): array {
        return $this->request( 'DELETE', 'subscriptions/' . rawurlencode( $subscription_id ), $data );
    }

    public function create_checkout_session( array $data ): array {
        return $this->request( 'POST', 'checkout/sessions', $data );
    }

    public function create_payment_intent( array $data ): array {
        return $this->request( 'POST', 'payment_intents', $data );
    }

    public function create_portal_session( array $data ): array {
        return $this->request( 'POST', 'billing_portal/sessions', $data );
    }

    public function create_price( array $data ): array {
        return $this->request( 'POST', 'prices', $data );
    }

    public function create_refund( array $data ): array {
        return $this->request( 'POST', 'refunds', $data );
    }

    public function retrieve_invoice( string $invoice_id ): array {
        return $this->request( 'GET', 'invoices/' . rawurlencode( $invoice_id ) );
    }

    public function retrieve_checkout_session( string $session_id ): array {
        return $this->request( 'GET', 'checkout/sessions/' . rawurlencode( $session_id ) );
    }

    public function retrieve_subscription( string $subscription_id ): array {
        return $this->request( 'GET', 'subscriptions/' . rawurlencode( $subscription_id ) );
    }

    public function retrieve_customer( string $customer_id ): array {
        return $this->request( 'GET', 'customers/' . rawurlencode( $customer_id ) );
    }

    public function retrieve_payment_method( string $payment_method_id ): array {
        return $this->request( 'GET', 'payment_methods/' . rawurlencode( $payment_method_id ) );
    }

    public function detach_payment_method( string $payment_method_id ): array {
        return $this->request( 'POST', 'payment_methods/' . rawurlencode( $payment_method_id ) . '/detach' );
    }

    public function test_connection(): array {
        return $this->request( 'GET', 'account' );
    }

    private function request( string $method, string $endpoint, array $data = [] ): array {
        $secret_key = (string) $this->plugin->settings->get_option( 'stripe_secret_key', '' );

        if ( '' === $secret_key ) {
            throw new \RuntimeException( __( 'Stripe secret key is not configured.', 'subscriptionpro' ) );
        }

        $url     = trailingslashit( $this->base_url ) . ltrim( $endpoint, '/' );
        $method  = strtoupper( $method );
        $headers = [
            'Authorization' => 'Bearer ' . $secret_key,
            'Content-Type'  => 'application/x-www-form-urlencoded',
        ];
        $args    = [
            'method'      => $method,
            'timeout'     => 30,
            'redirection' => 3,
            'headers'     => $headers,
        ];

        if ( 'GET' === $method ) {
            if ( ! empty( $data ) ) {
                $url = add_query_arg( $this->flatten_body( $data ), $url );
            }
        } elseif ( ! empty( $data ) ) {
            $args['body'] = $this->flatten_body( $data );
        }

        $delays   = [ 1, 2, 4 ];
        $attempts = count( $delays ) + 1;
        $response = null;

        for ( $attempt = 0; $attempt < $attempts; $attempt++ ) {
            $response = wp_remote_request( $url, $args );

            if ( is_wp_error( $response ) ) {
                if ( $attempt >= ( $attempts - 1 ) ) {
                    throw new \RuntimeException( $response->get_error_message() );
                }

                sleep( $delays[ $attempt ] );
                continue;
            }

            $status_code = (int) wp_remote_retrieve_response_code( $response );

            if ( 429 === $status_code && $attempt < ( $attempts - 1 ) ) {
                sleep( $delays[ $attempt ] );
                continue;
            }

            break;
        }

        if ( is_wp_error( $response ) ) {
            throw new \RuntimeException( $response->get_error_message() );
        }

        $body        = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $body        = is_array( $body ) ? $body : [];
        $status_code = (int) wp_remote_retrieve_response_code( $response );

        if ( isset( $body['error'] ) ) {
            $message = is_array( $body['error'] )
                ? (string) ( $body['error']['message'] ?? __( 'Stripe returned an unknown error.', 'subscriptionpro' ) )
                : __( 'Stripe returned an unknown error.', 'subscriptionpro' );

            throw new \RuntimeException( $message, $status_code > 0 ? $status_code : 500 );
        }

        if ( $status_code < 200 || $status_code >= 300 ) {
            throw new \RuntimeException(
                sprintf(
                    /* translators: %d: HTTP response code */
                    __( 'Stripe API request failed with HTTP %d.', 'subscriptionpro' ),
                    $status_code
                ),
                $status_code
            );
        }

        return $body;
    }

    private function flatten_body( array $data, string $prefix = '' ): array {
        $flattened = [];

        foreach ( $data as $key => $value ) {
            $key = (string) $key;

            if ( '' !== $prefix ) {
                $key = $prefix . '[' . $key . ']';
            }

            if ( is_array( $value ) ) {
                $flattened = array_merge( $flattened, $this->flatten_body( $value, $key ) );
                continue;
            }

            if ( is_bool( $value ) ) {
                $flattened[ $key ] = $value ? 'true' : 'false';
                continue;
            }

            if ( null === $value ) {
                continue;
            }

            $flattened[ $key ] = (string) $value;
        }

        return $flattened;
    }
}
