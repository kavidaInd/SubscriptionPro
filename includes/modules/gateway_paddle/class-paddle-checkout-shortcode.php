<?php
/**
 * Paddle checkout shortcode renderer.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paddle;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaddleCheckoutShortcode {

    private Plugin $plugin;

    private PaddleGatewayClient $client;

    public function __construct( Plugin $plugin, PaddleGatewayClient $client ) {
        $this->plugin = $plugin;
        $this->client = $client;
    }

    public function render( array $atts ): string {
        $atts = shortcode_atts(
            [
                'plan' => '',
            ],
            $atts,
            'subscriptionpro_paddle_checkout'
        );

        $plan_slug = sanitize_title( (string) $atts['plan'] );

        if ( '' === $plan_slug ) {
            return '<div class="subscriptionpro-paddle-checkout subscriptionpro-paddle-checkout--error">' . esc_html__( 'A plan slug is required for the Paddle checkout shortcode.', 'subscriptionpro' ) . '</div>';
        }

        $plan = ( new PlansTable() )->find_by_slug( $plan_slug );

        if ( ! $plan || empty( $plan['is_active'] ) ) {
            return '<div class="subscriptionpro-paddle-checkout subscriptionpro-paddle-checkout--error">' . esc_html__( 'The selected plan could not be found or is inactive.', 'subscriptionpro' ) . '</div>';
        }

        if ( ! $this->plugin->settings->get_option( 'billing_gateway_paddle_enabled', false ) ) {
            return '<div class="subscriptionpro-paddle-checkout subscriptionpro-paddle-checkout--error">' . esc_html__( 'Paddle checkout is currently disabled.', 'subscriptionpro' ) . '</div>';
        }

        $current_user = wp_get_current_user();
        $checkout_id  = 'subscriptionpro-paddle-button-' . wp_generate_uuid4();
        $price        = (float) ( $plan['price'] ?? 0 );
        $currency     = strtoupper( (string) ( $plan['currency'] ?? 'USD' ) );
        $interval     = (string) ( $plan['billing_interval'] ?? 'month' );

        ob_start();
        ?>
        <div class="subscriptionpro-paddle-checkout"
            data-paddle-plan-id="<?php echo esc_attr( (string) $plan['id'] ); ?>"
            data-paddle-plan-slug="<?php echo esc_attr( (string) $plan['slug'] ); ?>"
            data-paddle-email="<?php echo esc_attr( $current_user instanceof \WP_User ? (string) $current_user->user_email : '' ); ?>"
            data-paddle-name="<?php echo esc_attr( $current_user instanceof \WP_User ? (string) $current_user->display_name : '' ); ?>">
            <div class="subscriptionpro-paddle-checkout__summary">
                <div class="subscriptionpro-paddle-checkout__eyebrow"><?php esc_html_e( 'Pay with Paddle', 'subscriptionpro' ); ?></div>
                <h3 class="subscriptionpro-paddle-checkout__title"><?php echo esc_html( (string) ( $plan['name'] ?? __( 'Subscription Plan', 'subscriptionpro' ) ) ); ?></h3>
                <p class="subscriptionpro-paddle-checkout__price">
                    <?php echo esc_html( $currency . ' ' . number_format_i18n( $price, 2 ) ); ?>
                    <span><?php echo esc_html( sprintf( _x( 'per %s', 'billing interval label', 'subscriptionpro' ), $interval ) ); ?></span>
                </p>
                <?php if ( ! empty( $plan['description'] ) ) : ?>
                    <div class="subscriptionpro-paddle-checkout__description"><?php echo wp_kses_post( wpautop( (string) $plan['description'] ) ); ?></div>
                <?php endif; ?>
            </div>
            <?php if ( ! is_user_logged_in() ) : ?>
                <div class="subscriptionpro-paddle-checkout__guest-fields">
                    <label>
                        <span><?php esc_html_e( 'Full Name', 'subscriptionpro' ); ?></span>
                        <input type="text" class="subscriptionpro-paddle-input" data-paddle-input="name" placeholder="<?php esc_attr_e( 'Your name', 'subscriptionpro' ); ?>">
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Email Address', 'subscriptionpro' ); ?></span>
                        <input type="email" class="subscriptionpro-paddle-input" data-paddle-input="email" placeholder="<?php esc_attr_e( 'you@example.com', 'subscriptionpro' ); ?>">
                    </label>
                </div>
            <?php endif; ?>
            <button type="button" id="<?php echo esc_attr( $checkout_id ); ?>" class="button button-primary subscriptionpro-paddle-launch">
                <?php esc_html_e( 'Open Paddle Checkout', 'subscriptionpro' ); ?>
            </button>
            <div class="subscriptionpro-paddle-checkout__status" data-paddle-status aria-live="polite"></div>
        </div>
        <script type="application/json" class="subscriptionpro-paddle-button-config">
            <?php
            echo wp_json_encode(
                [
                    'buttonId'   => $checkout_id,
                    'planId'     => (int) $plan['id'],
                    'planSlug'   => (string) $plan['slug'],
                    'currency'   => $currency,
                    'interval'   => $interval,
                    'environment'=> $this->plugin->settings->get_option( 'paddle_sandbox_mode', true ) ? 'sandbox' : 'production',
                ]
            );
            ?>
        </script>
        <?php

        return (string) ob_get_clean();
    }
}
