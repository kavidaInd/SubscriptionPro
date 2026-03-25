<?php
/**
 * Affiliate portal shortcode.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliatePortalShortcode {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function render( array $atts ): string {
        unset( $atts );

        if ( ! is_user_logged_in() ) {
            return '<div class="subscriptionpro-affiliate-portal subscriptionpro-affiliate-portal--logged-out"><div class="subscriptionpro-affiliate-portal__empty"><h3>' . esc_html__( 'Log in to access your affiliate portal', 'subscriptionpro' ) . '</h3><p>' . esc_html__( 'Your referral stats, payout history, and partner resources are available after you sign in.', 'subscriptionpro' ) . '</p><a class="subscriptionpro-affiliate-portal__button" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Go to Login', 'subscriptionpro' ) . '</a></div></div>';
        }

        $user = wp_get_current_user();

        ob_start();
        ?>
        <div class="subscriptionpro-affiliate-portal" data-affiliate-portal>
            <header class="subscriptionpro-affiliate-portal__hero">
                <div>
                    <span class="subscriptionpro-affiliate-portal__eyebrow"><?php esc_html_e( 'Affiliate Center', 'subscriptionpro' ); ?></span>
                    <h2><?php echo esc_html( sprintf( __( 'Welcome, %s', 'subscriptionpro' ), $user->display_name ) ); ?></h2>
                    <p><?php esc_html_e( 'Monitor referral performance, copy your partner link, review payout history, and manage your promotional resources from one place.', 'subscriptionpro' ); ?></p>
                </div>
            </header>

            <nav class="subscriptionpro-affiliate-portal__tabs" aria-label="<?php esc_attr_e( 'Affiliate portal sections', 'subscriptionpro' ); ?>">
                <button type="button" class="is-active" data-portal-tab="stats" data-ajax-action="subscriptionpro_affiliate_get_stats"><i class="fa-solid fa-chart-line" aria-hidden="true"></i><span><?php esc_html_e( 'Stats', 'subscriptionpro' ); ?></span></button>
                <button type="button" data-portal-tab="link" data-ajax-action="subscriptionpro_affiliate_get_referral_link"><i class="fa-solid fa-link" aria-hidden="true"></i><span><?php esc_html_e( 'Referral Link', 'subscriptionpro' ); ?></span></button>
                <button type="button" data-portal-tab="payouts" data-ajax-action="subscriptionpro_affiliate_get_payouts"><i class="fa-solid fa-wallet" aria-hidden="true"></i><span><?php esc_html_e( 'Payouts', 'subscriptionpro' ); ?></span></button>
                <button type="button" data-portal-tab="materials" data-ajax-action="subscriptionpro_affiliate_get_marketing_materials"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i><span><?php esc_html_e( 'Marketing Materials', 'subscriptionpro' ); ?></span></button>
            </nav>

            <section class="subscriptionpro-affiliate-portal__content">
                <div class="subscriptionpro-affiliate-portal__panel is-active" data-portal-panel="stats" data-portal-body="stats"></div>
                <div class="subscriptionpro-affiliate-portal__panel" data-portal-panel="link" data-portal-body="link" hidden></div>
                <div class="subscriptionpro-affiliate-portal__panel" data-portal-panel="payouts" data-portal-body="payouts" hidden></div>
                <div class="subscriptionpro-affiliate-portal__panel" data-portal-panel="materials" data-portal-body="materials" hidden></div>
            </section>

            <div class="subscriptionpro-affiliate-portal__toast-stack" data-affiliate-toast-stack aria-live="polite"></div>
        </div>
        <?php

        return (string) ob_get_clean();
    }
}
