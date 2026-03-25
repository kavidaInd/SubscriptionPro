<?php
/**
 * Subscriber dashboard shortcode renderer.
 * Sidebar-navigation layout — tabs become a persistent left sidebar on desktop,
 * a horizontal scrollable nav strip on mobile.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscriber_dashboard;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriberDashboardShortcode {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function render( array $atts ): string {
        if ( ! $this->plugin->settings->get_option( 'subscriber_dashboard_enabled', true ) ) {
            return $this->render_disabled_state();
        }

        $atts = shortcode_atts(
            [
                'default_tab' => 'overview',
                'show_title'  => 'yes',
            ],
            $atts,
            'subscriptionpro_account_dashboard'
        );

        if ( ! is_user_logged_in() ) {
            return $this->render_logged_out_state();
        }

        $user          = wp_get_current_user();
        $tabs          = apply_filters( 'subscriptionpro/subscriber_dashboard/enabled_tabs', [] );
        $default_tab   = sanitize_key( (string) $atts['default_tab'] );
        $default_tab   = isset( $tabs[ $default_tab ] ) ? $default_tab : array_key_first( $tabs ) ?? 'overview';
        $show_title    = 'no' !== strtolower( (string) $atts['show_title'] );
        $wrapper_id    = 'subscriptionpro-subscriber-dashboard-' . wp_generate_password( 6, false );
        $dashboard_url = get_permalink();

        ob_start();
        ?>
        <div
            id="<?php echo esc_attr( $wrapper_id ); ?>"
            class="subscriptionpro-subscriber-dashboard"
            data-default-tab="<?php echo esc_attr( $default_tab ); ?>"
            data-dashboard-url="<?php echo esc_url( (string) $dashboard_url ); ?>"
        >

            <div class="sp-dash">

                <?php if ( $show_title ) : ?>
                <!-- ── Hero bar ───────────────────────────────────────── -->
                <header class="sp-dash__hero">
                    <div class="sp-dash__hero-copy">
                        <span class="sp-dash__eyebrow"><?php esc_html_e( 'Account Center', 'subscriptionpro' ); ?></span>
                        <h2>
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %s: current user's display name */
                                    __( 'Welcome back, %s', 'subscriptionpro' ),
                                    $user->display_name
                                )
                            );
                            ?>
                        </h2>
                        <p class="sp-dash__hero-sub">
                            <?php esc_html_e( 'Manage your subscriptions, invoices, licences, payment methods, and account preferences from a single workspace.', 'subscriptionpro' ); ?>
                        </p>
                    </div>
                    <div class="sp-dash__hero-actions">
                        <button
                            type="button"
                            class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--ghost"
                            data-portal-action="manage_billing"
                        >
                            <i class="fa-solid fa-credit-card" aria-hidden="true"></i>
                            <span><?php esc_html_e( 'Manage Billing', 'subscriptionpro' ); ?></span>
                        </button>
                        <a
                            class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--ghost"
                            href="<?php echo esc_url( wp_logout_url( (string) $dashboard_url ) ); ?>"
                        >
                            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                            <span><?php esc_html_e( 'Sign Out', 'subscriptionpro' ); ?></span>
                        </a>
                    </div>
                </header>
                <?php endif; ?>

                <div class="sp-dash__body">

                    <!-- ── Sidebar nav ───────────────────────────────── -->
                    <nav class="sp-dash__sidebar" aria-label="<?php esc_attr_e( 'Account navigation', 'subscriptionpro' ); ?>">
                        <?php
                        $grouped  = $this->group_tabs( $tabs );
                        $is_first = true;

                        foreach ( $grouped as $group_label => $group_tabs ) :
                            if ( ! $is_first ) : ?>
                                <div class="sp-nav-divider" role="separator"></div>
                            <?php endif;

                            if ( $group_label ) : ?>
                                <span class="sp-dash__nav-group-label"><?php echo esc_html( $group_label ); ?></span>
                            <?php endif;

                            foreach ( $group_tabs as $tab_key => $tab ) : ?>
                                <button
                                    type="button"
                                    class="sp-nav-item<?php echo $tab_key === $default_tab ? ' is-active' : ''; ?>"
                                    data-tab="<?php echo esc_attr( $tab_key ); ?>"
                                    data-ajax-action="<?php echo esc_attr( (string) ( $tab['ajax_action'] ?? '' ) ); ?>"
                                    aria-pressed="<?php echo $tab_key === $default_tab ? 'true' : 'false'; ?>"
                                >
                                    <i class="<?php echo esc_attr( (string) ( $tab['icon'] ?? 'fa-solid fa-circle' ) ); ?>" aria-hidden="true"></i>
                                    <span><?php echo esc_html( (string) ( $tab['title'] ?? ucfirst( $tab_key ) ) ); ?></span>
                                </button>
                            <?php endforeach;

                            $is_first = false;
                        endforeach;
                        ?>
                    </nav>

                    <!-- ── Panel area ────────────────────────────────── -->
                    <main class="sp-dash__main">

                        <?php foreach ( $tabs as $tab_key => $tab ) : ?>
                        <div
                            class="sp-dash__panel<?php echo $tab_key === $default_tab ? ' is-active' : ''; ?>"
                            data-panel="<?php echo esc_attr( $tab_key ); ?>"
                            data-ajax-action="<?php echo esc_attr( (string) ( $tab['ajax_action'] ?? '' ) ); ?>"
                            <?php echo $tab_key === $default_tab ? '' : 'hidden'; ?>
                        >
                            <div class="sp-panel__header">
                                <div class="sp-panel__header-copy">
                                    <h3><?php echo esc_html( (string) ( $tab['title'] ?? ucfirst( $tab_key ) ) ); ?></h3>
                                    <p><?php echo esc_html( (string) ( $tab['description'] ?? $this->get_default_tab_description( $tab_key ) ) ); ?></p>
                                </div>
                                <div class="sp-panel__tools">
                                    <button
                                        type="button"
                                        class="subscriptionpro-dashboard-refresh"
                                        data-refresh-tab="<?php echo esc_attr( $tab_key ); ?>"
                                        title="<?php esc_attr_e( 'Refresh', 'subscriptionpro' ); ?>"
                                    >
                                        <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                                        <span><?php esc_html_e( 'Refresh', 'subscriptionpro' ); ?></span>
                                    </button>
                                </div>
                            </div>

                            <div
                                class="sp-dash__panel-body"
                                data-panel-body="<?php echo esc_attr( $tab_key ); ?>"
                            >
                                <?php echo $this->render_loading_skeleton( $tab_key ); ?>
                            </div>
                        </div>
                        <?php endforeach; ?>

                    </main>

                </div><!-- /.sp-dash__body -->

            </div><!-- /.sp-dash -->

            <div
                class="subscriptionpro-subscriber-dashboard__toast-stack"
                data-toast-stack
                aria-live="polite"
                aria-atomic="true"
            ></div>

        </div><!-- /.subscriptionpro-subscriber-dashboard -->
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Group tabs by their optional 'group' key for sidebar section headings.
     * Tabs without a group go under an empty-string key (no heading).
     *
     * @param  array $tabs
     * @return array<string, array>
     */
    private function group_tabs( array $tabs ): array {
        $groups = [];

        foreach ( $tabs as $tab_key => $tab ) {
            $group = (string) ( $tab['group'] ?? '' );

            if ( ! isset( $groups[ $group ] ) ) {
                $groups[ $group ] = [];
            }

            $groups[ $group ][ $tab_key ] = $tab;
        }

        return $groups;
    }

    private function render_disabled_state(): string {
        if ( current_user_can( 'manage_options' ) ) {
            return '<div class="subscriptionpro-subscriber-dashboard subscriptionpro-subscriber-dashboard--logged-out"><div class="subscriptionpro-subscriber-dashboard__empty-state"><div class="subscriptionpro-subscriber-dashboard__empty-icon"><i class="fa-solid fa-power-off" aria-hidden="true"></i></div><h3>' . esc_html__( 'Subscriber portal is currently disabled', 'subscriptionpro' ) . '</h3><p>' . esc_html__( 'Enable it from SubscriptionPro → Subscriber Portal → Settings.', 'subscriptionpro' ) . '</p></div></div>';
        }

        return '';
    }

    private function render_logged_out_state(): string {
        $redirect_url = is_singular() ? get_permalink() : home_url( '/' );

        ob_start();
        ?>
        <div class="subscriptionpro-subscriber-dashboard subscriptionpro-subscriber-dashboard--logged-out">
            <div class="subscriptionpro-subscriber-dashboard__empty-state">
                <div class="subscriptionpro-subscriber-dashboard__empty-icon">
                    <i class="fa-solid fa-user-lock" aria-hidden="true"></i>
                </div>
                <h3><?php esc_html_e( 'Sign in to access your account dashboard', 'subscriptionpro' ); ?></h3>
                <p><?php esc_html_e( 'You need to be logged in to view subscriptions, invoices, licence keys, and saved billing methods.', 'subscriptionpro' ); ?></p>
                <a
                    class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--primary"
                    href="<?php echo esc_url( wp_login_url( (string) $redirect_url ) ); ?>"
                    style="margin-top:20px;display:inline-flex;"
                >
                    <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                    <span><?php esc_html_e( 'Go to Login', 'subscriptionpro' ); ?></span>
                </a>
            </div>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private function render_loading_skeleton( string $tab_key ): string {
        $count = in_array( $tab_key, [ 'subscriptions', 'invoices', 'license_keys', 'payment_methods' ], true ) ? 4 : 3;
        $items = '';

        for ( $i = 0; $i < $count; $i++ ) {
            $items .= '<div class="subscriptionpro-subscriber-dashboard__skeleton-card">'
                . '<span class="subscriptionpro-subscriber-dashboard__skeleton-line subscriptionpro-subscriber-dashboard__skeleton-line--wide"></span>'
                . '<span class="subscriptionpro-subscriber-dashboard__skeleton-line"></span>'
                . '<span class="subscriptionpro-subscriber-dashboard__skeleton-line subscriptionpro-subscriber-dashboard__skeleton-line--short"></span>'
                . '</div>';
        }

        return '<div class="subscriptionpro-subscriber-dashboard__skeleton-grid" aria-hidden="true">' . $items . '</div>';
    }

    private function get_default_tab_description( string $tab_key ): string {
        $descriptions = [
            'overview'        => __( 'Your subscription health, renewal timing, and account summary at a glance.', 'subscriptionpro' ),
            'subscriptions'   => __( 'Review current and previous subscriptions, including pause and cancellation controls.', 'subscriptionpro' ),
            'invoices'        => __( 'See payment history, invoice totals, and downloadable billing records.', 'subscriptionpro' ),
            'license_keys'    => __( 'Inspect your issued licence keys and revoke activations for retired sites.', 'subscriptionpro' ),
            'payment_methods' => __( 'Manage saved payment methods and choose which one should be charged by default.', 'subscriptionpro' ),
            'billing_portal'  => __( 'Open a hosted billing portal when available, or manage your billing and tax profile inside the dashboard.', 'subscriptionpro' ),
            'profile'         => __( 'Update notification preferences and review your account identity details.', 'subscriptionpro' ),
            'support_tickets' => __( 'Create support requests, follow staff replies, and track open tickets.', 'subscriptionpro' ),
        ];

        return $descriptions[ $tab_key ] ?? __( 'Manage this part of your customer account.', 'subscriptionpro' );
    }
}
