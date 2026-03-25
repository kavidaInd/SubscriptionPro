<?php
/**
 * Square gateway module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_square;

use SubscriptionPro\modules\gateway_square\ajax\SquareGatewayAjax;
use SubscriptionPro\modules\core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SquareGatewayModule extends AbstractModule {

    private ?SquareGatewayClient $client = null;

    private ?SquareWebhookHandler $webhook_handler = null;

    private ?SquareCheckoutShortcode $checkout_shortcode = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'square_', 'square' );
    }

    public function get_id(): string {
        return 'gateway_square';
    }

    public function boot(): void {
        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'square', 'square_', self::get_settings_schema() );
        }

        add_filter( 'subscriptionpro/gateways/registered', [ $this, 'register_gateway_slug' ] );
        add_filter( 'subscriptionpro/gateways/webhook_handler/square', [ $this, 'register_webhook_handler' ], 10, 4 );
        add_filter( 'subscriptionpro/billing/refund_gateway_response', [ $this, 'handle_refund_gateway_response' ], 10, 5 );

        add_shortcode( 'subscriptionpro_square_checkout', [ $this->get_checkout_shortcode(), 'render' ] );

        ( new SquareGatewayAjax( $this->plugin ) )->register();
    }

    public function register_gateway_slug( $gateways ): array {
        $gateways = is_array( $gateways ) ? $gateways : [];

        if ( ! in_array( 'square', $gateways, true ) ) {
            $gateways[] = 'square';
        }

        return $gateways;
    }

    public function register_webhook_handler( $handler, string $gateway, array $payload, $plugin ) {
        unset( $payload, $plugin );

        if ( 'square' !== $gateway ) {
            return $handler;
        }

        return $this->get_webhook_handler();
    }

    public function handle_refund_gateway_response( $response, string $gateway, array $invoice, float $amount, string $currency ) {
        if ( 'square' !== $gateway ) {
            return $response;
        }

        $payment_id = (string) ( $invoice['gateway_payment_intent_id'] ?? $invoice['gateway_invoice_id'] ?? '' );

        if ( '' === $payment_id ) {
            throw new \RuntimeException( __( 'Square payment reference is missing for this invoice.', 'subscriptionpro' ) );
        }

        return $this->get_client()->create_refund(
            [
                'idempotency_key' => wp_generate_uuid4(),
                'payment_id'      => $payment_id,
                'amount_money'    => [
                    'amount'   => $this->to_minor_units( $amount, $currency ),
                    'currency' => strtoupper( $currency ),
                ],
                'reason'          => sprintf(
                    'SubscriptionPro refund for invoice %s',
                    (string) ( $invoice['invoice_number'] ?? '' )
                ),
            ]
        );
    }

    public function get_client(): SquareGatewayClient {
        if ( null === $this->client ) {
            $this->client = new SquareGatewayClient( $this->plugin );
        }

        return $this->client;
    }

    public function get_webhook_handler(): SquareWebhookHandler {
        if ( null === $this->webhook_handler ) {
            $this->webhook_handler = new SquareWebhookHandler( $this->plugin, $this->get_client() );
        }

        return $this->webhook_handler;
    }

    public function get_checkout_shortcode(): SquareCheckoutShortcode {
        if ( null === $this->checkout_shortcode ) {
            $this->checkout_shortcode = new SquareCheckoutShortcode( $this->plugin );
        }

        return $this->checkout_shortcode;
    }

    public static function get_settings_schema(): array {
        return [
            'square_access_token'          => [ 'type' => 'text', 'default' => '' ],
            'square_application_id'        => [ 'type' => 'text', 'default' => '' ],
            'square_location_id'           => [ 'type' => 'text', 'default' => '' ],
            'square_environment'           => [ 'type' => 'select', 'default' => 'sandbox', 'options' => [ 'sandbox', 'live' ] ],
            'square_webhook_signature_key' => [ 'type' => 'text', 'default' => '' ],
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
