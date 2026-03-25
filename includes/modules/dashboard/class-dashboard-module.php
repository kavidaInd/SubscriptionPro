<?php
/**
 * Generic framework dashboard module.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\dashboard;

use SubscriptionPro\modules\dashboard\ajax\ModuleManagerAjax;
use SubscriptionPro\modules\core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class DashboardModule extends AbstractModule {

    public function get_id(): string {
        return 'dashboard';
    }

    public function requires_pro(): bool {
        return false;
    }

    public function is_enabled(): bool {
        return true;
    }

    public function boot(): void {
        DashboardRegistry::get_instance()->init_hooks();
        ( new DashboardContributor( $this->plugin ) )->register();
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_pages' ], 10, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        ( new ModuleManagerAjax( $this->plugin ) )->register();
        do_action( 'subscriptionpro/dashboard/booted', $this );
    }

    public function register_pages( $admin ): void {
        $admin->register_page(
            [
                'id'              => 'dashboard',
                'page_title'      => __( 'Framework Dashboard', 'subscriptionpro' ),
                'menu_title'      => __( 'SubscriptionPro', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ new pages\DashboardPage( $this->plugin ), 'get_scheme' ],
                'is_parent'       => true,
                'priority'        => 1,
                'group'           => 'General',
                'icon'            => 'dashicons-admin-generic',
            ]
        );

        $admin->register_page(
            [
                'id'              => 'modules-manager',
                'page_title'      => __( 'Module Manager', 'subscriptionpro' ),
                'menu_title'      => __( 'Modules', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ new pages\ModulesManagerPage( $this->plugin ), 'get_scheme' ],
                'parent_id'       => 'dashboard',
                'priority'        => 2,
                'group'           => 'General',
                'icon'            => 'dashicons-plugins-checked',
            ]
        );
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || 'dashboard' !== $ug ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-dashboard-page',
            $module_url . 'assets/css/dashboard-page.css',
            [ 'admin-base', 'admin-components', 'admin-utilities' ],
            SUBSCRIPTIONPRO_VERSION
        );
    }
}
