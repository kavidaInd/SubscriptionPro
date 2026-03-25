<?php
/**
 * Alipay checkout shortcode.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_alipay;

use SubscriptionPro\modules\billing_core\db\PlansTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AlipayCheckoutShortcode {

    private \SubscriptionPro\Plugin $plugin;

    public function __construct( \SubscriptionPro\Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function render( array $atts ): string {
        $atts = shortcode_atts(
            [
                'plan' => '',
            ],
            $atts,
            'subscriptionpro_alipay_checkout'
        );

        $plan_slug = sanitize_title( (string) $atts['plan'] );
        $plan      = '' !== $plan_slug ? ( new PlansTable() )->find_by_slug( $plan_slug ) : null;

        if ( ! $plan || empty( $plan['is_active'] ) ) {
            return '<div class="subscriptionpro-hosted-gateway-checkout subscriptionpro-hosted-gateway-checkout--error">' . esc_html__( 'The selected plan is not available.', 'subscriptionpro' ) . '</div>';
        }

        if ( ! $this->plugin->settings->get_option( 'billing_gateway_alipay_enabled', false ) ) {
            return '<div class="subscriptionpro-hosted-gateway-checkout subscriptionpro-hosted-gateway-checkout--error">' . esc_html__( 'Alipay checkout is currently disabled.', 'subscriptionpro' ) . '</div>';
        }

        $this->enqueue_assets();

        $current_user = wp_get_current_user();
        $name         = $current_user instanceof \WP_User && $current_user->exists() ? (string) $current_user->display_name : '';
        $email        = $current_user instanceof \WP_User && $current_user->exists() ? (string) $current_user->user_email : '';

        ob_start();
        ?>
        <div class="subscriptionpro-hosted-gateway-checkout subscriptionpro-hosted-gateway-checkout--alipay"
            data-action="subscriptionpro_alipay_create_checkout"
            data-nonce="<?php echo esc_attr( wp_create_nonce( 'subscriptionpro_alipay_checkout' ) ); ?>"
            data-plan-id="<?php echo esc_attr( (string) ( $plan['id'] ?? 0 ) ); ?>"
            data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
            <div class="subscriptionpro-hosted-gateway-checkout__summary">
                <strong><?php esc_html_e( 'Pay with Alipay', 'subscriptionpro' ); ?></strong>
                <span><?php echo esc_html( strtoupper( (string) ( $plan['currency'] ?? 'USD' ) ) . ' ' . number_format_i18n( (float) ( $plan['price'] ?? 0 ), 2 ) ); ?></span>
            </div>
            <?php if ( ! is_user_logged_in() ) : ?>
                <label>
                    <span><?php esc_html_e( 'Full Name', 'subscriptionpro' ); ?></span>
                    <input type="text" data-gateway-field="name" value="<?php echo esc_attr( $name ); ?>" />
                </label>
                <label>
                    <span><?php esc_html_e( 'Email Address', 'subscriptionpro' ); ?></span>
                    <input type="email" data-gateway-field="email" value="<?php echo esc_attr( $email ); ?>" />
                </label>
            <?php endif; ?>
            <button type="button" data-gateway-submit data-busy-text="<?php echo esc_attr__( 'Opening Alipay...', 'subscriptionpro' ); ?>">
                <?php esc_html_e( 'Continue to Alipay', 'subscriptionpro' ); ?>
            </button>
            <div data-gateway-notice aria-live="polite"></div>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private function enqueue_assets(): void {
        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_script(
            'subscriptionpro-hosted-payment-launcher',
            SUBSCRIPTIONPRO_URL . 'includes/modules/payment_gateways/assets/js/hosted-payment-launcher.js',
            [],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_enqueue_script(
            'subscriptionpro-alipay-checkout',
            $module_url . 'assets/js/alipay-checkout.js',
            [ 'subscriptionpro-hosted-payment-launcher' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
    }
}
