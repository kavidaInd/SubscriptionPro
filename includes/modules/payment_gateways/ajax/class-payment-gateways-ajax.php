<?php
/**
 * Payment gateways AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\payment_gateways\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\payment_gateways\PaymentGatewaysModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PaymentGatewaysAjax extends AbstractAjaxHandler {

	protected const NONCE = 'subscriptionpro_admin_nonce';

	public function register(): void {
		$this->register_actions(
			[
				'subscriptionpro_save_payment_gateway_settings' => [ $this, 'handle_save_settings' ],
			]
		);
	}

	public function handle_save_settings(): void {
		$raw_post = (array) wp_unslash( $_POST );
		$data     = $this->sanitize_fields( $raw_post, $this->get_settings_schema() );

		if ( ! $this->plugin->settings->save_module_settings( 'billing', $this->build_billing_payload( $data, $raw_post ) ) ) {
			$this->send_error( __( 'Failed to save payment gateway settings.', 'subscriptionpro' ), 500, 'save_failed' );
		}

		foreach ( $this->build_module_payloads( $data, $raw_post ) as $module_id => $payload ) {
			$this->plugin->settings->save_module_settings( $module_id, $payload );
		}

		$this->send_success(
			[
				'message'       => __( 'Payment gateway settings saved.', 'subscriptionpro' ),
				'trigger_event' => [
					[
						'name'   => 'subscriptionpro:payment-gateways-saved',
						'detail' => [ 'module' => 'payment_gateways' ],
					],
				],
			]
		);
	}

	private function get_settings_schema(): array {
		return [
			'billing_gateway_manual_enabled'           => [ 'type' => 'bool', 'default' => true ],
			'billing_gateway_stripe_enabled'           => [ 'type' => 'bool', 'default' => false ],
			'billing_gateway_paypal_enabled'           => [ 'type' => 'bool', 'default' => false ],
			'billing_gateway_paddle_enabled'           => [ 'type' => 'bool', 'default' => false ],
			'billing_gateway_razorpay_enabled'         => [ 'type' => 'bool', 'default' => false ],
			'billing_gateway_mollie_enabled'           => [ 'type' => 'bool', 'default' => false ],
			'billing_gateway_adyen_enabled'            => [ 'type' => 'bool', 'default' => false ],
			'billing_gateway_alipay_enabled'           => [ 'type' => 'bool', 'default' => false ],
			'billing_gateway_amazon_pay_enabled'       => [ 'type' => 'bool', 'default' => false ],
			'billing_gateway_square_enabled'           => [ 'type' => 'bool', 'default' => false ],
			'stripe_secret_key'                        => [ 'type' => 'text', 'default' => '' ],
			'stripe_publishable_key'                   => [ 'type' => 'text', 'default' => '' ],
			'stripe_webhook_secret'                    => [ 'type' => 'text', 'default' => '' ],
			'stripe_mode'                              => [ 'type' => 'select', 'default' => 'test', 'options' => [ 'test', 'live' ] ],
			'stripe_tax_enabled'                       => [ 'type' => 'bool', 'default' => false ],
			'stripe_express_checkout_enabled'          => [ 'type' => 'bool', 'default' => false ],
			'paypal_client_id'                         => [ 'type' => 'text', 'default' => '' ],
			'paypal_client_secret'                     => [ 'type' => 'text', 'default' => '' ],
			'paypal_sandbox_mode'                      => [ 'type' => 'bool', 'default' => true ],
			'paypal_webhook_id'                        => [ 'type' => 'text', 'default' => '' ],
			'paypal_smart_buttons_enabled'             => [ 'type' => 'bool', 'default' => true ],
			'paddle_seller_id'                         => [ 'type' => 'text', 'default' => '' ],
			'paddle_api_key'                           => [ 'type' => 'text', 'default' => '' ],
			'paddle_client_token'                      => [ 'type' => 'text', 'default' => '' ],
			'paddle_webhook_secret'                    => [ 'type' => 'text', 'default' => '' ],
			'paddle_sandbox_mode'                      => [ 'type' => 'bool', 'default' => true ],
			'razorpay_key_id'                          => [ 'type' => 'text', 'default' => '' ],
			'razorpay_key_secret'                      => [ 'type' => 'text', 'default' => '' ],
			'razorpay_webhook_secret'                  => [ 'type' => 'text', 'default' => '' ],
			'mollie_api_key'                           => [ 'type' => 'text', 'default' => '' ],
			'adyen_api_key'                            => [ 'type' => 'text', 'default' => '' ],
			'adyen_client_key'                         => [ 'type' => 'text', 'default' => '' ],
			'adyen_merchant_account'                   => [ 'type' => 'text', 'default' => '' ],
			'adyen_environment'                        => [ 'type' => 'select', 'default' => 'test', 'options' => [ 'test', 'live' ] ],
			'adyen_webhook_hmac_key'                   => [ 'type' => 'text', 'default' => '' ],
			'alipay_app_id'                            => [ 'type' => 'text', 'default' => '' ],
			'alipay_seller_id'                         => [ 'type' => 'text', 'default' => '' ],
			'alipay_merchant_private_key'              => [ 'type' => 'textarea', 'default' => '' ],
			'alipay_alipay_public_key'                 => [ 'type' => 'textarea', 'default' => '' ],
			'alipay_environment'                       => [ 'type' => 'select', 'default' => 'sandbox', 'options' => [ 'sandbox', 'live' ] ],
			'amazon_pay_merchant_id'                   => [ 'type' => 'text', 'default' => '' ],
			'amazon_pay_store_id'                      => [ 'type' => 'text', 'default' => '' ],
			'amazon_pay_public_key_id'                 => [ 'type' => 'text', 'default' => '' ],
			'amazon_pay_private_key'                   => [ 'type' => 'textarea', 'default' => '' ],
			'amazon_pay_region'                        => [ 'type' => 'select', 'default' => 'us', 'options' => [ 'us', 'eu', 'jp' ] ],
			'amazon_pay_sandbox_mode'                  => [ 'type' => 'bool', 'default' => true ],
			'square_access_token'                      => [ 'type' => 'text', 'default' => '' ],
			'square_application_id'                    => [ 'type' => 'text', 'default' => '' ],
			'square_location_id'                       => [ 'type' => 'text', 'default' => '' ],
			'square_environment'                       => [ 'type' => 'select', 'default' => 'sandbox', 'options' => [ 'sandbox', 'live' ] ],
			'square_webhook_signature_key'             => [ 'type' => 'text', 'default' => '' ],
			'manual_payment_instructions_html'         => [ 'type' => 'textarea', 'default' => '' ],
			'manual_payment_confirmation_template_key' => [ 'type' => 'text', 'default' => 'manual_payment_pending' ],
		];
	}

	private function build_billing_payload( array $data, array $raw_post ): array {
		$current = $this->plugin->settings->get_module_settings( 'billing' );
		$payload = [];

		foreach ( $this->get_billing_toggle_keys() as $key ) {
			$payload[ $key ] = $this->resolve_billing_toggle( $key, $data, $raw_post, $current );
		}

		return $payload;
	}

	private function resolve_billing_toggle( string $key, array $data, array $raw_post, array $current ): bool {
		if ( ! $this->payment_gateways_module()->is_toggle_allowed( $key ) ) {
			return false;
		}

		if ( array_key_exists( $key, $raw_post ) ) {
			return (bool) ( $data[ $key ] ?? false );
		}

		return ! empty( $current[ $key ] );
	}

	private function build_module_payloads( array $data, array $raw_post ): array {
		$stripe_current     = $this->plugin->settings->get_module_settings( 'stripe' );
		$paypal_current     = $this->plugin->settings->get_module_settings( 'paypal' );
		$paddle_current     = $this->plugin->settings->get_module_settings( 'paddle' );
		$razorpay_current   = $this->plugin->settings->get_module_settings( 'razorpay' );
		$mollie_current     = $this->plugin->settings->get_module_settings( 'mollie' );
		$adyen_current      = $this->plugin->settings->get_module_settings( 'adyen' );
		$alipay_current     = $this->plugin->settings->get_module_settings( 'alipay' );
		$amazon_pay_current = $this->plugin->settings->get_module_settings( 'amazon_pay' );
		$square_current     = $this->plugin->settings->get_module_settings( 'square' );
		$manual_current     = $this->plugin->settings->get_module_settings( 'manual' );

		return [
			'stripe'  => [
				'stripe_secret_key'               => (string) $this->resolve_module_field( 'stripe_secret_key', $data, $raw_post, $stripe_current, '' ),
				'stripe_publishable_key'          => (string) $this->resolve_module_field( 'stripe_publishable_key', $data, $raw_post, $stripe_current, '' ),
				'stripe_webhook_secret'           => (string) $this->resolve_module_field( 'stripe_webhook_secret', $data, $raw_post, $stripe_current, '' ),
				'stripe_mode'                     => (string) $this->resolve_module_field( 'stripe_mode', $data, $raw_post, $stripe_current, 'test' ),
				'stripe_tax_enabled'              => (bool) $this->resolve_module_field( 'stripe_tax_enabled', $data, $raw_post, $stripe_current, false ),
				'stripe_express_checkout_enabled' => (bool) $this->resolve_module_field( 'stripe_express_checkout_enabled', $data, $raw_post, $stripe_current, false ),
			],
			'paypal'  => [
				'paypal_client_id'             => (string) $this->resolve_module_field( 'paypal_client_id', $data, $raw_post, $paypal_current, '' ),
				'paypal_client_secret'         => (string) $this->resolve_module_field( 'paypal_client_secret', $data, $raw_post, $paypal_current, '' ),
				'paypal_sandbox_mode'          => (bool) $this->resolve_module_field( 'paypal_sandbox_mode', $data, $raw_post, $paypal_current, true ),
				'paypal_webhook_id'            => (string) $this->resolve_module_field( 'paypal_webhook_id', $data, $raw_post, $paypal_current, '' ),
				'paypal_smart_buttons_enabled' => (bool) $this->resolve_module_field( 'paypal_smart_buttons_enabled', $data, $raw_post, $paypal_current, true ),
			],
			'paddle'  => [
				'paddle_seller_id'      => (string) $this->resolve_module_field( 'paddle_seller_id', $data, $raw_post, $paddle_current, '' ),
				'paddle_api_key'        => (string) $this->resolve_module_field( 'paddle_api_key', $data, $raw_post, $paddle_current, '' ),
				'paddle_client_token'   => (string) $this->resolve_module_field( 'paddle_client_token', $data, $raw_post, $paddle_current, '' ),
				'paddle_webhook_secret' => (string) $this->resolve_module_field( 'paddle_webhook_secret', $data, $raw_post, $paddle_current, '' ),
				'paddle_sandbox_mode'   => (bool) $this->resolve_module_field( 'paddle_sandbox_mode', $data, $raw_post, $paddle_current, true ),
			],
			'razorpay' => [
				'razorpay_key_id'         => (string) $this->resolve_module_field( 'razorpay_key_id', $data, $raw_post, $razorpay_current, '' ),
				'razorpay_key_secret'     => (string) $this->resolve_module_field( 'razorpay_key_secret', $data, $raw_post, $razorpay_current, '' ),
				'razorpay_webhook_secret' => (string) $this->resolve_module_field( 'razorpay_webhook_secret', $data, $raw_post, $razorpay_current, '' ),
			],
			'mollie'  => [ 'mollie_api_key' => (string) $this->resolve_module_field( 'mollie_api_key', $data, $raw_post, $mollie_current, '' ) ],
			'adyen'   => [
				'adyen_api_key'          => (string) $this->resolve_module_field( 'adyen_api_key', $data, $raw_post, $adyen_current, '' ),
				'adyen_client_key'       => (string) $this->resolve_module_field( 'adyen_client_key', $data, $raw_post, $adyen_current, '' ),
				'adyen_merchant_account' => (string) $this->resolve_module_field( 'adyen_merchant_account', $data, $raw_post, $adyen_current, '' ),
				'adyen_environment'      => (string) $this->resolve_module_field( 'adyen_environment', $data, $raw_post, $adyen_current, 'test' ),
				'adyen_webhook_hmac_key' => (string) $this->resolve_module_field( 'adyen_webhook_hmac_key', $data, $raw_post, $adyen_current, '' ),
			],
			'alipay' => [
				'alipay_app_id'               => (string) $this->resolve_module_field( 'alipay_app_id', $data, $raw_post, $alipay_current, '' ),
				'alipay_seller_id'            => (string) $this->resolve_module_field( 'alipay_seller_id', $data, $raw_post, $alipay_current, '' ),
				'alipay_merchant_private_key' => (string) $this->resolve_module_field( 'alipay_merchant_private_key', $data, $raw_post, $alipay_current, '' ),
				'alipay_alipay_public_key'    => (string) $this->resolve_module_field( 'alipay_alipay_public_key', $data, $raw_post, $alipay_current, '' ),
				'alipay_environment'          => (string) $this->resolve_module_field( 'alipay_environment', $data, $raw_post, $alipay_current, 'sandbox' ),
			],
			'amazon_pay' => [
				'amazon_pay_merchant_id'  => (string) $this->resolve_module_field( 'amazon_pay_merchant_id', $data, $raw_post, $amazon_pay_current, '' ),
				'amazon_pay_store_id'     => (string) $this->resolve_module_field( 'amazon_pay_store_id', $data, $raw_post, $amazon_pay_current, '' ),
				'amazon_pay_public_key_id'=> (string) $this->resolve_module_field( 'amazon_pay_public_key_id', $data, $raw_post, $amazon_pay_current, '' ),
				'amazon_pay_private_key'  => (string) $this->resolve_module_field( 'amazon_pay_private_key', $data, $raw_post, $amazon_pay_current, '' ),
				'amazon_pay_region'       => (string) $this->resolve_module_field( 'amazon_pay_region', $data, $raw_post, $amazon_pay_current, 'us' ),
				'amazon_pay_sandbox_mode' => (bool) $this->resolve_module_field( 'amazon_pay_sandbox_mode', $data, $raw_post, $amazon_pay_current, true ),
			],
			'square'  => [
				'square_access_token'          => (string) $this->resolve_module_field( 'square_access_token', $data, $raw_post, $square_current, '' ),
				'square_application_id'        => (string) $this->resolve_module_field( 'square_application_id', $data, $raw_post, $square_current, '' ),
				'square_location_id'           => (string) $this->resolve_module_field( 'square_location_id', $data, $raw_post, $square_current, '' ),
				'square_environment'           => (string) $this->resolve_module_field( 'square_environment', $data, $raw_post, $square_current, 'sandbox' ),
				'square_webhook_signature_key' => (string) $this->resolve_module_field( 'square_webhook_signature_key', $data, $raw_post, $square_current, '' ),
			],
			'manual'  => [
				'manual_payment_instructions_html'         => wp_kses_post( (string) $this->resolve_module_field( 'manual_payment_instructions_html', $data, $raw_post, $manual_current, '' ) ),
				'manual_payment_confirmation_template_key' => sanitize_key( (string) $this->resolve_module_field( 'manual_payment_confirmation_template_key', $data, $raw_post, $manual_current, 'manual_payment_pending' ) ),
			],
		];
	}

	private function resolve_module_field( string $key, array $data, array $raw_post, array $current, $default ) {
		if ( array_key_exists( $key, $raw_post ) ) {
			return $data[ $key ] ?? $default;
		}

		return $current[ $key ] ?? $default;
	}

	/**
	 * @return string[]
	 */
	private function get_billing_toggle_keys(): array {
		return $this->payment_gateways_module()->get_billing_gateway_toggle_keys();
	}

	private function payment_gateways_module(): PaymentGatewaysModule {
		$module = $this->plugin->modules->get( 'payment_gateways' );

		if ( ! $module instanceof PaymentGatewaysModule ) {
			throw new \RuntimeException( 'Payment gateways module is not available.' );
		}

		return $module;
	}

}
