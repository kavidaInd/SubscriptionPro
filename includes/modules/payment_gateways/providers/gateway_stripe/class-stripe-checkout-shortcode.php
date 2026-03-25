<?php
/**
 * Stripe checkout shortcode renderer.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_stripe;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StripeCheckoutShortcode {

    private Plugin $plugin;

    private StripeGatewayClient $client;

    private PlansTable $plans;

    public function __construct( Plugin $plugin, StripeGatewayClient $client ) {
        $this->plugin = $plugin;
        $this->client = $client;
        $this->plans  = new PlansTable();
    }

    public function render( array $atts ): string {
        $atts = shortcode_atts(
            [
                'plan' => '',
            ],
            $atts,
            'subscriptionpro_checkout'
        );

        $plan_slug = sanitize_title( (string) $atts['plan'] );
        $plan      = '' !== $plan_slug ? $this->plans->find_by_slug( $plan_slug ) : null;

        if ( ! $plan || empty( $plan['is_active'] ) ) {
            return '<div class="subscriptionpro-stripe-checkout subscriptionpro-stripe-checkout--error">' .
                esc_html__( 'The requested subscription plan is not available.', 'subscriptionpro' ) .
            '</div>';
        }

        $current_user = wp_get_current_user();
        $display_name = $current_user && $current_user->exists() ? (string) $current_user->display_name : '';
        $email        = $current_user && $current_user->exists() ? (string) $current_user->user_email : '';
        $price_label  = sprintf(
            '%s %s / %s',
            esc_html( strtoupper( (string) ( $plan['currency'] ?? 'USD' ) ) ),
            esc_html( number_format_i18n( (float) ( $plan['price'] ?? 0 ), 2 ) ),
            esc_html( $this->interval_label( $plan ) )
        );
        $features     = is_array( $plan['metadata']['features'] ?? null ) ? $plan['metadata']['features'] : [];
        $checkout_id  = 'subscriptionpro-stripe-checkout-' . wp_rand( 1000, 99999 );

        ob_start();
        ?>
        <div
            id="<?php echo esc_attr( $checkout_id ); ?>"
            class="subscriptionpro-stripe-checkout"
            data-plan-id="<?php echo esc_attr( (string) $plan['id'] ); ?>"
            data-plan-slug="<?php echo esc_attr( (string) $plan['slug'] ); ?>"
            data-action="subscriptionpro_stripe_create_session"
        >
            <div class="subscriptionpro-stripe-checkout__card">
                <div class="subscriptionpro-stripe-checkout__header">
                    <span class="subscriptionpro-stripe-checkout__eyebrow"><?php esc_html_e( 'Stripe Checkout', 'subscriptionpro' ); ?></span>
                    <h3 class="subscriptionpro-stripe-checkout__title"><?php echo esc_html( (string) $plan['name'] ); ?></h3>
                    <?php if ( ! empty( $plan['description'] ) ) : ?>
                        <p class="subscriptionpro-stripe-checkout__description"><?php echo esc_html( wp_strip_all_tags( (string) $plan['description'] ) ); ?></p>
                    <?php endif; ?>
                </div>

                <div class="subscriptionpro-stripe-checkout__price"><?php echo esc_html( $price_label ); ?></div>

                <?php if ( ! empty( $features ) ) : ?>
                    <ul class="subscriptionpro-stripe-checkout__features">
                        <?php foreach ( $features as $feature ) : ?>
                            <li><?php echo esc_html( (string) $feature ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if ( $this->plugin->settings->get_option( 'stripe_express_checkout_enabled', true ) ) : ?>
                    <div class="subscriptionpro-stripe-checkout__wallet-note">
                        <?php esc_html_e( 'Apple Pay, Google Pay, and Link are offered automatically on supported browsers and devices.', 'subscriptionpro' ); ?>
                    </div>
                <?php endif; ?>

                <div class="subscriptionpro-stripe-checkout__fields">
                    <label class="subscriptionpro-stripe-checkout__field">
                        <span><?php esc_html_e( 'Full Name', 'subscriptionpro' ); ?></span>
                        <input
                            type="text"
                            name="subscriptionpro_checkout_name"
                            value="<?php echo esc_attr( $display_name ); ?>"
                            <?php disabled( $current_user && $current_user->exists() ); ?>
                        />
                    </label>

                    <label class="subscriptionpro-stripe-checkout__field">
                        <span><?php esc_html_e( 'Email Address', 'subscriptionpro' ); ?></span>
                        <input
                            type="email"
                            name="subscriptionpro_checkout_email"
                            value="<?php echo esc_attr( $email ); ?>"
                            <?php disabled( $current_user && $current_user->exists() ); ?>
                        />
                    </label>
                </div>

                <button type="button" class="subscriptionpro-stripe-checkout__button">
                    <?php esc_html_e( 'Continue to Stripe', 'subscriptionpro' ); ?>
                </button>
                <div class="subscriptionpro-stripe-checkout__notice" aria-live="polite"></div>
            </div>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private function interval_label( array $plan ): string {
        $interval = (string) ( $plan['billing_interval'] ?? 'month' );
        $count    = max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) );

        if ( 1 === $count ) {
            switch ( $interval ) {
                case 'day':
                case 'daily':
                    return __( 'day', 'subscriptionpro' );

                case 'week':
                case 'weekly':
                    return __( 'week', 'subscriptionpro' );

                case 'year':
                case 'annual':
                case 'yearly':
                    return __( 'year', 'subscriptionpro' );

                default:
                    return __( 'month', 'subscriptionpro' );
            }
        }

        switch ( $interval ) {
            case 'day':
            case 'daily':
                $plural = __( 'days', 'subscriptionpro' );
                break;

            case 'week':
            case 'weekly':
                $plural = __( 'weeks', 'subscriptionpro' );
                break;

            case 'year':
            case 'annual':
            case 'yearly':
                $plural = __( 'years', 'subscriptionpro' );
                break;

            default:
                $plural = __( 'months', 'subscriptionpro' );
                break;
        }

        return sprintf(
            /* translators: 1: interval count, 2: interval label */
            __( '%1$d %2$s', 'subscriptionpro' ),
            $count,
            $plural
        );
    }
}
