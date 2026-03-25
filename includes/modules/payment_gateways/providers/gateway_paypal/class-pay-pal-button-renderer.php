<?php
/**
 * PayPal Smart Button renderer.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paypal;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PayPalButtonRenderer {

    private Plugin $plugin;

    private PayPalGatewayClient $client;

    public function __construct( Plugin $plugin, PayPalGatewayClient $client ) {
        $this->plugin = $plugin;
        $this->client = $client;
    }

    public function render( array $atts ): string {
        $atts = shortcode_atts(
            [
                'plan' => '',
            ],
            $atts,
            'subscriptionpro_paypal_button'
        );

        $plan_slug = sanitize_title( (string) $atts['plan'] );

        if ( '' === $plan_slug ) {
            return '<div class="subscriptionpro-paypal-checkout subscriptionpro-paypal-checkout--error">' . esc_html__( 'A plan slug is required for the PayPal button shortcode.', 'subscriptionpro' ) . '</div>';
        }

        $plan = ( new PlansTable() )->find_by_slug( $plan_slug );

        if ( ! $plan || empty( $plan['is_active'] ) ) {
            return '<div class="subscriptionpro-paypal-checkout subscriptionpro-paypal-checkout--error">' . esc_html__( 'The selected plan could not be found or is inactive.', 'subscriptionpro' ) . '</div>';
        }

        if ( ! $this->plugin->settings->get_option( 'billing_gateway_paypal_enabled', false ) ) {
            return '<div class="subscriptionpro-paypal-checkout subscriptionpro-paypal-checkout--error">' . esc_html__( 'PayPal checkout is currently disabled.', 'subscriptionpro' ) . '</div>';
        }

        if ( ! $this->plugin->settings->get_option( 'paypal_smart_buttons_enabled', true ) ) {
            return '<div class="subscriptionpro-paypal-checkout subscriptionpro-paypal-checkout--error">' . esc_html__( 'PayPal Smart Buttons are currently disabled.', 'subscriptionpro' ) . '</div>';
        }

        $current_user = wp_get_current_user();
        $checkout_id  = 'subscriptionpro-paypal-button-' . wp_generate_uuid4();
        $price        = (float) ( $plan['price'] ?? 0 );
        $currency     = strtoupper( (string) ( $plan['currency'] ?? 'USD' ) );
        $interval     = (string) ( $plan['billing_interval'] ?? 'month' );

        ob_start();
        ?>
        <div class="subscriptionpro-paypal-checkout"
            data-paypal-plan-id="<?php echo esc_attr( (string) $plan['id'] ); ?>"
            data-paypal-plan-slug="<?php echo esc_attr( (string) $plan['slug'] ); ?>"
            data-paypal-email="<?php echo esc_attr( $current_user instanceof \WP_User ? (string) $current_user->user_email : '' ); ?>"
            data-paypal-name="<?php echo esc_attr( $current_user instanceof \WP_User ? (string) $current_user->display_name : '' ); ?>">
            <div class="subscriptionpro-paypal-checkout__summary">
                <div class="subscriptionpro-paypal-checkout__eyebrow"><?php esc_html_e( 'Pay with PayPal', 'subscriptionpro' ); ?></div>
                <h3 class="subscriptionpro-paypal-checkout__title"><?php echo esc_html( (string) ( $plan['name'] ?? __( 'Subscription Plan', 'subscriptionpro' ) ) ); ?></h3>
                <p class="subscriptionpro-paypal-checkout__price">
                    <?php echo esc_html( $currency . ' ' . number_format_i18n( $price, 2 ) ); ?>
                    <span><?php echo esc_html( sprintf( _x( 'per %s', 'billing interval label', 'subscriptionpro' ), $interval ) ); ?></span>
                </p>
                <?php if ( ! empty( $plan['description'] ) ) : ?>
                    <div class="subscriptionpro-paypal-checkout__description"><?php echo wp_kses_post( wpautop( (string) $plan['description'] ) ); ?></div>
                <?php endif; ?>
            </div>
            <?php if ( ! is_user_logged_in() ) : ?>
                <div class="subscriptionpro-paypal-checkout__guest-fields">
                    <label>
                        <span><?php esc_html_e( 'Full Name', 'subscriptionpro' ); ?></span>
                        <input type="text" class="subscriptionpro-paypal-input" data-paypal-input="name" placeholder="<?php esc_attr_e( 'Your name', 'subscriptionpro' ); ?>">
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Email Address', 'subscriptionpro' ); ?></span>
                        <input type="email" class="subscriptionpro-paypal-input" data-paypal-input="email" placeholder="<?php esc_attr_e( 'you@example.com', 'subscriptionpro' ); ?>">
                    </label>
                </div>
            <?php endif; ?>
            <div id="<?php echo esc_attr( $checkout_id ); ?>" class="subscriptionpro-paypal-button-host"></div>
            <div class="subscriptionpro-paypal-checkout__status" data-paypal-status aria-live="polite"></div>
        </div>
        <script type="application/json" class="subscriptionpro-paypal-button-config">
            <?php
            echo wp_json_encode(
                [
                    'containerId' => $checkout_id,
                    'planId'      => (int) $plan['id'],
                    'planSlug'    => (string) $plan['slug'],
                    'currency'    => $currency,
                    'interval'    => $interval,
                    'sdkUrl'      => $this->client->get_js_sdk_url(),
                ]
            );
            ?>
        </script>
        <?php

        return (string) ob_get_clean();
    }
}
