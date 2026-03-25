<?php
/**
 * Amazon Pay gateway AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_amazon_pay\ajax;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\gateway_amazon_pay\AmazonPayGatewayClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AmazonPayGatewayAjax extends AbstractAjaxHandler {

	protected const NONCE = 'subscriptionpro_admin_nonce';

	private ?AmazonPayGatewayClient $client = null;

	private ?BillingEngine $billing_engine = null;

	public function register(): void {
		$this->register_actions(
			[
				'subscriptionpro_amazon_pay_test_connection' => [ $this, 'handle_test_connection' ],
				'subscriptionpro_amazon_pay_create_checkout' => [
					'handler' => [ $this, 'handle_create_checkout' ],
					'nonce'   => 'subscriptionpro_amazon_pay_checkout',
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
				'message' => __( 'Amazon Pay connection succeeded.', 'subscriptionpro' ),
				'data'    => $response,
			]
		);
	}

	public function handle_create_checkout(): void {
		$plan         = $this->require_active_plan();
		$checkout     = $this->resolve_checkout_identity();
		$currency     = strtoupper( (string) ( $plan['currency'] ?? 'USD' ) );
		$subscription = $this->billing()->create_subscription( $checkout['user_id'], (int) $plan['id'], 'amazon_pay', [ 'status' => 'approval_pending', 'currency' => $currency ] );
		$return_url   = add_query_arg(
			[
				'subscriptionpro_checkout' => 'amazon-pay-review',
				'gateway'                  => 'amazon_pay',
				'subscription_id'          => (int) ( $subscription['id'] ?? 0 ),
			],
			$this->current_request_url()
		);
		$response     = $this->client()->create_checkout_session(
			[
				'webCheckoutDetails'  => [
					'checkoutReviewReturnUrl' => $return_url,
					'checkoutResultReturnUrl' => add_query_arg(
						[
							'subscriptionpro_checkout' => 'success',
							'gateway'                  => 'amazon_pay',
							'subscription_id'          => (int) ( $subscription['id'] ?? 0 ),
						],
						$this->current_request_url()
					),
				],
				'storeId'             => $this->client()->store_id(),
				'chargePermissionType'=> 'Recurring',
				'paymentDetails'      => [
					'paymentIntent' => 'AuthorizeWithCapture',
					'chargeAmount'  => [
						'amount'       => number_format( (float) ( $plan['price'] ?? 0 ), 2, '.', '' ),
						'currencyCode' => $currency,
					],
				],
				'merchantMetadata'    => [
					'merchantReferenceId' => 'subscriptionpro-sub-' . (int) ( $subscription['id'] ?? 0 ),
					'merchantStoreName'   => get_bloginfo( 'name' ),
					'noteToBuyer'         => (string) ( $plan['name'] ?? __( 'Subscription plan', 'subscriptionpro' ) ),
					'customInformation'   => 'subscription:' . (int) ( $subscription['id'] ?? 0 ),
				],
				'platformId'          => 'A26EDUPKE5MR47',
			]
		);

		$checkout_id = (string) ( $response['checkoutSessionId'] ?? '' );
		$url         = (string) ( $response['webCheckoutDetails']['amazonPayRedirectUrl'] ?? '' );

		if ( '' === $checkout_id || '' === $url ) {
			$this->send_error( __( 'Amazon Pay did not return a checkout redirect URL.', 'subscriptionpro' ), 400, 'amazon_pay_checkout_failed' );
		}

		$this->store_subscription_gateway_meta(
			(int) ( $subscription['id'] ?? 0 ),
			[
				'gateway_subscription_id' => $checkout_id,
				'metadata'                => [
					'amazon_pay_checkout_session_id' => $checkout_id,
					'amazon_pay_checkout_url'        => $url,
				],
			]
		);

		$this->send_success(
			[
				'message'        => __( 'Amazon Pay checkout created.', 'subscriptionpro' ),
				'subscriptionId' => (int) ( $subscription['id'] ?? 0 ),
				'url'            => $url,
			]
		);
	}

	private function client(): AmazonPayGatewayClient {
		if ( null === $this->client ) {
			$this->client = new AmazonPayGatewayClient( $this->plugin );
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
				$this->send_error( __( 'A valid email address is required to continue with Amazon Pay.', 'subscriptionpro' ), 400, 'missing_email' );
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
}
