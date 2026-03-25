<?php
/**
 * Square gateway AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_square\ajax;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\gateway_square\SquareGatewayClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SquareGatewayAjax extends AbstractAjaxHandler {

	protected const NONCE = 'subscriptionpro_admin_nonce';

	private ?SquareGatewayClient $client = null;

	private ?BillingEngine $billing_engine = null;

	public function register(): void {
		$this->register_actions(
			[
				'subscriptionpro_square_test_connection' => [ $this, 'handle_test_connection' ],
				'subscriptionpro_square_create_checkout' => [
					'handler' => [ $this, 'handle_create_checkout' ],
					'nonce'   => 'subscriptionpro_square_checkout',
					'public'  => true,
					'cap'     => '',
				],
			]
		);
	}

	public function handle_test_connection(): void {
		$response = $this->client()->test_connection();

		$this->send_success(
			[
				'message' => __( 'Square connection succeeded.', 'subscriptionpro' ),
				'data'    => $response,
			]
		);
	}

	public function handle_create_checkout(): void {
		$plan         = $this->require_active_plan();
		$checkout     = $this->resolve_checkout_identity();
		$currency     = strtoupper( (string) ( $plan['currency'] ?? 'USD' ) );
		$subscription = $this->billing()->create_subscription( $checkout['user_id'], (int) $plan['id'], 'square', [ 'status' => 'approval_pending', 'currency' => $currency ] );
		$reference    = 'subscriptionpro-sub-' . (int) ( $subscription['id'] ?? 0 );
		$response     = $this->client()->create_payment_link(
			[
				'idempotency_key' => wp_generate_uuid4(),
				'quick_pay'       => [
					'name'        => (string) ( $plan['name'] ?? __( 'Subscription plan', 'subscriptionpro' ) ),
					'price_money' => [
						'amount'   => $this->to_minor_units( (float) ( $plan['price'] ?? 0 ), $currency ),
						'currency' => $currency,
					],
					'location_id' => $this->client()->location_id(),
				],
				'order'           => [
					'location_id'  => $this->client()->location_id(),
					'reference_id' => $reference,
					'line_items'   => [
						[
							'name'             => (string) ( $plan['name'] ?? __( 'Subscription plan', 'subscriptionpro' ) ),
							'quantity'         => '1',
							'base_price_money' => [
								'amount'   => $this->to_minor_units( (float) ( $plan['price'] ?? 0 ), $currency ),
								'currency' => $currency,
							],
							'note'             => $reference,
						],
					],
				],
				'checkout_options' => [
					'redirect_url' => add_query_arg(
						[
							'subscriptionpro_checkout' => 'success',
							'gateway'                  => 'square',
							'subscription_id'          => (int) ( $subscription['id'] ?? 0 ),
						],
						$this->current_request_url()
					),
				],
			]
		);

		$payment_link = is_array( $response['payment_link'] ?? null ) ? $response['payment_link'] : [];
		$orders       = is_array( $response['related_resources']['orders'] ?? null ) ? $response['related_resources']['orders'] : [];
		$order_id     = ! empty( $orders[0]['id'] ) ? (string) $orders[0]['id'] : '';
		$url          = (string) ( $payment_link['url'] ?? '' );

		if ( '' === $url ) {
			$this->send_error( __( 'Square did not return a checkout URL.', 'subscriptionpro' ), 400, 'square_checkout_failed' );
		}

		$this->store_subscription_gateway_meta(
			(int) ( $subscription['id'] ?? 0 ),
			[
				'gateway_subscription_id' => '' !== $order_id ? $order_id : (string) ( $payment_link['id'] ?? '' ),
				'metadata'                => [
					'square_payment_link_id' => (string) ( $payment_link['id'] ?? '' ),
					'square_order_id'        => $order_id,
					'square_checkout_url'    => $url,
					'square_reference'       => $reference,
				],
			]
		);

		$this->send_success(
			[
				'message'        => __( 'Square checkout created.', 'subscriptionpro' ),
				'subscriptionId' => (int) ( $subscription['id'] ?? 0 ),
				'url'            => $url,
			]
		);
	}

	private function client(): SquareGatewayClient {
		if ( null === $this->client ) {
			$this->client = new SquareGatewayClient( $this->plugin );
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
				$this->send_error( __( 'A valid email address is required to continue with Square.', 'subscriptionpro' ), 400, 'missing_email' );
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
