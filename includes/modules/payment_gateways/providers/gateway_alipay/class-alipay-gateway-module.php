<?php
/**
 * Alipay gateway module.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_alipay;

use SubscriptionPro\modules\gateway_alipay\ajax\AlipayGatewayAjax;
use SubscriptionPro\modules\core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AlipayGatewayModule extends AbstractModule {

    private ?AlipayGatewayClient $client = null;

    private ?AlipayWebhookHandler $webhook_handler = null;

    private ?AlipayCheckoutShortcode $shortcode = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'alipay_', 'alipay' );
    }

    public function get_id(): string {
        return 'gateway_alipay';
    }

    public function boot(): void {
        if ( method_exists( $this->plugin->settings, 'register_module_settings_schema' ) ) {
            $this->plugin->settings->register_module_settings_schema(
                'alipay',
                $this->get_settings_schema()
            );
        }

        add_filter(
            'subscriptionpro/gateways/registered',
            static function ( array $gateways ): array {
                $gateways['alipay'] = __( 'Alipay', 'subscriptionpro' );

                return $gateways;
            }
        );

        add_filter( 'subscriptionpro/gateways/webhook_handler/alipay', fn() => $this->webhook_handler() );
        add_filter( 'subscriptionpro/billing/refund_gateway_response', [ $this, 'handle_refund' ], 10, 3 );
        add_shortcode( 'subscriptionpro_alipay_checkout', [ $this->shortcode(), 'render' ] );

        ( new AlipayGatewayAjax( $this->plugin ) )->register();
    }

    public function client(): AlipayGatewayClient {
        if ( null === $this->client ) {
            $this->client = new AlipayGatewayClient( $this->plugin );
        }

        return $this->client;
    }

    public function webhook_handler(): AlipayWebhookHandler {
        if ( null === $this->webhook_handler ) {
            $this->webhook_handler = new AlipayWebhookHandler( $this->plugin, $this->client() );
        }

        return $this->webhook_handler;
    }

    public function shortcode(): AlipayCheckoutShortcode {
        if ( null === $this->shortcode ) {
            $this->shortcode = new AlipayCheckoutShortcode( $this->plugin );
        }

        return $this->shortcode;
    }

    public function handle_refund( array $result, string $gateway, array $invoice ): array {
        if ( 'alipay' !== $gateway ) {
            return $result;
        }

        $trade_no = (string) ( $invoice['gateway_invoice_id'] ?? '' );

        if ( '' === $trade_no ) {
            return [
                'success' => false,
                'message' => __( 'Missing Alipay trade number for refund.', 'subscriptionpro' ),
            ];
        }

        $response = $this->client()->refund_trade(
            [
                'trade_no'      => $trade_no,
                'refund_amount' => number_format( (float) ( $invoice['total'] ?? 0 ), 2, '.', '' ),
                'refund_reason' => __( 'SubscriptionPro refund', 'subscriptionpro' ),
            ]
        );

        return [
            'success' => ! empty( $response['success'] ),
            'message' => (string) ( $response['message'] ?? '' ),
            'data'    => $response['data'] ?? [],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function get_settings_schema(): array {
        return [
            'alipay_app_id'               => [ 'type' => 'text', 'default' => '' ],
            'alipay_seller_id'            => [ 'type' => 'text', 'default' => '' ],
            'alipay_merchant_private_key' => [ 'type' => 'textarea', 'default' => '' ],
            'alipay_alipay_public_key'    => [ 'type' => 'textarea', 'default' => '' ],
            'alipay_environment'          => [ 'type' => 'select', 'default' => 'sandbox', 'options' => [ 'sandbox', 'live' ] ],
        ];
    }
}
