<?php
/**
 * Amazon Pay gateway module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_amazon_pay;

use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\gateway_amazon_pay\ajax\AmazonPayGatewayAjax;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AmazonPayGatewayModule extends AbstractModule {

	private ?AmazonPayGatewayClient $client = null;

	private ?AmazonPayWebhookHandler $webhook_handler = null;

	private ?AmazonPayCheckoutShortcode $checkout_shortcode = null;

	public function __construct( $plugin ) {
		parent::__construct( $plugin );
		$this->plugin->settings->register_module_prefix( 'amazon_pay_', 'amazon_pay' );
	}

	public function get_id(): string {
		return 'gateway_amazon_pay';
	}

	public function boot(): void {
		if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
			$this->plugin->settings->register_settings_schema( 'amazon_pay', 'amazon_pay_', self::get_settings_schema() );
		}

		add_filter( 'subscriptionpro/gateways/registered', [ $this, 'register_gateway_slug' ] );
		add_filter( 'subscriptionpro/gateways/webhook_handler/amazon_pay', [ $this, 'register_webhook_handler' ], 10, 4 );
		add_filter( 'subscriptionpro/billing/refund_gateway_response', [ $this, 'handle_refund_gateway_response' ], 10, 5 );

		add_shortcode( 'subscriptionpro_amazon_pay_checkout', [ $this->get_checkout_shortcode(), 'render' ] );

		( new AmazonPayGatewayAjax( $this->plugin ) )->register();
	}

	public function register_gateway_slug( $gateways ): array {
		$gateways = is_array( $gateways ) ? $gateways : [];

		if ( ! in_array( 'amazon_pay', $gateways, true ) ) {
			$gateways[] = 'amazon_pay';
		}

		return $gateways;
	}

	public function register_webhook_handler( $handler, string $gateway, array $payload, $plugin ) {
		unset( $payload, $plugin );

		if ( 'amazon_pay' !== $gateway ) {
			return $handler;
		}

		return $this->get_webhook_handler();
	}

	public function handle_refund_gateway_response( $response, string $gateway, array $invoice, float $amount, string $currency ) {
		if ( 'amazon_pay' !== $gateway ) {
			return $response;
		}

		$charge_id = (string) ( $invoice['gateway_payment_intent_id'] ?? $invoice['gateway_invoice_id'] ?? '' );

		if ( '' === $charge_id ) {
			throw new \RuntimeException( __( 'Amazon Pay charge reference is missing for this invoice.', 'subscriptionpro' ) );
		}

		return $this->get_client()->create_refund(
			$charge_id,
			[
				'refundAmount'    => [
					'amount'       => number_format( $amount, 2, '.', '' ),
					'currencyCode' => strtoupper( $currency ),
				],
				'softDescriptor' => sprintf(
					'INV %s',
					(string) ( $invoice['invoice_number'] ?? '' )
				),
			]
		);
	}

	public function get_client(): AmazonPayGatewayClient {
		if ( null === $this->client ) {
			$this->client = new AmazonPayGatewayClient( $this->plugin );
		}

		return $this->client;
	}

	public function get_webhook_handler(): AmazonPayWebhookHandler {
		if ( null === $this->webhook_handler ) {
			$this->webhook_handler = new AmazonPayWebhookHandler( $this->plugin, $this->get_client() );
		}

		return $this->webhook_handler;
	}

	public function get_checkout_shortcode(): AmazonPayCheckoutShortcode {
		if ( null === $this->checkout_shortcode ) {
			$this->checkout_shortcode = new AmazonPayCheckoutShortcode( $this->plugin );
		}

		return $this->checkout_shortcode;
	}

	public static function get_settings_schema(): array {
		return [
			'amazon_pay_merchant_id'  => [ 'type' => 'text', 'default' => '' ],
			'amazon_pay_store_id'     => [ 'type' => 'text', 'default' => '' ],
			'amazon_pay_public_key_id'=> [ 'type' => 'text', 'default' => '' ],
			'amazon_pay_private_key'  => [ 'type' => 'textarea', 'default' => '' ],
			'amazon_pay_region'       => [ 'type' => 'select', 'default' => 'us', 'options' => [ 'us', 'eu', 'jp' ] ],
			'amazon_pay_sandbox_mode' => [ 'type' => 'bool', 'default' => true ],
		];
	}
}
