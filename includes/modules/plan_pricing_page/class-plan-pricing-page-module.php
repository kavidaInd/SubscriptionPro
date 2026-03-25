<?php
/**
 * Plan pricing page module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\plan_pricing_page;

use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\plan_pricing_page\pages\PlanPricingDashboardPage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PlanPricingPageModule extends AbstractModule {

    private ?PricingTableRenderer $renderer = null;

    private ?PlanPricingDashboardPage $dashboard_page = null;

    public function get_id(): string {
        return 'plan_pricing_page';
    }

    public function boot(): void {
        add_shortcode( 'subscriptionpro_pricing_table', [ $this->renderer(), 'render' ] );
        add_action( 'init', [ $this, 'register_pricing_block' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_assets' ] );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 195, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
    }

    public function register_pricing_block(): void {
        $block_path = __DIR__ . '/blocks/pricing-table/block.json';

        if ( file_exists( $block_path ) ) {
            register_block_type(
                $block_path,
                [
                    'render_callback' => [ $this->renderer(), 'render_block' ],
                ]
            );
        }
    }

    public function register_admin_pages( $admin ): void {
        $admin->register_page(
            [
                'id'              => 'pricing-table-dashboard',
                'page_title'      => __( 'Pricing Table', 'subscriptionpro' ),
                'menu_title'      => __( 'Pricing Table', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->dashboard_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 35,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-table-cells-large',
            ]
        );
    }

    public function enqueue_frontend_assets(): void {
        if ( is_admin() || ! is_singular() ) {
            return;
        }

        $post = get_post();

        if ( ! $post || ! has_shortcode( (string) $post->post_content, 'subscriptionpro_pricing_table' ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-pricing-table',
            $module_url . 'assets/pricing-table.css',
            [],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-pricing-table',
            $module_url . 'assets/pricing-table.js',
            [],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-pricing-table',
            'subscriptionproPricingTable',
            [
                'currency' => (string) $this->plugin->settings->get_option( 'billing_currency', 'USD' ),
                'strings'  => [
                    'per' => __( 'per', 'subscriptionpro' ),
                ],
            ]
        );
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || 'pricing-table-dashboard' !== $ug ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-pricing-table-admin-preview',
            $module_url . 'assets/pricing-table.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-pricing-table-admin-preview',
            $module_url . 'assets/pricing-table.js',
            [],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
    }

    public function renderer(): PricingTableRenderer {
        if ( null === $this->renderer ) {
            $this->renderer = new PricingTableRenderer( $this->plugin );
        }

        return $this->renderer;
    }

    private function dashboard_page(): PlanPricingDashboardPage {
        if ( null === $this->dashboard_page ) {
            $this->dashboard_page = new PlanPricingDashboardPage( $this->plugin, $this->renderer() );
        }

        return $this->dashboard_page;
    }
}
