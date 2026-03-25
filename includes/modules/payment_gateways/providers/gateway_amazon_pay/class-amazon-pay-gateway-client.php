<?php
/**
 * Amazon Pay gateway client.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_amazon_pay;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AmazonPayGatewayClient {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function test_connection(): array {
		$payload = [
			'webCheckoutDetails' => [
				'checkoutReviewReturnUrl' => home_url( '/' ),
			],
			'storeId'            => $this->store_id(),
			'chargePermissionType' => 'OneTime',
			'paymentDetails'     => [
				'paymentIntent' => 'Authorize',
				'canHandlePendingAuthorization' => false,
				'chargeAmount'  => [
					'amount'       => '1.00',
					'currencyCode' => 'USD',
				],
			],
			'merchantMetadata'   => [
				'merchantReferenceId' => 'subscriptionpro-test-' . wp_generate_uuid4(),
				'merchantStoreName'   => get_bloginfo( 'name' ),
				'noteToBuyer'         => 'SubscriptionPro Amazon Pay connection test',
				'customInformation'   => 'connection-test',
			],
		];

		return $this->request( 'POST', '/checkoutSessions', $payload );
	}

	public function create_checkout_session( array $payload ): array {
		return $this->request( 'POST', '/checkoutSessions', $payload );
	}

	public function get_checkout_session( string $session_id ): array {
		return $this->request( 'GET', '/checkoutSessions/' . rawurlencode( $session_id ) );
	}

	public function get_charge( string $charge_id ): array {
		return $this->request( 'GET', '/charges/' . rawurlencode( $charge_id ) );
	}

	public function create_refund( string $charge_id, array $payload ): array {
		return $this->request( 'POST', '/charges/' . rawurlencode( $charge_id ) . '/refund', $payload );
	}

	public function merchant_id(): string {
		return (string) $this->plugin->settings->get_option( 'amazon_pay_merchant_id', '' );
	}

	public function store_id(): string {
		return (string) $this->plugin->settings->get_option( 'amazon_pay_store_id', '' );
	}

	private function request( string $method, string $path, array $payload = [] ): array {
		$merchant_id   = $this->merchant_id();
		$public_key_id = (string) $this->plugin->settings->get_option( 'amazon_pay_public_key_id', '' );
		$private_key   = (string) $this->plugin->settings->get_option( 'amazon_pay_private_key', '' );

		if ( '' === $merchant_id || '' === $public_key_id || '' === $private_key ) {
			throw new \RuntimeException( __( 'Amazon Pay credentials are not fully configured.', 'subscriptionpro' ) );
		}

		$method          = strtoupper( $method );
		$host            = $this->api_host();
		$url             = 'https://' . $host . '/live/v2' . $path;
		$body            = in_array( $method, [ 'POST', 'PUT', 'PATCH' ], true ) ? wp_json_encode( $payload ) : '';
		$body            = is_string( $body ) ? $body : '';
		$amz_date        = gmdate( 'Ymd\THis\Z' );
		$canonical_path  = '/live/v2' . $path;
		$headers_to_sign = [
			'accept'          => 'application/json',
			'content-type'    => 'application/json',
			'x-amz-pay-date'  => $amz_date,
			'x-amz-pay-host'  => $host,
			'x-amz-pay-region'=> strtoupper( $this->region() ),
		];

		$authorization = $this->build_authorization_header( $method, $canonical_path, $headers_to_sign, $body, $public_key_id, $private_key );

		$args = [
			'method'      => $method,
			'timeout'     => 30,
			'redirection' => 3,
			'headers'     => [
				'Accept'          => 'application/json',
				'Content-Type'    => 'application/json',
				'x-amz-pay-date'  => $amz_date,
				'x-amz-pay-host'  => $host,
				'x-amz-pay-region'=> strtoupper( $this->region() ),
				'Authorization'   => $authorization,
			],
		];

		if ( '' !== $body ) {
			$args['body'] = $body;
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			throw new \RuntimeException( $response->get_error_message() );
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$data        = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data        = is_array( $data ) ? $data : [];

		if ( $status_code < 200 || $status_code >= 300 ) {
			$message = (string) ( $data['reasonDescription'] ?? $data['message'] ?? __( 'Amazon Pay request failed.', 'subscriptionpro' ) );
			throw new \RuntimeException( $message, $status_code > 0 ? $status_code : 500 );
		}

		return $data;
	}

	private function build_authorization_header( string $method, string $path, array $headers, string $payload, string $public_key_id, string $private_key ): string {
		ksort( $headers );

		$canonical_headers = '';
		$signed_headers    = [];

		foreach ( $headers as $key => $value ) {
			$key                 = strtolower( trim( (string) $key ) );
			$value               = preg_replace( '/\s+/', ' ', trim( (string) $value ) );
			$canonical_headers  .= $key . ':' . $value . "\n";
			$signed_headers[]    = $key;
		}

		$canonical_request = implode(
			"\n",
			[
				$method,
				$path,
				'',
				$canonical_headers,
				implode( ';', $signed_headers ),
				hash( 'sha256', $payload ),
			]
		);

		$signature = '';
		$key       = openssl_pkey_get_private( $private_key );

		if ( false === $key ) {
			throw new \RuntimeException( __( 'Amazon Pay private key is invalid.', 'subscriptionpro' ) );
		}

		$sign_ok = openssl_sign( $canonical_request, $signature, $key, OPENSSL_ALGO_SHA256 );
		openssl_free_key( $key );

		if ( ! $sign_ok ) {
			throw new \RuntimeException( __( 'Unable to sign the Amazon Pay request.', 'subscriptionpro' ) );
		}

		return sprintf(
			'AMZN-PAY-RSASSA-PSS-V2 PublicKeyId=%s, SignedHeaders=%s, Signature=%s',
			$public_key_id,
			implode( ';', $signed_headers ),
			base64_encode( $signature )
		);
	}

	private function api_host(): string {
		$region  = $this->region();
		$sandbox = (bool) $this->plugin->settings->get_option( 'amazon_pay_sandbox_mode', true );

		$hosts = [
			'us' => $sandbox ? 'pay-api.amazon.com' : 'pay-api.amazon.com',
			'eu' => $sandbox ? 'pay-api.amazon.eu' : 'pay-api.amazon.eu',
			'jp' => $sandbox ? 'pay-api.amazon.jp' : 'pay-api.amazon.jp',
		];

		return $hosts[ $region ] ?? $hosts['us'];
	}

	private function region(): string {
		$region = strtolower( (string) $this->plugin->settings->get_option( 'amazon_pay_region', 'us' ) );

		if ( ! in_array( $region, [ 'us', 'eu', 'jp' ], true ) ) {
			return 'us';
		}

		return $region;
	}
}
