<?php
/**
 * Dashboard contributor bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\dashboard;

use SubscriptionPro\core\Admin;
use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class DashboardContributor {

    private Plugin $plugin;

    private DashboardRegistry $registry;

    public function __construct( Plugin $plugin ) {
        $this->plugin   = $plugin;
        $this->registry = DashboardRegistry::get_instance();
    }

    public function register(): void {
        add_action( 'admin_init', [ $this, 'contribute' ], 20 );
    }

    public function contribute(): void {
        if ( ! Admin::is_subscriptionpro_dashboard() ) {
            return;
        }

        $this->registry->flush();

        $module_manager = $this->plugin->modules->get_module_manager();
        $modules        = $module_manager ? $module_manager->get_all_modules() : [];
        $pages          = Admin::get_instance( $this->plugin )->get_pages();

        $total_modules        = count( $modules );
        $active_modules       = count( array_filter( $modules, static fn( array $module ): bool => ! empty( $module['is_active'] ) ) );
        $core_modules         = count( array_filter( $modules, static fn( array $module ): bool => ( $module['type'] ?? '' ) === 'core' ) );
        $custom_modules       = count( array_filter( $modules, static fn( array $module ): bool => empty( $module['is_builtin'] ) ) );
        $gateway_metrics      = $this->get_gateway_metrics();
        $enabled_gateway_count = $gateway_metrics['enabled'];
        $available_gateway_count = $gateway_metrics['available'];

        do_action(
            'subscriptionpro_dashboard_register_stat',
            [
                'id'       => 'stat-total-modules',
                'title'    => __( 'Total Modules', 'subscriptionpro' ),
                'value'    => $total_modules,
                'format'   => 'number',
                'icon'     => 'fa-solid fa-cubes',
                'class'    => 'info',
                'priority' => 1,
                'span'     => 3,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_stat',
            [
                'id'       => 'stat-active-modules',
                'title'    => __( 'Active Modules', 'subscriptionpro' ),
                'value'    => $active_modules,
                'format'   => 'number',
                'icon'     => 'fa-solid fa-bolt',
                'class'    => $active_modules > 0 ? 'success' : 'warning',
                'priority' => 2,
                'span'     => 3,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_stat',
            [
                'id'       => 'stat-core-modules',
                'title'    => __( 'Core Modules', 'subscriptionpro' ),
                'value'    => $core_modules,
                'format'   => 'number',
                'icon'     => 'fa-solid fa-screwdriver-wrench',
                'class'    => 'info',
                'priority' => 3,
                'span'     => 3,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_stat',
            [
                'id'       => 'stat-active-gateways',
                'title'    => __( 'Active Gateways', 'subscriptionpro' ),
                'value'    => $enabled_gateway_count,
                'format'   => 'number',
                'icon'     => 'fa-solid fa-credit-card',
                'class'    => $enabled_gateway_count > 0 ? 'success' : 'warning',
                'priority' => 4,
                'span'     => 3,
            ]
        );

      
        foreach ( $this->build_status_items( $modules ) as $status_item ) {
            do_action( 'subscriptionpro_dashboard_register_status', $status_item );
        }

        foreach ( $this->build_quick_tiles( $pages ) as $tile ) {
            do_action( 'subscriptionpro_dashboard_register_tile', $tile );
        }

        foreach ( $this->build_recommendations( $modules, $enabled_gateway_count ) as $recommendation ) {
            do_action( 'subscriptionpro_dashboard_register_recommendation', $recommendation );
        }

        foreach ( $modules as $module ) {
            $module_id = sanitize_key( (string) ( $module['id'] ?? '' ) );

            if ( '' === $module_id ) {
                continue;
            }

            do_action( 'subscriptionpro_dashboard_module_contribute_' . $module_id, $module, $this->registry, $this->plugin );
        }

        /**
         * Let modules and extensions push their own cards, stats, status items,
         * coverage bars, and recommendations after the base dashboard payload
         * has been registered.
         */
        do_action( 'subscriptionpro_dashboard_collect_contributions', $this->registry, $modules, $pages, $this->plugin );
    }

    private function build_status_items( array $modules ): array {
        $items = [];

        foreach ( $modules as $module ) {
            $is_active = ! empty( $module['is_active'] );
            $items[]   = [
                'id'       => 'module-status-' . sanitize_key( (string) ( $module['id'] ?? 'module' ) ),
                'text'     => (string) ( $module['name'] ?? $module['id'] ?? __( 'Module', 'subscriptionpro' ) ),
                'detail'   => $is_active ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ),
                'icon'     => ! empty( $module['icon'] ) ? (string) $module['icon'] : 'fa-solid fa-puzzle-piece',
                'badge'    => [
                    'text'       => $is_active ? __( 'Live', 'subscriptionpro' ) : __( 'Off', 'subscriptionpro' ),
                    'badge_type' => $is_active ? 'success' : 'secondary',
                ],
                'priority' => $is_active ? 10 : 20,
            ];
        }

        return $items;
    }

    private function build_quick_tiles( array $pages ): array {
        $tiles = [];

        foreach ( $pages as $page_id => $page ) {
            if ( in_array( $page_id, [ 'dashboard', 'modules-manager' ], true ) ) {
                continue;
            }

            if ( ! empty( $page['parent_id'] ) ) {
                continue;
            }

            $tiles[] = [
                'title'    => (string) ( $page['menu_title'] ?? $page['page_title'] ?? $page_id ),
                'icon'     => (string) ( $page['icon'] ?? 'fa-solid fa-arrow-up-right-from-square' ),
                'content'  => (string) ( $page['page_title'] ?? '' ),
                'footer'   => [
                    'label' => __( 'Open', 'subscriptionpro' ),
                    'url'   => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=' . $page_id ),
                ],
                'priority' => (int) ( $page['priority'] ?? 50 ),
            ];
        }

        return $tiles;
    }

    private function build_recommendations( array $modules, int $gateway_count ): array {
        $recommendations = [];
        $active_ids      = array_values(
            array_map(
                static fn( array $module ): string => (string) ( $module['id'] ?? '' ),
                array_filter( $modules, static fn( array $module ): bool => ! empty( $module['is_active'] ) )
            )
        );

        if ( ! in_array( 'billing_core', $active_ids, true ) ) {
            $recommendations[] = [
                'title'        => __( 'Activate Billing Core', 'subscriptionpro' ),
                'description'  => __( 'Billing Core is the platform dependency for plans, subscriptions, invoices, and most commercial modules.', 'subscriptionpro' ),
                'priority'     => 'critical',
                'action'       => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=modules-manager' ),
                'action_label' => __( 'Open Module Manager', 'subscriptionpro' ),
            ];
        }

        if ( 0 === $gateway_count ) {
            $recommendations[] = [
                'title'        => __( 'Enable a Payment Gateway', 'subscriptionpro' ),
                'description'  => __( 'Customers cannot complete checkout until at least one billing gateway module is active and configured.', 'subscriptionpro' ),
                'priority'     => 'high',
                'action'       => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=billing-settings' ),
                'action_label' => __( 'Configure Billing', 'subscriptionpro' ),
            ];
        }

        if ( ! in_array( 'subscriber_dashboard', $active_ids, true ) ) {
            $recommendations[] = [
                'title'        => __( 'Enable the Subscriber Portal', 'subscriptionpro' ),
                'description'  => __( 'The account dashboard gives customers self-service access to subscriptions, invoices, licenses, and support flows.', 'subscriptionpro' ),
                'priority'     => 'medium',
                'action'       => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=modules-manager' ),
                'action_label' => __( 'Review Modules', 'subscriptionpro' ),
            ];
        }

        if ( empty( $recommendations ) ) {
            $recommendations[] = [
                'title'        => __( 'Platform Looks Healthy', 'subscriptionpro' ),
                'description'  => __( 'Your core billing setup checks are passing. Use this space to periodically review modules, payment gateways, and the subscriber portal as your catalog grows.', 'subscriptionpro' ),
                'priority'     => 'low',
                'action'       => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=modules-manager' ),
                'action_label' => __( 'Review Modules', 'subscriptionpro' ),
            ];
        }

        return $recommendations;
    }

    private function get_gateway_metrics(): array {
        $module = $this->plugin->modules->get( 'payment_gateways' );

        if ( ! $module || ! method_exists( $module, 'get_provider_definitions' ) || ! method_exists( $module, 'is_provider_allowed' ) ) {
            return [
                'enabled'   => 0,
                'available' => 0,
            ];
        }

        $billing     = $this->plugin->settings->get_module_settings( 'billing' );
        $definitions = (array) $module->get_provider_definitions();
        $enabled     = 0;
        $available   = 0;

        foreach ( $definitions as $provider_id => $definition ) {
            if ( ! is_array( $definition ) ) {
                continue;
            }

            if ( ! $module->is_provider_allowed( (string) $provider_id ) ) {
                continue;
            }

            ++$available;

            $toggle_key = (string) ( $definition['toggle_key'] ?? '' );

            if ( '' !== $toggle_key && ! empty( $billing[ $toggle_key ] ) ) {
                ++$enabled;
            }
        }

        return [
            'enabled'   => $enabled,
            'available' => $available,
        ];
    }
}
