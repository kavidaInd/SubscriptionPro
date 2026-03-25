<?php
/**
 * Generic checkout launcher shortcode and block.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CheckoutBlock {

    private Plugin $plugin;

    private PlansTable $plans;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
        $this->plans  = new PlansTable();
    }

    public function register(): void {
        add_shortcode( 'subscriptionpro_checkout_launcher', [ $this, 'render_shortcode' ] );

        register_block_type(
            __DIR__ . '/blocks/checkout-launcher/block.json',
            [
                'render_callback' => [ $this, 'render_block' ],
            ]
        );
    }

    public function render_block( array $attributes = [] ): string {
        return $this->render_checkout(
            [
                'plan'             => (string) ( $attributes['planSlug'] ?? '' ),
                'gateway'          => (string) ( $attributes['gateway'] ?? 'all' ),
                'show_description' => ! empty( $attributes['showDescription'] ) ? 'yes' : 'no',
                'title'            => (string) ( $attributes['title'] ?? '' ),
            ]
        );
    }

    public function render_shortcode( array $atts ): string {
        return $this->render_checkout(
            shortcode_atts(
                [
                    'plan'             => '',
                    'gateway'          => 'all',
                    'show_description' => 'yes',
                    'title'            => '',
                ],
                $atts,
                'subscriptionpro_checkout_launcher'
            )
        );
    }

    private function render_checkout( array $atts ): string {
        $plan_slug = sanitize_title( (string) ( $atts['plan'] ?? '' ) );
        $gateway   = sanitize_key( (string) ( $atts['gateway'] ?? 'all' ) );
        $plan      = $this->find_plan_by_slug( $plan_slug );

        if ( ! $plan ) {
            return '<div class="subscriptionpro-checkout-launcher subscriptionpro-checkout-launcher--empty"><p>' . esc_html__( 'Please select a valid plan before rendering the checkout launcher.', 'subscriptionpro' ) . '</p></div>';
        }

        $available_gateways = $this->get_available_gateway_shortcodes( $plan_slug, $gateway );

        if ( empty( $available_gateways ) ) {
            return '<div class="subscriptionpro-checkout-launcher subscriptionpro-checkout-launcher--empty"><p>' . esc_html__( 'No enabled checkout gateways are available for this plan right now.', 'subscriptionpro' ) . '</p></div>';
        }

        $title            = '' !== trim( (string) ( $atts['title'] ?? '' ) ) ? (string) $atts['title'] : sprintf( __( 'Choose how you want to subscribe to %s', 'subscriptionpro' ), (string) ( $plan['name'] ?? __( 'this plan', 'subscriptionpro' ) ) );
        $show_description = 'no' !== strtolower( (string) ( $atts['show_description'] ?? 'yes' ) );

        ob_start();
        ?>
        <div class="subscriptionpro-checkout-launcher">
            <div class="subscriptionpro-checkout-launcher__header">
                <h3><?php echo esc_html( $title ); ?></h3>
                <?php if ( $show_description ) : ?>
                    <p><?php echo esc_html( sprintf( __( '%1$s billed every %2$s.', 'subscriptionpro' ), $this->format_price( (float) ( $plan['price'] ?? 0 ), (string) ( $plan['currency'] ?? 'USD' ) ), $this->format_interval( $plan ) ) ); ?></p>
                <?php endif; ?>
            </div>
            <div class="subscriptionpro-checkout-launcher__options">
                <?php foreach ( $available_gateways as $gateway_config ) : ?>
                    <div class="subscriptionpro-checkout-launcher__option">
                        <div class="subscriptionpro-checkout-launcher__option-head">
                            <strong><?php echo esc_html( $gateway_config['label'] ); ?></strong>
                            <span><?php echo esc_html( $gateway_config['description'] ); ?></span>
                        </div>
                        <div class="subscriptionpro-checkout-launcher__option-body">
                            <?php echo do_shortcode( $gateway_config['shortcode'] ); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private function get_available_gateway_shortcodes( string $plan_slug, string $requested_gateway ): array {
        $gateways = [
            'stripe' => [
                'enabled'     => (bool) $this->plugin->settings->get_option( 'billing_gateway_stripe_enabled', false ),
                'label'       => __( 'Stripe Checkout', 'subscriptionpro' ),
                'description' => __( 'Cards and wallets through Stripe.', 'subscriptionpro' ),
                'shortcode'   => sprintf( '[subscriptionpro_checkout plan="%s"]', esc_attr( $plan_slug ) ),
            ],
            'paypal' => [
                'enabled'     => (bool) $this->plugin->settings->get_option( 'billing_gateway_paypal_enabled', false ),
                'label'       => __( 'PayPal', 'subscriptionpro' ),
                'description' => __( 'Subscribe using PayPal billing agreements.', 'subscriptionpro' ),
                'shortcode'   => sprintf( '[subscriptionpro_paypal_button plan="%s"]', esc_attr( $plan_slug ) ),
            ],
            'paddle' => [
                'enabled'     => (bool) $this->plugin->settings->get_option( 'billing_gateway_paddle_enabled', false ),
                'label'       => __( 'Paddle', 'subscriptionpro' ),
                'description' => __( 'Open the hosted Paddle checkout overlay.', 'subscriptionpro' ),
                'shortcode'   => sprintf( '[subscriptionpro_paddle_checkout plan="%s"]', esc_attr( $plan_slug ) ),
            ],
            'razorpay' => [
                'enabled'     => (bool) $this->plugin->settings->get_option( 'billing_gateway_razorpay_enabled', false ),
                'label'       => __( 'Razorpay', 'subscriptionpro' ),
                'description' => __( 'Use Razorpay subscriptions and cards.', 'subscriptionpro' ),
                'shortcode'   => sprintf( '[subscriptionpro_razorpay_checkout plan="%s"]', esc_attr( $plan_slug ) ),
            ],
        ];

        if ( 'all' !== $requested_gateway ) {
            return ! empty( $gateways[ $requested_gateway ] ) && ! empty( $gateways[ $requested_gateway ]['enabled'] )
                ? [ $gateways[ $requested_gateway ] ]
                : [];
        }

        return array_values(
            array_filter(
                $gateways,
                static fn( array $config ): bool => ! empty( $config['enabled'] )
            )
        );
    }

    private function find_plan_by_slug( string $slug ): ?array {
        if ( '' === $slug ) {
            return null;
        }

        $rows = $this->plans->find_where( [ 'slug' => $slug ], 1, 0 );

        return $rows[0] ?? null;
    }

    private function format_price( float $amount, string $currency ): string {
        $symbol = match ( strtoupper( $currency ) ) {
            'EUR' => 'EUR ',
            'GBP' => 'GBP ',
            'INR' => 'INR ',
            default => strtoupper( $currency ) . ' ',
        };

        return $symbol . number_format_i18n( $amount, 2 );
    }

    private function format_interval( array $plan ): string {
        $interval = (string) ( $plan['billing_interval'] ?? 'month' );
        $count    = max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) );

        return 1 === $count ? $interval : $count . ' ' . $interval;
    }
}
