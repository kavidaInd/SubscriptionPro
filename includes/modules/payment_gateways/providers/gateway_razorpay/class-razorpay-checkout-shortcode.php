<?php
/**
 * Razorpay checkout shortcode renderer.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_razorpay;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RazorpayCheckoutShortcode {

    private Plugin $plugin;

    private RazorpayGatewayClient $client;

    public function __construct( Plugin $plugin, RazorpayGatewayClient $client ) {
        $this->plugin = $plugin;
        $this->client = $client;
    }

    public function render( array $atts ): string {
        $atts = shortcode_atts(
            [
                'plan' => '',
            ],
            $atts,
            'subscriptionpro_razorpay_checkout'
        );

        $plan_slug = sanitize_title( (string) $atts['plan'] );

        if ( '' === $plan_slug ) {
            return '<div class="subscriptionpro-razorpay-checkout subscriptionpro-razorpay-checkout--error">' . esc_html__( 'A plan slug is required for the Razorpay checkout shortcode.', 'subscriptionpro' ) . '</div>';
        }

        $plan = ( new PlansTable() )->find_by_slug( $plan_slug );

        if ( ! $plan || empty( $plan['is_active'] ) ) {
            return '<div class="subscriptionpro-razorpay-checkout subscriptionpro-razorpay-checkout--error">' . esc_html__( 'The selected plan could not be found or is inactive.', 'subscriptionpro' ) . '</div>';
        }

        if ( ! $this->plugin->settings->get_option( 'billing_gateway_razorpay_enabled', false ) ) {
            return '<div class="subscriptionpro-razorpay-checkout subscriptionpro-razorpay-checkout--error">' . esc_html__( 'Razorpay checkout is currently disabled.', 'subscriptionpro' ) . '</div>';
        }

        $current_user = wp_get_current_user();
        $button_id    = 'subscriptionpro-razorpay-button-' . wp_generate_uuid4();
        $price        = (float) ( $plan['price'] ?? 0 );
        $currency     = strtoupper( (string) ( $plan['currency'] ?? 'INR' ) );
        $interval     = (string) ( $plan['billing_interval'] ?? 'month' );

        ob_start();
        ?>
        <div class="subscriptionpro-razorpay-checkout"
            data-razorpay-plan-id="<?php echo esc_attr( (string) $plan['id'] ); ?>"
            data-razorpay-plan-slug="<?php echo esc_attr( (string) $plan['slug'] ); ?>"
            data-razorpay-email="<?php echo esc_attr( $current_user instanceof \WP_User ? (string) $current_user->user_email : '' ); ?>"
            data-razorpay-name="<?php echo esc_attr( $current_user instanceof \WP_User ? (string) $current_user->display_name : '' ); ?>">
            <div class="subscriptionpro-razorpay-checkout__summary">
                <div class="subscriptionpro-razorpay-checkout__eyebrow"><?php esc_html_e( 'Pay with Razorpay', 'subscriptionpro' ); ?></div>
                <h3 class="subscriptionpro-razorpay-checkout__title"><?php echo esc_html( (string) ( $plan['name'] ?? __( 'Subscription Plan', 'subscriptionpro' ) ) ); ?></h3>
                <p class="subscriptionpro-razorpay-checkout__price">
                    <?php echo esc_html( $currency . ' ' . number_format_i18n( $price, 2 ) ); ?>
                    <span><?php echo esc_html( sprintf( _x( 'per %s', 'billing interval label', 'subscriptionpro' ), $interval ) ); ?></span>
                </p>
                <?php if ( ! empty( $plan['description'] ) ) : ?>
                    <div class="subscriptionpro-razorpay-checkout__description"><?php echo wp_kses_post( wpautop( (string) $plan['description'] ) ); ?></div>
                <?php endif; ?>
            </div>
            <?php if ( ! is_user_logged_in() ) : ?>
                <div class="subscriptionpro-razorpay-checkout__guest-fields">
                    <label>
                        <span><?php esc_html_e( 'Full Name', 'subscriptionpro' ); ?></span>
                        <input type="text" class="subscriptionpro-razorpay-input" data-razorpay-input="name" placeholder="<?php esc_attr_e( 'Your name', 'subscriptionpro' ); ?>">
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Email Address', 'subscriptionpro' ); ?></span>
                        <input type="email" class="subscriptionpro-razorpay-input" data-razorpay-input="email" placeholder="<?php esc_attr_e( 'you@example.com', 'subscriptionpro' ); ?>">
                    </label>
                </div>
            <?php endif; ?>
            <button type="button" id="<?php echo esc_attr( $button_id ); ?>" class="button button-primary subscriptionpro-razorpay-launch">
                <?php esc_html_e( 'Open Razorpay Checkout', 'subscriptionpro' ); ?>
            </button>
            <div class="subscriptionpro-razorpay-checkout__status" data-razorpay-status aria-live="polite"></div>
        </div>
        <script type="application/json" class="subscriptionpro-razorpay-button-config">
            <?php
            echo wp_json_encode(
                [
                    'buttonId' => $button_id,
                    'planId'   => (int) $plan['id'],
                    'planSlug' => (string) $plan['slug'],
                    'currency' => $currency,
                    'interval' => $interval,
                    'keyId'    => (string) $this->plugin->settings->get_option( 'razorpay_key_id', '' ),
                ]
            );
            ?>
        </script>
        <?php

        return (string) ob_get_clean();
    }
}
