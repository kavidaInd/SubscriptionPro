<?php
/**
 * Alipay gateway client.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_alipay;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AlipayGatewayClient {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function test_connection(): array {
        $app_id              = $this->app_id();
        $seller_id           = $this->seller_id();
        $merchant_private    = $this->merchant_private_key();
        $alipay_public       = $this->alipay_public_key();
        $private_key_loaded  = '' !== $merchant_private && false !== openssl_pkey_get_private( $merchant_private );
        $public_key_loaded   = '' !== $alipay_public && false !== openssl_pkey_get_public( $alipay_public );

        return [
            'success' => '' !== $app_id && '' !== $seller_id && $private_key_loaded && $public_key_loaded,
            'message' => ( '' !== $app_id && '' !== $seller_id && $private_key_loaded && $public_key_loaded )
                ? __( 'Alipay keys look valid and are ready for signed requests.', 'subscriptionpro' )
                : __( 'Alipay setup is incomplete. Please add the app ID, seller ID, merchant private key, and Alipay public key.', 'subscriptionpro' ),
        ];
    }

    public function build_payment_url( array $biz_content, array $extra = [] ): string {
        $params = [
            'app_id'      => $this->app_id(),
            'method'      => 'alipay.trade.page.pay',
            'charset'     => 'utf-8',
            'sign_type'   => 'RSA2',
            'timestamp'   => gmdate( 'Y-m-d H:i:s' ),
            'version'     => '1.0',
            'notify_url'  => $extra['notify_url'] ?? home_url( '/subscriptionpro/webhook/alipay/' ),
            'return_url'  => $extra['return_url'] ?? home_url( '/' ),
            'biz_content' => wp_json_encode( $biz_content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
        ];

        if ( ! empty( $extra['app_auth_token'] ) ) {
            $params['app_auth_token'] = (string) $extra['app_auth_token'];
        }

        $params['sign'] = $this->sign( $params );

        return $this->base_url() . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
    }

    public function refund_trade( array $biz_content ): array {
        return $this->request(
            'alipay.trade.refund',
            $biz_content
        );
    }

    public function verify_notification( array $payload ): bool {
        $signature = isset( $payload['sign'] ) ? (string) $payload['sign'] : '';

        if ( '' === $signature ) {
            return false;
        }

        unset( $payload['sign'], $payload['sign_type'] );

        $content = $this->build_signing_content( $payload );
        $key     = openssl_pkey_get_public( $this->alipay_public_key() );

        if ( false === $key ) {
            return false;
        }

        $verified = 1 === openssl_verify( $content, base64_decode( $signature, true ) ?: '', $key, OPENSSL_ALGO_SHA256 );
        openssl_free_key( $key );

        return $verified;
    }

    public function app_id(): string {
        return (string) $this->plugin->settings->get_option( 'alipay_app_id', '' );
    }

    public function seller_id(): string {
        return (string) $this->plugin->settings->get_option( 'alipay_seller_id', '' );
    }

    public function merchant_private_key(): string {
        return $this->normalize_key( (string) $this->plugin->settings->get_option( 'alipay_merchant_private_key', '' ), 'PRIVATE' );
    }

    public function alipay_public_key(): string {
        return $this->normalize_key( (string) $this->plugin->settings->get_option( 'alipay_alipay_public_key', '' ), 'PUBLIC' );
    }

    public function environment(): string {
        $value = (string) $this->plugin->settings->get_option( 'alipay_environment', 'sandbox' );

        return in_array( $value, [ 'sandbox', 'live' ], true ) ? $value : 'sandbox';
    }

    private function request( string $method, array $biz_content ): array {
        $params = [
            'app_id'      => $this->app_id(),
            'method'      => $method,
            'format'      => 'JSON',
            'charset'     => 'utf-8',
            'sign_type'   => 'RSA2',
            'timestamp'   => gmdate( 'Y-m-d H:i:s' ),
            'version'     => '1.0',
            'biz_content' => wp_json_encode( $biz_content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
        ];

        $params['sign'] = $this->sign( $params );

        $response = wp_remote_post(
            $this->base_url(),
            [
                'timeout' => 30,
                'body'    => $params,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return [
                'success' => false,
                'message' => $response->get_error_message(),
            ];
        }

        $body    = wp_remote_retrieve_body( $response );
        $decoded = json_decode( $body, true );

        if ( ! is_array( $decoded ) ) {
            return [
                'success' => false,
                'message' => __( 'Alipay returned an unreadable response.', 'subscriptionpro' ),
                'body'    => $body,
            ];
        }

        $response_key = str_replace( '.', '_', $method ) . '_response';
        $result       = isset( $decoded[ $response_key ] ) && is_array( $decoded[ $response_key ] ) ? $decoded[ $response_key ] : [];
        $code         = (string) ( $result['code'] ?? '' );

        return [
            'success' => in_array( $code, [ '10000', '10003' ], true ),
            'message' => (string) ( $result['sub_msg'] ?? $result['msg'] ?? '' ),
            'data'    => $result,
            'body'    => $decoded,
        ];
    }

    private function sign( array $params ): string {
        $content = $this->build_signing_content( $params );
        $key     = openssl_pkey_get_private( $this->merchant_private_key() );

        if ( false === $key ) {
            return '';
        }

        $signature = '';
        openssl_sign( $content, $signature, $key, OPENSSL_ALGO_SHA256 );
        openssl_free_key( $key );

        return base64_encode( $signature );
    }

    private function build_signing_content( array $params ): string {
        ksort( $params );
        $pairs = [];

        foreach ( $params as $key => $value ) {
            if ( '' === (string) $value ) {
                continue;
            }

            $pairs[] = $key . '=' . (string) $value;
        }

        return implode( '&', $pairs );
    }

    private function normalize_key( string $value, string $type ): string {
        $value = trim( $value );

        if ( '' === $value ) {
            return '';
        }

        if ( str_contains( $value, 'BEGIN ' ) ) {
            return $value;
        }

        $body = trim( preg_replace( '/\s+/', '', $value ) ?? '' );

        return "-----BEGIN {$type} KEY-----\n" .
            chunk_split( $body, 64, "\n" ) .
            "-----END {$type} KEY-----";
    }

    private function base_url(): string {
        return 'live' === $this->environment()
            ? 'https://openapi.alipay.com/gateway.do'
            : 'https://openapi-sandbox.dl.alipaydev.com/gateway.do';
    }
}
