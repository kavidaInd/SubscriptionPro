<?php
/**
 * License manager module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager;

use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\dashboard\DashboardRegistry;
use SubscriptionPro\modules\license_manager\ajax\LicenseManagerAjax;
use SubscriptionPro\modules\license_manager\db\LicenseActivationsTable;
use SubscriptionPro\modules\license_manager\db\LicenseKeysTable;
use SubscriptionPro\modules\license_manager\db\LicenseProductsTable;
use SubscriptionPro\modules\license_manager\pages\LicenseDashboard;
use SubscriptionPro\modules\license_manager\pages\LicenseKeysPage;
use SubscriptionPro\modules\license_manager\pages\LicenseProductsPage;
use SubscriptionPro\modules\license_manager\pages\LicenseSettingsPage;
use SubscriptionPro\modules\license_manager\schema\LicenseManagerSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseManagerModule extends AbstractModule {

    private ?LicenseKeyGenerator $generator = null;
    private ?LicenseValidator $validator = null;
    private ?LicenseRestApi $rest_api = null;
    private ?SoftwareUpdateServer $update_server = null;
    private ?LicenseDashboard $dashboard_page = null;
    private ?LicenseKeysPage $keys_page = null;
    private ?LicenseProductsPage $products_page = null;
    private ?LicenseSettingsPage $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'license_', 'license' );
    }

    public function get_id(): string {
        return 'license_manager';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();
        if ( $db_tables ) {
            $db_tables->register_schema( new LicenseManagerSchema() );
        }

        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'license', 'license_', $this->get_settings_schema() );
        }

        add_action( 'rest_api_init', [ $this->get_rest_api(), 'register_routes' ] );
        add_action( BillingCoreModule::HOOK_SUBSCRIPTION_CREATED, [ $this, 'auto_generate_license' ], 10, 2 );
        add_action( BillingCoreModule::HOOK_SUBSCRIPTION_CANCELLED, [ $this, 'suspend_license' ], 10, 2 );
        add_action( BillingCoreModule::HOOK_SUBSCRIPTION_RENEWED, [ $this, 'reactivate_or_extend_license' ], 10, 2 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 50, 1 );
        add_action( 'admin_init', [ $this, 'handle_admin_requests' ] );
        add_action( 'subscriptionpro_dashboard_module_contribute_license_manager', [ $this, 'contribute_to_dashboard' ], 10, 3 );

        ( new LicenseManagerAjax( $this->plugin ) )->register();
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'license-dashboard',
                'page_title'      => __( 'License Dashboard', 'subscriptionpro' ),
                'menu_title'      => __( 'Licenses', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->dashboard_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 80,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-key',
            ],
            [
                'id'              => 'license-keys',
                'page_title'      => __( 'License Keys', 'subscriptionpro' ),
                'menu_title'      => __( 'License Keys', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->keys_page(), 'get_scheme' ],
                'parent_id'       => 'license-dashboard',
                'priority'        => 81,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-key',
            ],
            [
                'id'              => 'license-products',
                'page_title'      => __( 'License Products', 'subscriptionpro' ),
                'menu_title'      => __( 'Products', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->products_page(), 'get_scheme' ],
                'parent_id'       => 'license-dashboard',
                'priority'        => 82,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-box',
            ],
            [
                'id'              => 'license-settings',
                'page_title'      => __( 'License Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'Settings', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->settings_page(), 'get_scheme' ],
                'parent_id'       => 'license-dashboard',
                'priority'        => 83,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-sliders',
            ],
        ];

        foreach ( $pages as $page ) {
            $admin->register_page( $page );
        }
    }

    public function handle_admin_requests(): void {
        if ( ! current_user_can( 'manage_options' ) || empty( $_POST['subscriptionpro_license_action'] ) ) {
            return;
        }

        check_admin_referer( 'subscriptionpro_license_admin' );

        $action = sanitize_key( wp_unslash( (string) $_POST['subscriptionpro_license_action'] ) );

        if ( 'save_settings' === $action ) {
            $settings = [
                'license_default_activation_limit' => isset( $_POST['license_default_activation_limit'] ) ? max( 0, (int) wp_unslash( (string) $_POST['license_default_activation_limit'] ) ) : 1,
                'license_key_prefix'               => isset( $_POST['license_key_prefix'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['license_key_prefix'] ) ) : '',
                'license_group_count'              => isset( $_POST['license_group_count'] ) ? max( 1, (int) wp_unslash( (string) $_POST['license_group_count'] ) ) : 4,
                'license_group_length'             => isset( $_POST['license_group_length'] ) ? max( 4, (int) wp_unslash( (string) $_POST['license_group_length'] ) ) : 6,
                'license_auto_generate_on_purchase'=> ! empty( $_POST['license_auto_generate_on_purchase'] ),
            ];
            $this->plugin->settings->save_module_settings( 'license', $settings );
        }

        if ( 'save_product' === $action ) {
            $this->save_product_from_request();
        }
    }

    public function auto_generate_license( int $subscription_id, array $subscription ): void {
        if ( ! $this->plugin->settings->get_option( 'license_auto_generate_on_purchase', true ) ) {
            return;
        }

        $table    = new LicenseKeysTable();
        $existing = $table->find_where( [ 'subscription_id' => $subscription_id ], 1, 0 );

        if ( ! empty( $existing ) ) {
            return;
        }

        $table->insert(
            [
                'user_id'           => (int) $subscription['user_id'],
                'subscription_id'   => $subscription_id,
                'license_key'       => $this->get_generator()->generate(
                    (string) $this->plugin->settings->get_option( 'license_key_prefix', '' ),
                    (int) $this->plugin->settings->get_option( 'license_group_count', 4 ),
                    (int) $this->plugin->settings->get_option( 'license_group_length', 6 )
                ),
                'status'            => 'active',
                'activations_limit' => (int) $this->plugin->settings->get_option( 'license_default_activation_limit', 1 ),
            ]
        );

        do_action( 'subscriptionpro/license/key_issued', $subscription_id, $subscription );
    }

    public function suspend_license( int $subscription_id, array $subscription ): void {
        $table = new LicenseKeysTable();
        $rows  = $table->find_where( [ 'subscription_id' => $subscription_id ], 100, 0 );

        foreach ( $rows as $license ) {
            $table->update( (int) $license['id'], [ 'status' => 'suspended' ] );
        }

        unset( $subscription );
    }

    public function reactivate_or_extend_license( int $subscription_id, array $subscription ): void {
        $table = new LicenseKeysTable();
        $rows  = $table->find_where( [ 'subscription_id' => $subscription_id ], 100, 0 );

        foreach ( $rows as $license ) {
            $table->update(
                (int) $license['id'],
                [
                    'status'     => 'active',
                    'expires_at' => ! empty( $subscription['current_period_end'] ) ? (string) $subscription['current_period_end'] : null,
                ]
            );
        }
    }

    public function contribute_to_dashboard( array $module, DashboardRegistry $registry, $plugin ): void {
        unset( $module, $plugin );

        $keys_table        = new LicenseKeysTable();
        $products_table    = new LicenseProductsTable();
        $activations_table = new LicenseActivationsTable();

        $active_keys       = $keys_table->count( [ 'status' => 'active' ] );
        $suspended_keys    = $keys_table->count( [ 'status' => 'suspended' ] );
        $product_count     = $products_table->count();
        $active_sites      = $activations_table->count( [ 'is_active' => 1 ] );
        $key_rows          = $keys_table->find_where( [], 12, 0 );
        $activation_slots  = 0;
        $activation_used   = 0;

        foreach ( $key_rows as $license_key ) {
            $activation_slots += max( 0, (int) ( $license_key['activations_limit'] ?? 0 ) );
            $activation_used  += max( 0, (int) ( $license_key['activations_used'] ?? 0 ) );
        }

        do_action(
            'subscriptionpro_dashboard_register_stat',
            [
                'id'       => 'license-active-keys',
                'title'    => __( 'Active Licenses', 'subscriptionpro' ),
                'value'    => $active_keys,
                'format'   => 'number',
                'icon'     => 'fa-solid fa-key',
                'class'    => $active_keys > 0 ? 'success' : 'info',
                'priority' => 20,
                'span'     => 3,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_status',
            [
                'id'       => 'license-activation-health',
                'text'     => __( 'License Activation Health', 'subscriptionpro' ),
                'detail'   => sprintf(
                    /* translators: 1: active site count, 2: suspended key count */
                    __( '%1$d active sites, %2$d suspended keys', 'subscriptionpro' ),
                    $active_sites,
                    $suspended_keys
                ),
                'icon'     => 'fa-solid fa-shield-keyhole',
                'badge'    => [
                    'text'       => $suspended_keys > 0 ? __( 'Review Needed', 'subscriptionpro' ) : __( 'Healthy', 'subscriptionpro' ),
                    'badge_type' => $suspended_keys > 0 ? 'warning' : 'success',
                ],
                'priority' => 12,
            ]
        );

        if ( $activation_slots > 0 ) {
            do_action(
                'subscriptionpro_dashboard_register_coverage',
                [
                    'id'       => 'license-activation-coverage',
                    'title'    => __( 'License Activation Usage', 'subscriptionpro' ),
                    'value'    => $activation_used,
                    'max'      => max( 1, $activation_slots ),
                    'status'   => $activation_used >= $activation_slots ? 'warning' : 'info',
                    'label'    => sprintf(
                        /* translators: 1: used slots, 2: total slots */
                        __( '%1$d of %2$d activation slots in use', 'subscriptionpro' ),
                        $activation_used,
                        $activation_slots
                    ),
                    'priority' => 12,
                ]
            );
        }

        do_action(
            'subscriptionpro_dashboard_register_tile',
            [
                'title'    => __( 'License Ops', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-key',
                'content'  => __( 'Review issued keys, product packages, and activation traffic.', 'subscriptionpro' ),
                'footer'   => [
                    'label' => __( 'Open Licenses', 'subscriptionpro' ),
                    'url'   => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=license-dashboard' ),
                ],
                'priority' => 18,
            ]
        );

        $registry->add_extra_card(
            [
                'span'      => 6,
                'priority'  => 20,
                'component' => [
                    'type'  => 'card',
                    'title' => __( 'License Operations', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-key',
                    'data'  => [
                        [
                            'type'    => 'list',
                            'items'   => [
                                [
                                    'title'       => __( 'Products Published', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d software products are ready for licensing and update delivery.', 'subscriptionpro' ), $product_count ),
                                    'icon'        => 'fa-solid fa-box',
                                ],
                                [
                                    'title'       => __( 'Active Sites', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d active installations are currently validated by your license service.', 'subscriptionpro' ), $active_sites ),
                                    'icon'        => 'fa-solid fa-globe',
                                ],
                                [
                                    'title'       => __( 'Suspended Keys', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d keys are currently suspended and may need customer follow-up.', 'subscriptionpro' ), $suspended_keys ),
                                    'icon'        => 'fa-solid fa-user-lock',
                                ],
                            ],
                            'style'   => 'timeline',
                            'compact' => false,
                        ],
                    ],
                ],
            ],
            'row_3'
        );

        if ( 0 === $product_count ) {
            do_action(
                'subscriptionpro_dashboard_register_recommendation',
                [
                    'title'        => __( 'Add a Licensed Product', 'subscriptionpro' ),
                    'description'  => __( 'License Manager is active, but there are no software products configured yet for updates or entitlement checks.', 'subscriptionpro' ),
                    'priority'     => 'medium',
                    'action'       => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=license-products' ),
                    'action_label' => __( 'Open Products', 'subscriptionpro' ),
                ]
            );
        }
    }

    public function get_generator(): LicenseKeyGenerator {
        if ( null === $this->generator ) {
            $this->generator = new LicenseKeyGenerator();
        }
        return $this->generator;
    }

    public function get_validator(): LicenseValidator {
        if ( null === $this->validator ) {
            $this->validator = new LicenseValidator();
        }
        return $this->validator;
    }

    public function get_update_server(): SoftwareUpdateServer {
        if ( null === $this->update_server ) {
            $this->update_server = new SoftwareUpdateServer( $this->get_validator() );
        }
        return $this->update_server;
    }

    public function get_rest_api(): LicenseRestApi {
        if ( null === $this->rest_api ) {
            $this->rest_api = new LicenseRestApi( $this->get_validator(), $this->get_update_server() );
        }
        return $this->rest_api;
    }

    private function dashboard_page(): LicenseDashboard {
        if ( null === $this->dashboard_page ) {
            $this->dashboard_page = new LicenseDashboard( $this->plugin );
        }
        return $this->dashboard_page;
    }

    private function keys_page(): LicenseKeysPage {
        if ( null === $this->keys_page ) {
            $this->keys_page = new LicenseKeysPage( $this->plugin );
        }
        return $this->keys_page;
    }

    private function products_page(): LicenseProductsPage {
        if ( null === $this->products_page ) {
            $this->products_page = new LicenseProductsPage( $this->plugin );
        }
        return $this->products_page;
    }

    private function settings_page(): LicenseSettingsPage {
        if ( null === $this->settings_page ) {
            $this->settings_page = new LicenseSettingsPage( $this->plugin );
        }
        return $this->settings_page;
    }

    private function save_product_from_request(): void {
        $products = new LicenseProductsTable();
        $data = [
            'name'          => isset( $_POST['license_product_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['license_product_name'] ) ) : '',
            'slug'          => isset( $_POST['license_product_slug'] ) ? sanitize_title( wp_unslash( (string) $_POST['license_product_slug'] ) ) : '',
            'version'       => isset( $_POST['license_product_version'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['license_product_version'] ) ) : '',
            'download_url'  => isset( $_POST['license_product_download_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['license_product_download_url'] ) ) : '',
            'changelog_url' => isset( $_POST['license_product_changelog_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['license_product_changelog_url'] ) ) : '',
            'icon_url'      => isset( $_POST['license_product_icon_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['license_product_icon_url'] ) ) : '',
            'requires'      => isset( $_POST['license_product_requires'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['license_product_requires'] ) ) : '',
            'tested'        => isset( $_POST['license_product_tested'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['license_product_tested'] ) ) : '',
        ];

        if ( '' === $data['name'] || '' === $data['version'] ) {
            wp_safe_redirect(
                add_query_arg(
                    [
                        'page'       => 'subscriptionpro-dashboard',
                        'ug_page'    => 'license-products',
                        'save_error' => 'validation',
                    ],
                    admin_url( 'admin.php' )
                )
            );
            exit;
        }

        if ( ! empty( $_FILES['license_product_zip']['name'] ) && ! empty( $_FILES['license_product_zip']['tmp_name'] ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            $upload = wp_handle_upload( $_FILES['license_product_zip'], [ 'test_form' => false ] );
            if ( ! empty( $upload['error'] ) ) {
                wp_safe_redirect(
                    add_query_arg(
                        [
                            'page'       => 'subscriptionpro-dashboard',
                            'ug_page'    => 'license-products',
                            'save_error' => rawurlencode( sanitize_text_field( (string) $upload['error'] ) ),
                        ],
                        admin_url( 'admin.php' )
                    )
                );
                exit;
            }

            if ( ! empty( $upload['url'] ) ) {
                $data['download_url'] = esc_url_raw( (string) $upload['url'] );
            }
        }

        $product_id = isset( $_POST['license_product_id'] ) ? absint( wp_unslash( (string) $_POST['license_product_id'] ) ) : 0;
        $data['slug'] = $this->generate_product_slug( $products, (string) $data['name'], (string) $data['slug'], $product_id );

        if ( $product_id > 0 ) {
            $products->update( $product_id, $data );
        } else {
            $product_id = (int) $products->insert( $data );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'         => 'subscriptionpro-dashboard',
                    'ug_page'      => 'license-products',
                    'product_id'   => $product_id,
                    'saved_product'=> 1,
                ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    private function generate_product_slug( LicenseProductsTable $products, string $name, string $requested_slug, int $product_id ): string {
        $base_slug = sanitize_title( '' !== trim( $requested_slug ) ? $requested_slug : $name );
        $base_slug = '' !== $base_slug ? $base_slug : 'product';
        $slug      = $base_slug;
        $suffix    = 2;

        while ( $this->product_slug_exists_for_other_product( $products, $slug, $product_id ) ) {
            $slug = $base_slug . '-' . $suffix;
            ++$suffix;
        }

        return $slug;
    }

    private function product_slug_exists_for_other_product( LicenseProductsTable $products, string $slug, int $product_id ): bool {
        $matches = $products->find_where( [ 'slug' => $slug ], 5, 0 );

        foreach ( $matches as $match ) {
            if ( (int) ( $match['id'] ?? 0 ) !== $product_id ) {
                return true;
            }
        }

        return false;
    }

    private function get_settings_schema(): array {
        return [
            'license_default_activation_limit' => [ 'type' => 'number', 'default' => 1 ],
            'license_key_prefix'               => [ 'type' => 'text', 'default' => '' ],
            'license_group_count'              => [ 'type' => 'number', 'default' => 4 ],
            'license_group_length'             => [ 'type' => 'number', 'default' => 6 ],
            'license_auto_generate_on_purchase'=> [ 'type' => 'bool', 'default' => true ],
        ];
    }
}
