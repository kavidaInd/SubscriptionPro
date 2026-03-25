<?php
/**
 * Payment gateways AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\payment_gateways\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;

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
		$data = $this->sanitize_fields( (array) wp_unslash( $_POST ), $this->get_settings_schema() );

		if ( ! $this->plugin->settings->save_module_settings( 'billing', $this->build_billing_payload( $data ) ) ) {
			$this->send_error( __( 'Failed to save payment gateway settings.', 'subscriptionpro' ), 500, 'save_failed' );
		}

		foreach ( $this->build_module_payloads( $data ) as $module_id => $payload ) {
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
			'square_access_token'                      => [ 'type' => 'text', 'default' => '' ],
			'square_application_id'                    => [ 'type' => 'text', 'default' => '' ],
			'square_location_id'                       => [ 'type' => 'text', 'default' => '' ],
			'square_environment'                       => [ 'type' => 'select', 'default' => 'sandbox', 'options' => [ 'sandbox', 'live' ] ],
			'square_webhook_signature_key'             => [ 'type' => 'text', 'default' => '' ],
			'manual_payment_instructions_html'         => [ 'type' => 'textarea', 'default' => '' ],
			'manual_payment_confirmation_template_key' => [ 'type' => 'text', 'default' => 'manual_payment_pending' ],
		];
	}

	private function build_billing_payload( array $data ): array {
		return [
			'billing_gateway_manual_enabled'   => (bool) ( $data['billing_gateway_manual_enabled'] ?? false ),
			'billing_gateway_stripe_enabled'   => (bool) ( $data['billing_gateway_stripe_enabled'] ?? false ),
			'billing_gateway_paypal_enabled'   => (bool) ( $data['billing_gateway_paypal_enabled'] ?? false ),
			'billing_gateway_paddle_enabled'   => (bool) ( $data['billing_gateway_paddle_enabled'] ?? false ),
			'billing_gateway_razorpay_enabled' => (bool) ( $data['billing_gateway_razorpay_enabled'] ?? false ),
			'billing_gateway_mollie_enabled'   => (bool) ( $data['billing_gateway_mollie_enabled'] ?? false ),
			'billing_gateway_adyen_enabled'    => (bool) ( $data['billing_gateway_adyen_enabled'] ?? false ),
			'billing_gateway_alipay_enabled'   => (bool) ( $data['billing_gateway_alipay_enabled'] ?? false ),
			'billing_gateway_square_enabled'   => (bool) ( $data['billing_gateway_square_enabled'] ?? false ),
		];
	}

	private function build_module_payloads( array $data ): array {
		return [
			'stripe'  => [
				'stripe_secret_key'               => (string) ( $data['stripe_secret_key'] ?? '' ),
				'stripe_publishable_key'          => (string) ( $data['stripe_publishable_key'] ?? '' ),
				'stripe_webhook_secret'           => (string) ( $data['stripe_webhook_secret'] ?? '' ),
				'stripe_mode'                     => (string) ( $data['stripe_mode'] ?? 'test' ),
				'stripe_tax_enabled'              => (bool) ( $data['stripe_tax_enabled'] ?? false ),
				'stripe_express_checkout_enabled' => (bool) ( $data['stripe_express_checkout_enabled'] ?? false ),
			],
			'paypal'  => [
				'paypal_client_id'             => (string) ( $data['paypal_client_id'] ?? '' ),
				'paypal_client_secret'         => (string) ( $data['paypal_client_secret'] ?? '' ),
				'paypal_sandbox_mode'          => (bool) ( $data['paypal_sandbox_mode'] ?? true ),
				'paypal_webhook_id'            => (string) ( $data['paypal_webhook_id'] ?? '' ),
				'paypal_smart_buttons_enabled' => (bool) ( $data['paypal_smart_buttons_enabled'] ?? true ),
			],
			'paddle'  => [
				'paddle_seller_id'      => (string) ( $data['paddle_seller_id'] ?? '' ),
				'paddle_api_key'        => (string) ( $data['paddle_api_key'] ?? '' ),
				'paddle_client_token'   => (string) ( $data['paddle_client_token'] ?? '' ),
				'paddle_webhook_secret' => (string) ( $data['paddle_webhook_secret'] ?? '' ),
				'paddle_sandbox_mode'   => (bool) ( $data['paddle_sandbox_mode'] ?? true ),
			],
			'razorpay' => [
				'razorpay_key_id'         => (string) ( $data['razorpay_key_id'] ?? '' ),
				'razorpay_key_secret'     => (string) ( $data['razorpay_key_secret'] ?? '' ),
				'razorpay_webhook_secret' => (string) ( $data['razorpay_webhook_secret'] ?? '' ),
			],
			'mollie'  => [ 'mollie_api_key' => (string) ( $data['mollie_api_key'] ?? '' ) ],
			'adyen'   => [
				'adyen_api_key'          => (string) ( $data['adyen_api_key'] ?? '' ),
				'adyen_client_key'       => (string) ( $data['adyen_client_key'] ?? '' ),
				'adyen_merchant_account' => (string) ( $data['adyen_merchant_account'] ?? '' ),
				'adyen_environment'      => (string) ( $data['adyen_environment'] ?? 'test' ),
				'adyen_webhook_hmac_key' => (string) ( $data['adyen_webhook_hmac_key'] ?? '' ),
			],
			'alipay' => [
				'alipay_app_id'               => (string) ( $data['alipay_app_id'] ?? '' ),
				'alipay_seller_id'            => (string) ( $data['alipay_seller_id'] ?? '' ),
				'alipay_merchant_private_key' => (string) ( $data['alipay_merchant_private_key'] ?? '' ),
				'alipay_alipay_public_key'    => (string) ( $data['alipay_alipay_public_key'] ?? '' ),
				'alipay_environment'          => (string) ( $data['alipay_environment'] ?? 'sandbox' ),
			],
			'square'  => [
				'square_access_token'          => (string) ( $data['square_access_token'] ?? '' ),
				'square_application_id'        => (string) ( $data['square_application_id'] ?? '' ),
				'square_location_id'           => (string) ( $data['square_location_id'] ?? '' ),
				'square_environment'           => (string) ( $data['square_environment'] ?? 'sandbox' ),
				'square_webhook_signature_key' => (string) ( $data['square_webhook_signature_key'] ?? '' ),
			],
			'manual'  => [
				'manual_payment_instructions_html'         => wp_kses_post( (string) ( $data['manual_payment_instructions_html'] ?? '' ) ),
				'manual_payment_confirmation_template_key' => sanitize_key( (string) ( $data['manual_payment_confirmation_template_key'] ?? 'manual_payment_pending' ) ),
			],
		];
	}

}
