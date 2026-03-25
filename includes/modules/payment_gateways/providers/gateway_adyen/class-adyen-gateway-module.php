<?php
/**
 * Adyen gateway module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_adyen;

use SubscriptionPro\modules\gateway_adyen\ajax\AdyenGatewayAjax;
use SubscriptionPro\modules\core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AdyenGatewayModule extends AbstractModule {

    private ?AdyenGatewayClient $client = null;

    private ?AdyenWebhookHandler $webhook_handler = null;

    private ?AdyenCheckoutShortcode $checkout_shortcode = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'adyen_', 'adyen' );
    }

    public function get_id(): string {
        return 'gateway_adyen';
    }

    public function boot(): void {
        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'adyen', 'adyen_', self::get_settings_schema() );
        }

        add_filter( 'subscriptionpro/gateways/registered', [ $this, 'register_gateway_slug' ] );
        add_filter( 'subscriptionpro/gateways/webhook_handler/adyen', [ $this, 'register_webhook_handler' ], 10, 4 );
        add_filter( 'subscriptionpro/billing/refund_gateway_response', [ $this, 'handle_refund_gateway_response' ], 10, 5 );

        add_shortcode( 'subscriptionpro_adyen_checkout', [ $this->get_checkout_shortcode(), 'render' ] );

        ( new AdyenGatewayAjax( $this->plugin ) )->register();
    }

    public function register_gateway_slug( $gateways ): array {
        $gateways = is_array( $gateways ) ? $gateways : [];

        if ( ! in_array( 'adyen', $gateways, true ) ) {
            $gateways[] = 'adyen';
        }

        return $gateways;
    }

    public function register_webhook_handler( $handler, string $gateway, array $payload, $plugin ) {
        unset( $payload, $plugin );

        if ( 'adyen' !== $gateway ) {
            return $handler;
        }

        return $this->get_webhook_handler();
    }

    public function handle_refund_gateway_response( $response, string $gateway, array $invoice, float $amount, string $currency ) {
        if ( 'adyen' !== $gateway ) {
            return $response;
        }

        $psp_reference = (string) ( $invoice['gateway_payment_intent_id'] ?? $invoice['gateway_invoice_id'] ?? '' );

        if ( '' === $psp_reference ) {
            throw new \RuntimeException( __( 'Adyen PSP reference is missing for this invoice.', 'subscriptionpro' ) );
        }

        return $this->get_client()->create_refund(
            $psp_reference,
            [
                'merchantAccount' => $this->get_client()->merchant_account(),
                'amount'          => [
                    'currency' => strtoupper( $currency ),
                    'value'    => $this->to_minor_units( $amount, $currency ),
                ],
                'reference'       => sprintf(
                    'subscriptionpro-refund-%d',
                    (int) ( $invoice['id'] ?? 0 )
                ),
            ]
        );
    }

    public function get_client(): AdyenGatewayClient {
        if ( null === $this->client ) {
            $this->client = new AdyenGatewayClient( $this->plugin );
        }

        return $this->client;
    }

    public function get_webhook_handler(): AdyenWebhookHandler {
        if ( null === $this->webhook_handler ) {
            $this->webhook_handler = new AdyenWebhookHandler( $this->plugin, $this->get_client() );
        }

        return $this->webhook_handler;
    }

    public function get_checkout_shortcode(): AdyenCheckoutShortcode {
        if ( null === $this->checkout_shortcode ) {
            $this->checkout_shortcode = new AdyenCheckoutShortcode( $this->plugin );
        }

        return $this->checkout_shortcode;
    }

    public static function get_settings_schema(): array {
        return [
            'adyen_api_key'          => [ 'type' => 'text', 'default' => '' ],
            'adyen_client_key'       => [ 'type' => 'text', 'default' => '' ],
            'adyen_merchant_account' => [ 'type' => 'text', 'default' => '' ],
            'adyen_environment'      => [ 'type' => 'select', 'default' => 'test', 'options' => [ 'test', 'live' ] ],
            'adyen_webhook_hmac_key' => [ 'type' => 'text', 'default' => '' ],
        ];
    }

    private function to_minor_units( float $amount, string $currency ): int {
        $zero_decimal = [ 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' ];

        if ( in_array( strtolower( $currency ), $zero_decimal, true ) ) {
            return max( 0, (int) round( $amount ) );
        }

        return max( 0, (int) round( $amount * 100 ) );
    }
}
