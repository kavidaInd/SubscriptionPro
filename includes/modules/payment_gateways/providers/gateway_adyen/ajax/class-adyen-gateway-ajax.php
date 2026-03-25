<?php
/**
 * Adyen gateway AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_adyen\ajax;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\gateway_adyen\AdyenGatewayClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdyenGatewayAjax extends AbstractAjaxHandler {

	protected const NONCE = 'subscriptionpro_admin_nonce';

	private ?AdyenGatewayClient $client = null;

	private ?BillingEngine $billing_engine = null;

	public function register(): void {
		$this->register_actions(
			[
				'subscriptionpro_adyen_test_connection' => [ $this, 'handle_test_connection' ],
				'subscriptionpro_adyen_create_checkout' => [
					'handler' => [ $this, 'handle_create_checkout' ],
					'nonce'   => 'subscriptionpro_adyen_checkout',
					'public'  => true,
					'cap'     => '',
				],
			]
		);
	}

	public function handle_test_connection(): void {
		$response = $this->client()->test_connection();

		if ( empty( $response['success'] ) ) {
			$this->send_error( (string) ( $response['message'] ?? __( 'Adyen connection failed.', 'subscriptionpro' ) ), 400, 'adyen_connection_failed' );
		}

		$this->send_success(
			[
				'message' => (string) ( $response['message'] ?? __( 'Adyen connection succeeded.', 'subscriptionpro' ) ),
				'data'    => $response,
			]
		);
	}

	public function handle_create_checkout(): void {
		$plan         = $this->require_active_plan();
		$checkout     = $this->resolve_checkout_identity();
		$user_id      = $checkout['user_id'];
		$currency     = strtoupper( (string) ( $plan['currency'] ?? 'USD' ) );
		$subscription = $this->billing()->create_subscription( $user_id, (int) $plan['id'], 'adyen', [ 'status' => 'approval_pending', 'currency' => $currency ] );
		$reference    = 'subscriptionpro-sub-' . (int) ( $subscription['id'] ?? 0 );
		$response     = $this->client()->create_payment_link(
			[
				'merchantAccount'  => $this->client()->merchant_account(),
				'reference'        => $reference,
				'amount'           => [
					'currency' => $currency,
					'value'    => $this->to_minor_units( (float) ( $plan['price'] ?? 0 ), $currency ),
				],
				'returnUrl'        => add_query_arg(
					[
						'subscriptionpro_checkout' => 'success',
						'gateway'                  => 'adyen',
						'subscription_id'          => (int) ( $subscription['id'] ?? 0 ),
					],
					$this->current_request_url()
				),
				'shopperReference' => 'subscriptionpro-user-' . $user_id,
				'shopperEmail'     => $checkout['email'],
				'description'      => (string) ( $plan['name'] ?? __( 'Subscription plan', 'subscriptionpro' ) ),
				'countryCode'      => strtoupper( (string) get_user_meta( $user_id, 'subscriptionpro_billing_country', true ) ?: 'US' ),
				'metadata'         => [
					'subscriptionpro_subscription_id' => (string) ( $subscription['id'] ?? 0 ),
					'subscriptionpro_plan_id'         => (string) ( $plan['id'] ?? 0 ),
				],
			]
		);

		$url = is_array( $response ) ? (string) ( $response['url'] ?? $response['checkoutUrl'] ?? '' ) : '';

		if ( '' === $url ) {
			$this->send_error( __( 'Adyen did not return a checkout URL.', 'subscriptionpro' ), 400, 'adyen_checkout_failed' );
		}

		$this->store_subscription_gateway_meta(
			(int) ( $subscription['id'] ?? 0 ),
			[
				'gateway_subscription_id' => (string) ( $response['id'] ?? '' ),
				'gateway_customer_id'     => 'subscriptionpro-user-' . $user_id,
				'metadata'                => [
					'adyen_reference'    => $reference,
					'adyen_checkout_url' => $url,
				],
			]
		);

		$this->send_success(
			[
				'message'        => __( 'Adyen checkout created.', 'subscriptionpro' ),
				'subscriptionId' => (int) ( $subscription['id'] ?? 0 ),
				'url'            => $url,
			]
		);
	}

	private function client(): AdyenGatewayClient {
		if ( null === $this->client ) {
			$this->client = new AdyenGatewayClient( $this->plugin );
		}

		return $this->client;
	}

	private function billing(): BillingEngine {
		if ( null === $this->billing_engine ) {
			$this->billing_engine = new BillingEngine( $this->plugin );
		}

		return $this->billing_engine;
	}

	private function require_active_plan(): array {
		$plan_id = isset( $_POST['plan_id'] ) ? absint( wp_unslash( (string) $_POST['plan_id'] ) ) : 0;
		$plan    = $plan_id > 0 ? ( new PlansTable() )->find( $plan_id ) : null;

		if ( ! $plan || empty( $plan['is_active'] ) ) {
			$this->send_error( __( 'The selected plan is not available.', 'subscriptionpro' ), 404, 'plan_not_found' );
		}

		return $plan;
	}

	private function resolve_checkout_identity(): array {
		$user_id = get_current_user_id();
		$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
		$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '';

		if ( $user_id <= 0 ) {
			if ( '' === $email || ! is_email( $email ) ) {
				$this->send_error( __( 'A valid email address is required to continue with Adyen.', 'subscriptionpro' ), 400, 'missing_email' );
			}

			$user_id = $this->resolve_or_create_checkout_user( $email, $name );

			if ( $user_id <= 0 ) {
				$this->send_error( __( 'Unable to prepare a subscriber account for checkout.', 'subscriptionpro' ), 500, 'user_create_failed' );
			}
		} else {
			$user  = get_userdata( $user_id );
			$email = $user ? (string) $user->user_email : $email;
			$name  = $user ? (string) $user->display_name : $name;
		}

		return [
			'user_id' => $user_id,
			'email'   => $email,
			'name'    => $name,
		];
	}

	private function resolve_or_create_checkout_user( string $email, string $name ): int {
		$user = get_user_by( 'email', $email );

		if ( $user ) {
			if ( '' !== $name ) {
				wp_update_user(
					[
						'ID'           => $user->ID,
						'display_name' => $name,
					]
				);
			}

			return (int) $user->ID;
		}

		$base_username = sanitize_user( (string) current( explode( '@', $email ) ), true );
		$base_username = '' !== $base_username ? $base_username : 'subscriber';
		$username      = $base_username;

		while ( username_exists( $username ) ) {
			$username = $base_username . wp_rand( 100, 9999 );
		}

		$user_id = wp_insert_user(
			[
				'user_login'   => $username,
				'user_pass'    => wp_generate_password( 24, true, true ),
				'user_email'   => $email,
				'display_name' => '' !== $name ? $name : $username,
				'role'         => 'subscriber',
			]
		);

		return is_wp_error( $user_id ) ? 0 : (int) $user_id;
	}

	private function store_subscription_gateway_meta( int $subscription_id, array $data ): void {
		if ( $subscription_id <= 0 ) {
			return;
		}

		$table        = new SubscriptionsTable();
		$subscription = $table->find( $subscription_id );
		$metadata     = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
		$extra_meta   = is_array( $data['metadata'] ?? null ) ? $data['metadata'] : [];

		unset( $data['metadata'] );
		$data['metadata'] = array_merge( $metadata, $extra_meta );

		$table->update( $subscription_id, $data );
	}

	private function current_request_url(): string {
		$scheme = is_ssl() ? 'https://' : 'http://';
		$host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_HOST'] ) ) : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/';

		return $scheme . $host . $uri;
	}

	private function to_minor_units( float $amount, string $currency ): int {
		$zero_decimal = [ 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' ];

		if ( in_array( strtolower( $currency ), $zero_decimal, true ) ) {
			return max( 0, (int) round( $amount ) );
		}

		return max( 0, (int) round( $amount * 100 ) );
	}
}
