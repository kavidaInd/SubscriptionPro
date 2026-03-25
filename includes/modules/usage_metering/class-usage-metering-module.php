<?php
/**
 * Usage metering module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\usage_metering;

use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\db\InvoiceItemsTable;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\usage_metering\ajax\UsageMeteringAjax;
use SubscriptionPro\modules\usage_metering\pages\UsageDashboardPage;
use SubscriptionPro\modules\usage_metering\pages\UsageLimitsPage;
use SubscriptionPro\modules\usage_metering\schema\UsageMeteringSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UsageMeteringModule extends AbstractModule {

    private ?UsageRecorder $recorder = null;

    private ?UsageBillingCalculator $billing_calculator = null;

    private ?UsageDashboardPage $dashboard_page = null;

    private ?UsageLimitsPage $limits_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'usage_metering_', 'usage_metering' );
    }

    public function get_id(): string {
        return 'usage_metering';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new UsageMeteringSchema() );
        }

        add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );
        add_action( BillingCoreModule::HOOK_SUBSCRIPTION_RENEWED, [ $this, 'handle_subscription_renewed' ], 20, 4 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 205, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );

        ( new UsageMeteringAjax( $this->plugin ) )->register();
    }

    public function register_rest_routes(): void {
        register_rest_route(
            'subscriptionpro/v1',
            '/usage/record',
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'handle_rest_record' ],
                'permission_callback' => [ $this, 'authorize_rest_record' ],
            ]
        );
    }

    public function authorize_rest_record( \WP_REST_Request $request ) {
        $validated = $this->validate_rest_license_request( $request );

        if ( is_wp_error( $validated ) ) {
            return $validated;
        }

        return true;
    }

    public function handle_rest_record( \WP_REST_Request $request ): \WP_REST_Response {
        $validated = $this->validate_rest_license_request( $request );

        if ( is_wp_error( $validated ) ) {
            return new \WP_REST_Response(
                [
                    'success' => false,
                    'message' => $validated->get_error_message(),
                ],
                (int) ( $validated->get_error_data()['status'] ?? 403 )
            );
        }

        $license        = is_array( $validated['license'] ?? null ) ? $validated['license'] : [];
        $subscription_id = (int) ( $license['subscription_id'] ?? 0 );

        if ( $subscription_id <= 0 ) {
            return new \WP_REST_Response(
                [
                    'success' => false,
                    'message' => __( 'This license is not connected to a billable subscription.', 'subscriptionpro' ),
                ],
                400
            );
        }

        $recorded = $this->get_recorder()->record(
            $subscription_id,
            sanitize_key( (string) $request->get_param( 'metric_key' ) ),
            (int) $request->get_param( 'quantity' ),
            is_array( $request->get_param( 'metadata' ) ) ? $request->get_param( 'metadata' ) : []
        );

        return new \WP_REST_Response(
            [
                'success' => $recorded,
                'message' => $recorded ? __( 'Usage recorded.', 'subscriptionpro' ) : __( 'Usage record failed.', 'subscriptionpro' ),
            ],
            $recorded ? 200 : 400
        );
    }

    private function validate_rest_license_request( \WP_REST_Request $request ) {
        if ( ! class_exists( '\SubscriptionPro\modules\license_manager\LicenseValidator' ) ) {
            return new \WP_Error(
                'subscriptionpro_usage_license_validation_unavailable',
                __( 'License validation is unavailable.', 'subscriptionpro' ),
                [ 'status' => 503 ]
            );
        }

        $license_key = sanitize_text_field( (string) $request->get_header( 'X-License-Key' ) );
        $domain      = sanitize_text_field( (string) $request->get_param( 'domain' ) );
        $ip          = sanitize_text_field( (string) $request->get_param( 'ip' ) );

        if ( '' === $license_key ) {
            return new \WP_Error(
                'subscriptionpro_usage_missing_license',
                __( 'A license key is required.', 'subscriptionpro' ),
                [ 'status' => 403 ]
            );
        }

        $validator = new \SubscriptionPro\modules\license_manager\LicenseValidator();
        $validated = $validator->validate( $license_key, $domain, $ip );

        if ( empty( $validated['valid'] ) ) {
            return new \WP_Error(
                'subscriptionpro_usage_license_invalid',
                (string) ( $validated['message'] ?? __( 'License validation failed.', 'subscriptionpro' ) ),
                [ 'status' => 403 ]
            );
        }

        return $validated;
    }

    public function handle_subscription_renewed( int $subscription_id, array $subscription, int $invoice_id, array $invoice ): void {
        $period = $this->resolve_previous_period( $subscription );

        if ( empty( $period['start'] ) || empty( $period['end'] ) ) {
            return;
        }

        $overages = $this->get_billing_calculator()->calculate_overage( $subscription_id, $period['start'], $period['end'] );

        if ( empty( $overages ) ) {
            return;
        }

        $items_table   = new InvoiceItemsTable();
        $invoices_table = new InvoicesTable();
        $extra_total   = 0.0;

        foreach ( $overages as $overage ) {
            $items_table->insert(
                [
                    'invoice_id'      => $invoice_id,
                    'subscription_id' => $subscription_id,
                    'description'     => sanitize_text_field( (string) ( $overage['description'] ?? __( 'Usage overage', 'subscriptionpro' ) ) ),
                    'quantity'        => (float) ( $overage['overage_units'] ?? 0 ),
                    'unit_amount'     => (float) ( $overage['unit_price'] ?? 0 ),
                    'total_amount'    => (float) ( $overage['total'] ?? 0 ),
                    'item_type'       => 'overage',
                    'reference_type'  => 'usage_metric',
                    'reference_id'    => 0,
                    'metadata'        => [
                        'metric_key'     => (string) ( $overage['metric_key'] ?? '' ),
                        'period_start'   => $period['start'],
                        'period_end'     => $period['end'],
                        'overage_units'  => (int) ( $overage['overage_units'] ?? 0 ),
                    ],
                ]
            );

            $extra_total += (float) ( $overage['total'] ?? 0 );
        }

        if ( $extra_total > 0 ) {
            $invoice_row = $invoices_table->find( $invoice_id );

            if ( $invoice_row ) {
                $invoices_table->update(
                    $invoice_id,
                    [
                        'subtotal'   => (float) ( $invoice_row['subtotal'] ?? 0 ) + $extra_total,
                        'total'      => (float) ( $invoice_row['total'] ?? 0 ) + $extra_total,
                        'updated_at' => current_time( 'mysql' ),
                    ]
                );
            }

            $this->get_recorder()->mark_period_billed( $subscription_id, $period['start'], $period['end'] );
        }

        unset( $invoice );
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'usage-dashboard',
                'page_title'      => __( 'Usage Metering', 'subscriptionpro' ),
                'menu_title'      => __( 'Usage Metering', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->dashboard_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 215,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-gauge-high',
            ],
            [
                'id'              => 'usage-limits',
                'page_title'      => __( 'Usage Limits', 'subscriptionpro' ),
                'menu_title'      => __( 'Limits', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->limits_page(), 'get_scheme' ],
                'parent_id'       => 'usage-dashboard',
                'priority'        => 216,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-ruler-combined',
            ],
        ];

        foreach ( $pages as $page ) {
            $admin->register_page( $page );
        }
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'usage-dashboard', 'usage-limits' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-usage-metering-admin',
            $module_url . 'assets/css/usage-metering-admin.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-usage-metering-admin',
            $module_url . 'assets/js/usage-metering-admin.js',
            [ 'jquery' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-usage-metering-admin',
            'subscriptionproUsageMetering',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
            ]
        );
    }

    public function get_recorder(): UsageRecorder {
        if ( null === $this->recorder ) {
            $this->recorder = new UsageRecorder( $this->plugin );
        }

        return $this->recorder;
    }

    public function get_billing_calculator(): UsageBillingCalculator {
        if ( null === $this->billing_calculator ) {
            $this->billing_calculator = new UsageBillingCalculator( $this->plugin, $this->get_recorder() );
        }

        return $this->billing_calculator;
    }

    private function dashboard_page(): UsageDashboardPage {
        if ( null === $this->dashboard_page ) {
            $this->dashboard_page = new UsageDashboardPage( $this->plugin );
        }

        return $this->dashboard_page;
    }

    private function limits_page(): UsageLimitsPage {
        if ( null === $this->limits_page ) {
            $this->limits_page = new UsageLimitsPage( $this->plugin );
        }

        return $this->limits_page;
    }

    private function resolve_previous_period( array $subscription ): array {
        $plan = $this->plugin->modules->get( 'billing_core' )?->get_engine()?->get_plan( (int) ( $subscription['plan_id'] ?? 0 ) );
        $end  = (string) ( $subscription['current_period_start'] ?? '' );

        if ( '' === $end || ! $plan ) {
            return [ 'start' => '', 'end' => '' ];
        }

        $count    = max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) );
        $interval = sanitize_key( (string) ( $plan['billing_interval'] ?? 'month' ) );
        $start_ts = strtotime( '-' . $count . ' ' . $interval, strtotime( $end ) );

        return [
            'start' => $start_ts ? gmdate( 'Y-m-d H:i:s', $start_ts ) : '',
            'end'   => $end,
        ];
    }
}
