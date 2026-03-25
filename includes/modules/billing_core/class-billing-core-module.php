<?php
/**
 * Billing core module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core;

use SubscriptionPro\modules\billing_core\ajax\BillingCoreAjax;
use SubscriptionPro\modules\billing_core\db\InvoiceItemsTable;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\billing_core\pages\BillingDashboard;
use SubscriptionPro\modules\billing_core\pages\BillingSettings;
use SubscriptionPro\modules\billing_core\pages\InvoicesPage;
use SubscriptionPro\modules\billing_core\pages\PlansPage;
use SubscriptionPro\modules\billing_core\pages\SubscriptionsPage;
use SubscriptionPro\modules\billing_core\schema\BillingCoreSchema;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\dashboard\DashboardRegistry;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BillingCoreModule extends AbstractModule {

    public const HOOK_SUBSCRIPTION_CREATED      = 'subscriptionpro/billing/subscription_created';
    public const HOOK_SUBSCRIPTION_CANCELLED    = 'subscriptionpro/billing/subscription_cancelled';
    public const HOOK_INVOICE_PAID              = 'subscriptionpro/billing/invoice_paid';
    public const HOOK_INVOICE_FAILED            = 'subscriptionpro/billing/invoice_failed';
    public const HOOK_SUBSCRIPTION_RENEWED      = 'subscriptionpro/billing/subscription_renewed';
    public const HOOK_TRIAL_ENDING_SOON         = 'subscriptionpro/billing/trial_ending_soon';
    public const HOOK_SUBSCRIPTION_FAILED_FINAL = 'subscriptionpro/billing/subscription_failed_final';
    public const CRON_HOOK                      = 'subscriptionpro_daily_cron';

    private ?BillingEngine $engine = null;

    private ?WebhookController $webhook_controller = null;

    private ?DunningManager $dunning_manager = null;

    private ?BillingRestApi $rest_api = null;

    private ?CheckoutBlock $checkout_block = null;

    private ?BillingDashboard $dashboard_page = null;

    private ?SubscriptionsPage $subscriptions_page = null;

    private ?PlansPage $plans_page = null;

    private ?InvoicesPage $invoices_page = null;

    private ?BillingSettings $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'billing_', 'billing' );
    }

    public function get_id(): string {
        return 'billing_core';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new BillingCoreSchema() );
        }

        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'billing', 'billing_', $this->get_settings_schema() );
        }

        add_action( 'init', [ $this, 'register_webhook_endpoint' ] );
        add_action( 'init', [ $this, 'register_checkout_runtime_components' ] );
        add_action( 'rest_api_init', [ $this->get_rest_api(), 'register_routes' ] );
        add_action( 'wp_loaded', [ $this, 'register_cron_jobs' ] );
        add_action( 'wp_loaded', [ $this, 'handle_webhook_request' ] );
        add_action( self::CRON_HOOK, [ $this, 'run_daily_maintenance' ] );
        add_action( 'admin_init', [ $this, 'handle_admin_requests' ] );
        add_filter( 'subscriptionpro_process_bulk_item', [ $this, 'handle_bulk_subscription_item' ], 10, 3 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 30, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'subscriptionpro_dashboard_module_contribute_billing_core', [ $this, 'contribute_to_dashboard' ], 10, 3 );

        ( new BillingCoreAjax( $this->plugin ) )->register();

        add_action(
            'subscriptionpro/billing/cancel_subscription',
            fn( $subscription_id, $immediate = false ) => $this->get_engine()->cancel_subscription( (int) $subscription_id, (bool) $immediate ),
            10,
            2
        );
        add_action(
            'subscriptionpro/billing/pause_subscription',
            fn( $subscription_id, $resume_date = null ) => $this->get_engine()->pause_subscription( (int) $subscription_id, is_string( $resume_date ) ? $resume_date : null ),
            10,
            2
        );
        add_action(
            'subscriptionpro/billing/resume_subscription',
            fn( $subscription_id ) => $this->get_engine()->resume_subscription( (int) $subscription_id ),
            10,
            1
        );
        add_action(
            'subscriptionpro/billing/record_payment',
            fn( $subscription_id, $payment_data = [] ) => $this->get_engine()->record_payment( (int) $subscription_id, is_array( $payment_data ) ? $payment_data : [] ),
            10,
            2
        );
    }

    public function register_webhook_endpoint(): void {
        add_rewrite_tag( '%subscriptionpro_billing_webhook%', '1' );
        add_rewrite_tag( '%subscriptionpro_gateway%', '([^&]+)' );
        add_rewrite_rule(
            '^subscriptionpro/webhook/([^/]+)/?$',
            'index.php?subscriptionpro_billing_webhook=1&subscriptionpro_gateway=$matches[1]',
            'top'
        );
    }

    public function register_checkout_runtime_components(): void {
        $this->get_checkout_block()->register();
    }

    public function handle_webhook_request(): void {
        $is_webhook = get_query_var( 'subscriptionpro_billing_webhook' );

        if ( ! $is_webhook && empty( $_GET['subscriptionpro_webhook'] ) ) {
            return;
        }

        $gateway = get_query_var( 'subscriptionpro_gateway' );

        if ( ! $gateway && ! empty( $_GET['gateway'] ) ) {
            $gateway = sanitize_key( wp_unslash( (string) $_GET['gateway'] ) );
        }

        if ( ! $gateway ) {
            status_header( 400 );
            wp_send_json( [ 'status' => 'error', 'message' => __( 'Gateway parameter is required.', 'subscriptionpro' ) ], 400 );
        }

        $this->get_webhook_controller()->handle( sanitize_key( (string) $gateway ) );
        exit;
    }

    public function register_cron_jobs(): void {
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
        }
    }

    public function run_daily_maintenance(): void {
        $this->get_dunning_manager()->run_dunning_cycle();
        $this->check_trial_expiry();
        $this->check_subscription_expiry();
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'billing-dashboard',
                'page_title'      => __( 'Billing Dashboard', 'subscriptionpro' ),
                'menu_title'      => __( 'Billing', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->dashboard_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 30,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-sack-dollar',
            ],
            [
                'id'              => 'subscriptions',
                'page_title'      => __( 'Subscriptions', 'subscriptionpro' ),
                'menu_title'      => __( 'Subscriptions', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->subscriptions_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 31,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-users',
            ],
            [
                'id'              => 'plans',
                'page_title'      => __( 'Plans', 'subscriptionpro' ),
                'menu_title'      => __( 'Plans', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->plans_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 32,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-cubes-stacked',
            ],
            [
                'id'              => 'invoices',
                'page_title'      => __( 'Invoices', 'subscriptionpro' ),
                'menu_title'      => __( 'Invoices', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->invoices_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 33,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-file-invoice-dollar',
            ],
            [
                'id'              => 'billing-settings',
                'page_title'      => __( 'Billing Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'Settings', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->settings_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 34,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-sliders',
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

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'billing-dashboard', 'subscriptions', 'plans', 'invoices', 'billing-settings' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style( 'subscriptionpro-billing-admin', $module_url . 'assets/css/billing-core-page.css', [ 'admin-base', 'admin-components' ], SUBSCRIPTIONPRO_VERSION );
        wp_enqueue_script(
            'subscriptionpro-billing-admin',
            $module_url . 'assets/js/billing-core-page.js',
            [ 'jquery', 'jquery-ui-sortable', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-billing-admin',
            'subscriptionproBillingCore',
            [
                'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'subscriptionpro_billing_admin' ),
            ]
        );
    }

    public function handle_admin_requests(): void {
        if ( ! is_admin() || ! current_user_can( $this->plugin->get_capability() ) ) {
            return;
        }

        if ( isset( $_GET['subscriptionpro_billing_download_pdf'], $_GET['invoice_id'] ) ) {
            $this->download_invoice_pdf( (int) $_GET['invoice_id'] );
        }
    }

    public function handle_bulk_subscription_item( $result, string $action, int $item_id ) {
        $subscription = ( new SubscriptionsTable() )->find( $item_id );

        if ( ! $subscription ) {
            return $result;
        }

        switch ( $action ) {
            case 'pause':
                return $this->get_engine()->pause_subscription( $item_id, null );

            case 'cancel':
                return $this->get_engine()->cancel_subscription( $item_id, false );

            case 'activate':
                return ( new SubscriptionsTable() )->update(
                $item_id,
                [
                    'status'      => 'active',
                    'pause_start' => null,
                    'pause_end'   => null,
                ]
                );

            default:
                return $result;
        }
    }

    public function get_engine(): BillingEngine {
        if ( null === $this->engine ) {
            $this->engine = new BillingEngine( $this->plugin );
        }

        return $this->engine;
    }

    private function get_webhook_controller(): WebhookController {
        if ( null === $this->webhook_controller ) {
            $this->webhook_controller = new WebhookController( $this->plugin );
        }

        return $this->webhook_controller;
    }

    private function get_dunning_manager(): DunningManager {
        if ( null === $this->dunning_manager ) {
            $this->dunning_manager = new DunningManager( $this->plugin );
        }

        return $this->dunning_manager;
    }

    private function get_rest_api(): BillingRestApi {
        if ( null === $this->rest_api ) {
            $this->rest_api = new BillingRestApi( $this->plugin, $this->get_engine() );
        }

        return $this->rest_api;
    }

    private function get_checkout_block(): CheckoutBlock {
        if ( null === $this->checkout_block ) {
            $this->checkout_block = new CheckoutBlock( $this->plugin );
        }

        return $this->checkout_block;
    }

    private function dashboard_page(): BillingDashboard {
        if ( null === $this->dashboard_page ) {
            $this->dashboard_page = new BillingDashboard( $this->plugin );
        }

        return $this->dashboard_page;
    }

    private function subscriptions_page(): SubscriptionsPage {
        if ( null === $this->subscriptions_page ) {
            $this->subscriptions_page = new SubscriptionsPage( $this->plugin );
        }

        return $this->subscriptions_page;
    }

    private function plans_page(): PlansPage {
        if ( null === $this->plans_page ) {
            $this->plans_page = new PlansPage( $this->plugin );
        }

        return $this->plans_page;
    }

    private function invoices_page(): InvoicesPage {
        if ( null === $this->invoices_page ) {
            $this->invoices_page = new InvoicesPage( $this->plugin );
        }

        return $this->invoices_page;
    }

    private function settings_page(): BillingSettings {
        if ( null === $this->settings_page ) {
            $this->settings_page = new BillingSettings( $this->plugin );
        }

        return $this->settings_page;
    }

    private function check_trial_expiry(): void {
        $table         = new SubscriptionsTable();
        $plans_table   = new PlansTable();
        $subscriptions = $table->find_where( [ 'status' => 'trialing' ], 500, 0 );
        $now           = current_time( 'timestamp', true );

        foreach ( $subscriptions as $subscription ) {
            $trial_end = ! empty( $subscription['trial_end'] ) ? strtotime( (string) $subscription['trial_end'] ) : 0;

            if ( $trial_end <= 0 ) {
                continue;
            }

            $metadata = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];

            if ( $trial_end > $now && $trial_end <= ( $now + ( 3 * DAY_IN_SECONDS ) ) && empty( $metadata['trial_notice_sent_at'] ) ) {
                $metadata['trial_notice_sent_at'] = gmdate( 'Y-m-d H:i:s', $now );
                $table->update( (int) $subscription['id'], [ 'metadata' => $metadata ] );
                do_action( self::HOOK_TRIAL_ENDING_SOON, (int) $subscription['id'], $subscription );
            }

            if ( $trial_end <= $now ) {
                $plan = $plans_table->find( (int) $subscription['plan_id'] );
                $table->update(
                    (int) $subscription['id'],
                    [
                        'status'               => 'past_due',
                        'current_period_start' => gmdate( 'Y-m-d H:i:s', $trial_end ),
                        'current_period_end'   => $plan ? gmdate( 'Y-m-d H:i:s', strtotime( '+' . max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) ) . ' ' . ( $plan['billing_interval'] ?? 'month' ), $trial_end ) ) : null,
                        'metadata'             => array_merge(
                            $metadata,
                            [
                                'dunning_first_failed_at' => gmdate( 'Y-m-d H:i:s', $now ),
                                'dunning_retry_count'     => 0,
                            ]
                        ),
                    ]
                );

                do_action( self::HOOK_INVOICE_FAILED, (int) $subscription['id'], $table->find( (int) $subscription['id'] ), [ 'reason' => 'trial_expired' ] );
            }
        }
    }

    private function check_subscription_expiry(): void {
        $table         = new SubscriptionsTable();
        $subscriptions = $table->find_where( [], 1000, 0 );
        $now           = current_time( 'timestamp', true );

        foreach ( $subscriptions as $subscription ) {
            $current_end = ! empty( $subscription['current_period_end'] ) ? strtotime( (string) $subscription['current_period_end'] ) : 0;

            if ( $current_end <= 0 || $current_end > $now ) {
                continue;
            }

            if ( ! empty( $subscription['cancel_at_period_end'] ) ) {
                $this->get_engine()->cancel_subscription( (int) $subscription['id'], true );
                continue;
            }

            if ( 'paused' === ( $subscription['status'] ?? '' ) && ! empty( $subscription['pause_end'] ) && strtotime( (string) $subscription['pause_end'] ) <= $now ) {
                $this->get_engine()->resume_subscription( (int) $subscription['id'] );
                continue;
            }

            if ( in_array( (string) ( $subscription['status'] ?? '' ), [ 'active', 'trialing' ], true ) ) {
                $metadata = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
                $metadata['dunning_first_failed_at'] = $metadata['dunning_first_failed_at'] ?? gmdate( 'Y-m-d H:i:s', $now );
                $metadata['dunning_retry_count']     = (int) ( $metadata['dunning_retry_count'] ?? 0 );

                $table->update(
                    (int) $subscription['id'],
                    [
                        'status'   => 'past_due',
                        'metadata' => $metadata,
                    ]
                );

                do_action( self::HOOK_INVOICE_FAILED, (int) $subscription['id'], $table->find( (int) $subscription['id'] ), [ 'reason' => 'period_expired' ] );
            }
        }
    }

    private function download_invoice_pdf( int $invoice_id ): void {
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ), 'subscriptionpro_billing_pdf_' . $invoice_id ) ) {
            return;
        }

        $invoice = ( new InvoicesTable() )->find( $invoice_id );

        if ( ! $invoice ) {
            return;
        }

        $pdf = $this->build_invoice_pdf( $invoice );

        nocache_headers();
        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: attachment; filename="invoice-' . ( $invoice['invoice_number'] ?? $invoice_id ) . '.pdf"' );
        echo $pdf;
        exit;
    }

    private function build_invoice_pdf( array $invoice ): string {
        $page_width   = 612.0;
        $page_height  = 792.0;
        $margin       = 44.0;
        $content      = '';
        $invoice_id   = (int) ( $invoice['id'] ?? 0 );
        $invoice_no   = (string) ( $invoice['invoice_number'] ?? '#' . $invoice_id );
        $currency     = strtoupper( (string) ( $invoice['currency'] ?? 'USD' ) );
        $status       = ucfirst( str_replace( '_', ' ', (string) ( $invoice['status'] ?? 'draft' ) ) );
        $site_name    = wp_strip_all_tags( get_bloginfo( 'name' ) ?: __( 'SubscriptionPro', 'subscriptionpro' ) );
        $site_url     = wp_strip_all_tags( home_url( '/' ) );
        $admin_email  = sanitize_email( (string) get_option( 'admin_email', '' ) );
        $invoice_date = ! empty( $invoice['paid_at'] ) ? (string) $invoice['paid_at'] : ( ! empty( $invoice['due_at'] ) ? (string) $invoice['due_at'] : current_time( 'mysql' ) );
        $due_date     = ! empty( $invoice['due_at'] ) ? (string) $invoice['due_at'] : '';
        $user         = get_userdata( (int) ( $invoice['user_id'] ?? 0 ) );
        $items        = ( new InvoiceItemsTable() )->find_where( [ 'invoice_id' => $invoice_id ], 100, 0 );

        if ( empty( $items ) ) {
            $items[] = [
                'description'  => __( 'Subscription charge', 'subscriptionpro' ),
                'quantity'     => 1,
                'unit_amount'  => (float) ( $invoice['subtotal'] ?? $invoice['total'] ?? 0 ),
                'total_amount' => (float) ( $invoice['subtotal'] ?? $invoice['total'] ?? 0 ),
            ];
        }

        $billing_name  = (string) get_user_meta( (int) ( $invoice['user_id'] ?? 0 ), 'subscriptionpro_billing_name', true );
        $billing_email = (string) get_user_meta( (int) ( $invoice['user_id'] ?? 0 ), 'subscriptionpro_billing_email', true );
        $billing_phone = (string) get_user_meta( (int) ( $invoice['user_id'] ?? 0 ), 'subscriptionpro_billing_phone', true );
        $tax_profile   = $this->get_invoice_tax_profile( (int) ( $invoice['user_id'] ?? 0 ) );

        if ( '' === $billing_name && $user instanceof \WP_User ) {
            $billing_name = $user->display_name;
        }

        if ( '' === $billing_email && $user instanceof \WP_User ) {
            $billing_email = $user->user_email;
        }

        $bill_to_lines = array_values(
            array_filter(
                [
                    (string) ( $tax_profile['company_name'] ?? '' ),
                    $billing_name,
                    $billing_email,
                    $billing_phone,
                    trim(
                        implode(
                            ', ',
                            array_filter(
                                [
                                    (string) ( $tax_profile['city'] ?? '' ),
                                    (string) ( $tax_profile['state_code'] ?? '' ),
                                    (string) ( $tax_profile['postal_code'] ?? '' ),
                                ]
                            )
                        )
                    ),
                    (string) ( $tax_profile['country_code'] ?? '' ),
                    ! empty( $tax_profile['tax_id'] ) ? 'Tax ID: ' . (string) $tax_profile['tax_id'] : '',
                ],
                static fn( $value ): bool => '' !== trim( (string) $value )
            )
        );

        $content .= $this->pdf_fill_rect( $page_height, $margin, $margin, $page_width - ( 2 * $margin ), 96, [ 0.14, 0.24, 0.56 ] );
        $content .= $this->pdf_text( $page_height, $margin + 20, $margin + 28, $site_name, 'F2', 22, [ 1, 1, 1 ] );
        $content .= $this->pdf_text( $page_height, $margin + 20, $margin + 54, $site_url, 'F1', 10, [ 0.88, 0.92, 1 ] );

        if ( '' !== $admin_email ) {
            $content .= $this->pdf_text( $page_height, $margin + 20, $margin + 70, $admin_email, 'F1', 10, [ 0.88, 0.92, 1 ] );
        }

        $content .= $this->pdf_text( $page_height, 390, $margin + 26, __( 'INVOICE', 'subscriptionpro' ), 'F2', 28, [ 1, 1, 1 ] );
        $content .= $this->pdf_text( $page_height, 392, $margin + 58, sprintf( '%s %s', __( 'Invoice #', 'subscriptionpro' ), $invoice_no ), 'F1', 11, [ 0.90, 0.94, 1 ] );
        $content .= $this->pdf_text( $page_height, 392, $margin + 76, sprintf( '%s %s', __( 'Status:', 'subscriptionpro' ), $status ), 'F1', 11, [ 0.90, 0.94, 1 ] );

        $top = $margin + 122;

        $content .= $this->pdf_text( $page_height, $margin, $top, __( 'From', 'subscriptionpro' ), 'F2', 12, [ 0.15, 0.21, 0.36 ] );
        $content .= $this->pdf_text( $page_height, $margin, $top + 20, $site_name, 'F2', 12, [ 0.09, 0.13, 0.24 ] );
        $content .= $this->pdf_text( $page_height, $margin, $top + 38, $site_url, 'F1', 10, [ 0.38, 0.45, 0.58 ] );

        if ( '' !== $admin_email ) {
            $content .= $this->pdf_text( $page_height, $margin, $top + 54, $admin_email, 'F1', 10, [ 0.38, 0.45, 0.58 ] );
        }

        $bill_to_x     = 272.0;
        $summary_w     = 160.0;
        $summary_x     = $page_width - $margin - $summary_w;
        $bill_to_w     = max( 120.0, $summary_x - $bill_to_x - 24.0 );
        $gateway_label = ucwords( str_replace( '_', ' ', (string) ( $invoice['gateway'] ?? 'manual' ) ) );

        $content .= $this->pdf_text( $page_height, $bill_to_x, $top, __( 'Bill To', 'subscriptionpro' ), 'F2', 12, [ 0.15, 0.21, 0.36 ] );

        $bill_to_top = $top + 20;

        foreach ( $bill_to_lines as $line ) {
            $content     .= $this->pdf_wrapped_text( $page_height, $bill_to_x, $bill_to_top, $line, $bill_to_w, 'F1', 10, [ 0.22, 0.28, 0.40 ], 14, $bill_to_top );
            $bill_to_top += 16;
        }

        $summary_top = $top + 2;
        $summary_h   = 112.0;

        $content .= $this->pdf_fill_rect( $page_height, $summary_x, $summary_top, $summary_w, $summary_h, [ 0.95, 0.97, 1 ] );
        $content .= $this->pdf_stroke_rect( $page_height, $summary_x, $summary_top, $summary_w, $summary_h, [ 0.84, 0.88, 0.96 ] );
        $content .= $this->pdf_meta_box_row( $page_height, $summary_x + 12, $summary_top + 14, $summary_w - 24, __( 'Issued', 'subscriptionpro' ), $this->format_pdf_date( $invoice_date ) );
        $content .= $this->pdf_meta_box_row( $page_height, $summary_x + 12, $summary_top + 44, $summary_w - 24, __( 'Due', 'subscriptionpro' ), '' !== $due_date ? $this->format_pdf_date( $due_date ) : __( 'On receipt', 'subscriptionpro' ) );
        $content .= $this->pdf_meta_box_row( $page_height, $summary_x + 12, $summary_top + 74, $summary_w - 24, __( 'Gateway', 'subscriptionpro' ), $gateway_label );

        $table_top       = $top + 124;
        $table_x         = $margin;
        $table_width     = $page_width - ( 2 * $margin );
        $qty_w           = 54.0;
        $unit_w          = 96.0;
        $total_w         = 102.0;
        $description_w   = $table_width - $qty_w - $unit_w - $total_w;
        $description_x   = $table_x;
        $qty_x           = $description_x + $description_w;
        $unit_x          = $qty_x + $qty_w;
        $total_x         = $unit_x + $unit_w;
        $table_header_h  = 28.0;
        $cell_padding    = 12.0;

        $content .= $this->pdf_fill_rect( $page_height, $table_x, $table_top, $table_width, $table_header_h, [ 0.94, 0.96, 1 ] );
        $content .= $this->pdf_stroke_rect( $page_height, $table_x, $table_top, $table_width, $table_header_h, [ 0.82, 0.87, 0.95 ] );
        $content .= $this->pdf_line( $page_height, $qty_x, $table_top, $qty_x, $table_top + $table_header_h, [ 0.82, 0.87, 0.95 ], 1 );
        $content .= $this->pdf_line( $page_height, $unit_x, $table_top, $unit_x, $table_top + $table_header_h, [ 0.82, 0.87, 0.95 ], 1 );
        $content .= $this->pdf_line( $page_height, $total_x, $table_top, $total_x, $table_top + $table_header_h, [ 0.82, 0.87, 0.95 ], 1 );
        $content .= $this->pdf_text_in_cell( $page_height, $description_x + $cell_padding, $table_top, $description_w - ( 2 * $cell_padding ), $table_header_h, __( 'Description', 'subscriptionpro' ), 'left', 'F2', 10, [ 0.24, 0.31, 0.44 ] );
        $content .= $this->pdf_text_in_cell( $page_height, $qty_x, $table_top, $qty_w, $table_header_h, __( 'Qty', 'subscriptionpro' ), 'center', 'F2', 10, [ 0.24, 0.31, 0.44 ] );
        $content .= $this->pdf_text_in_cell( $page_height, $unit_x, $table_top, $unit_w, $table_header_h, __( 'Unit', 'subscriptionpro' ), 'center', 'F2', 10, [ 0.24, 0.31, 0.44 ] );
        $content .= $this->pdf_text_in_cell( $page_height, $total_x, $table_top, $total_w, $table_header_h, __( 'Total', 'subscriptionpro' ), 'center', 'F2', 10, [ 0.24, 0.31, 0.44 ] );

        $current_top = $table_top + $table_header_h;

        foreach ( $items as $index => $item ) {
            $description = (string) ( $item['description'] ?? __( 'Invoice item', 'subscriptionpro' ) );
            $desc_lines  = $this->pdf_wrap_lines( $description, max( 18, (int) floor( ( $description_w - ( 2 * $cell_padding ) ) / 5.4 ) ) );
            $row_height  = max( 30, 14 + ( count( $desc_lines ) * 13 ) );
            $text_block_top = $current_top + max( 8.0, ( $row_height - ( count( $desc_lines ) * 13 ) ) / 2 );

            if ( 0 === $index % 2 ) {
                $content .= $this->pdf_fill_rect( $page_height, $table_x, $current_top, $table_width, $row_height, [ 0.992, 0.995, 1 ] );
            }
            $content .= $this->pdf_stroke_rect( $page_height, $table_x, $current_top, $table_width, $row_height, [ 0.90, 0.93, 0.97 ] );
            $content .= $this->pdf_line( $page_height, $qty_x, $current_top, $qty_x, $current_top + $row_height, [ 0.92, 0.95, 0.98 ], 1 );
            $content .= $this->pdf_line( $page_height, $unit_x, $current_top, $unit_x, $current_top + $row_height, [ 0.92, 0.95, 0.98 ], 1 );
            $content .= $this->pdf_line( $page_height, $total_x, $current_top, $total_x, $current_top + $row_height, [ 0.92, 0.95, 0.98 ], 1 );

            foreach ( $desc_lines as $index => $line ) {
                $content .= $this->pdf_text( $page_height, $description_x + $cell_padding, $text_block_top + ( $index * 13 ), $line, 'F1', 10, [ 0.17, 0.22, 0.35 ] );
            }

            $content .= $this->pdf_text_in_cell( $page_height, $qty_x, $current_top, $qty_w, $row_height, $this->format_pdf_number( (float) ( $item['quantity'] ?? 1 ) ), 'center', 'F1', 10, [ 0.17, 0.22, 0.35 ] );
            $content .= $this->pdf_text_in_cell( $page_height, $unit_x, $current_top, $unit_w, $row_height, $this->format_pdf_money( (float) ( $item['unit_amount'] ?? 0 ), $currency ), 'center', 'F1', 10, [ 0.17, 0.22, 0.35 ] );
            $content .= $this->pdf_text_in_cell( $page_height, $total_x, $current_top, $total_w, $row_height, $this->format_pdf_money( (float) ( $item['total_amount'] ?? 0 ), $currency ), 'center', 'F2', 10, [ 0.10, 0.16, 0.28 ] );

            $current_top += $row_height;
        }

        $totals_top = $current_top + 22;
        $totals_x   = 350.0;
        $totals_w   = $page_width - $margin - $totals_x;

        $content .= $this->pdf_fill_rect( $page_height, $totals_x, $totals_top, $totals_w, 96, [ 0.98, 0.99, 1 ] );
        $content .= $this->pdf_stroke_rect( $page_height, $totals_x, $totals_top, $totals_w, 96, [ 0.84, 0.88, 0.96 ] );
        $content .= $this->pdf_label_value_row( $page_height, $totals_x + 14, $totals_top + 16, $totals_w - 28, __( 'Subtotal', 'subscriptionpro' ), $this->format_pdf_money( (float) ( $invoice['subtotal'] ?? 0 ), $currency ) );
        $content .= $this->pdf_label_value_row( $page_height, $totals_x + 14, $totals_top + 36, $totals_w - 28, __( 'Tax', 'subscriptionpro' ), $this->format_pdf_money( (float) ( $invoice['tax_amount'] ?? 0 ), $currency ) );
        $content .= $this->pdf_label_value_row( $page_height, $totals_x + 14, $totals_top + 56, $totals_w - 28, __( 'Discount', 'subscriptionpro' ), $this->format_pdf_money( (float) ( $invoice['discount_amount'] ?? 0 ), $currency ) );
        $content .= $this->pdf_line( $page_height, $totals_x + 14, $totals_top + 74, $totals_x + $totals_w - 14, $totals_top + 74, [ 0.80, 0.85, 0.93 ], 1 );
        $content .= $this->pdf_label_value_row( $page_height, $totals_x + 14, $totals_top + 84, $totals_w - 28, __( 'Total', 'subscriptionpro' ), $this->format_pdf_money( (float) ( $invoice['total'] ?? 0 ), $currency ), true );

        $footer_top = min( $page_height - 54, $totals_top + 132 );
        $content   .= $this->pdf_line( $page_height, $margin, $footer_top, $page_width - $margin, $footer_top, [ 0.86, 0.90, 0.96 ], 1 );
        $content   .= $this->pdf_text( $page_height, $margin, $footer_top + 18, sprintf( __( 'Generated by %s', 'subscriptionpro' ), $site_name ), 'F1', 9, [ 0.42, 0.49, 0.60 ] );
        $content   .= $this->pdf_text_right( $page_height, $page_width - $margin, $footer_top + 18, sprintf( __( 'Generated on %s', 'subscriptionpro' ), $this->format_pdf_date( current_time( 'mysql' ) ) ), 'F1', 9, [ 0.42, 0.49, 0.60 ] );

        return $this->assemble_simple_pdf( $content );
    }

    private function get_invoice_tax_profile( int $user_id ): array {
        if ( $user_id <= 0 ) {
            return [];
        }

        $class = '\SubscriptionPro\modules\tax_engine\db\CustomerTaxInfoTable';

        if ( ! class_exists( $class ) ) {
            return [];
        }

        $table = new $class();
        $rows  = method_exists( $table, 'find_where' ) ? $table->find_where( [ 'user_id' => $user_id ], 1, 0 ) : [];

        return is_array( $rows[0] ?? null ) ? $rows[0] : [];
    }

    private function assemble_simple_pdf( string $content ): string {
        $objects   = [];
        $objects[] = '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj';
        $objects[] = '2 0 obj << /Type /Pages /Count 1 /Kids [3 0 R] >> endobj';
        $objects[] = '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >> endobj';
        $objects[] = '4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj';
        $objects[] = '5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >> endobj';
        $objects[] = '6 0 obj << /Length ' . strlen( $content ) . " >> stream\n" . $content . "\nendstream endobj";

        $pdf     = "%PDF-1.4\n";
        $offsets = [ 0 ];

        foreach ( $objects as $object ) {
            $offsets[] = strlen( $pdf );
            $pdf      .= $object . "\n";
        }

        $xref_offset = strlen( $pdf );
        $pdf        .= "xref\n";
        $pdf        .= '0 ' . ( count( $objects ) + 1 ) . "\n";
        $pdf        .= "0000000000 65535 f \n";

        for ( $i = 1; $i <= count( $objects ); $i++ ) {
            $pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
        }

        $pdf .= 'trailer << /Size ' . ( count( $objects ) + 1 ) . ' /Root 1 0 R >>' . "\n";
        $pdf .= "startxref\n";
        $pdf .= $xref_offset . "\n";
        $pdf .= '%%EOF';

        return $pdf;
    }

    private function pdf_fill_rect( float $page_height, float $x, float $top, float $width, float $height, array $rgb ): string {
        return sprintf(
            "q %.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f Q\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x,
            $page_height - $top - $height,
            $width,
            $height
        );
    }

    private function pdf_stroke_rect( float $page_height, float $x, float $top, float $width, float $height, array $rgb, float $line_width = 1 ): string {
        return sprintf(
            "q %.2F w %.3F %.3F %.3F RG %.2F %.2F %.2F %.2F re S Q\n",
            $line_width,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x,
            $page_height - $top - $height,
            $width,
            $height
        );
    }

    private function pdf_line( float $page_height, float $x1, float $top1, float $x2, float $top2, array $rgb, float $line_width = 1 ): string {
        return sprintf(
            "q %.2F w %.3F %.3F %.3F RG %.2F %.2F m %.2F %.2F l S Q\n",
            $line_width,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x1,
            $page_height - $top1,
            $x2,
            $page_height - $top2
        );
    }

    private function pdf_text( float $page_height, float $x, float $top, string $text, string $font = 'F1', float $size = 12, array $rgb = [ 0, 0, 0 ] ): string {
        return sprintf(
            "BT /%s %.2F Tf %.3F %.3F %.3F rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n",
            $font,
            $size,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x,
            $page_height - $top - $size,
            $this->escape_pdf_text( $text )
        );
    }

    private function pdf_text_right( float $page_height, float $right_x, float $top, string $text, string $font = 'F1', float $size = 12, array $rgb = [ 0, 0, 0 ] ): string {
        $estimated_width = $this->pdf_estimate_text_width( $text, $size, 'F2' === $font ? 0.56 : 0.52 );
        $x               = max( 20, $right_x - $estimated_width );

        return $this->pdf_text( $page_height, $x, $top, $text, $font, $size, $rgb );
    }

    private function pdf_text_center( float $page_height, float $center_x, float $top, string $text, string $font = 'F1', float $size = 12, array $rgb = [ 0, 0, 0 ] ): string {
        $estimated_width = $this->pdf_estimate_text_width( $text, $size, 'F2' === $font ? 0.56 : 0.52 );
        $x               = max( 20, $center_x - ( $estimated_width / 2 ) );

        return $this->pdf_text( $page_height, $x, $top, $text, $font, $size, $rgb );
    }

    private function pdf_text_in_cell( float $page_height, float $x, float $top, float $width, float $height, string $text, string $align = 'left', string $font = 'F1', float $size = 12, array $rgb = [ 0, 0, 0 ] ): string {
        $estimated_width = $this->pdf_estimate_text_width( $text, $size, 'F2' === $font ? 0.56 : 0.52 );
        $text_top        = $top + max( 6.0, ( $height - $size ) / 2 );

        switch ( $align ) {
            case 'center':
                $text_x = $x + max( 0.0, ( $width - $estimated_width ) / 2 );
                break;

            case 'right':
                $text_x = $x + max( 0.0, $width - $estimated_width );
                break;

            default:
                $text_x = $x;
                break;
        }

        return $this->pdf_text( $page_height, $text_x, $text_top, $text, $font, $size, $rgb );
    }

    private function pdf_wrapped_text( float $page_height, float $x, float $top, string $text, float $width, string $font, float $size, array $rgb, float $line_height, float &$last_top ): string {
        $commands = '';
        $lines    = $this->pdf_wrap_lines( $text, max( 12, (int) floor( $width / max( 5.2, $size * 0.52 ) ) ) );

        foreach ( $lines as $index => $line ) {
            $line_top   = $top + ( $index * $line_height );
            $commands  .= $this->pdf_text( $page_height, $x, $line_top, $line, $font, $size, $rgb );
            $last_top   = $line_top;
        }

        return $commands;
    }

    private function pdf_label_value_row( float $page_height, float $x, float $top, float $width, string $label, string $value, bool $emphasize = false ): string {
        $label_font  = $emphasize ? 'F2' : 'F1';
        $value_font  = 'F2';
        $label_color = $emphasize ? [ 0.10, 0.16, 0.28 ] : [ 0.35, 0.43, 0.56 ];
        $value_color = [ 0.10, 0.16, 0.28 ];
        $commands    = $this->pdf_text( $page_height, $x, $top, $label, $label_font, $emphasize ? 11 : 10, $label_color );
        $commands   .= $this->pdf_text_right( $page_height, $x + $width, $top, $value, $value_font, $emphasize ? 11 : 10, $value_color );

        return $commands;
    }

    private function pdf_meta_box_row( float $page_height, float $x, float $top, float $width, string $label, string $value ): string {
        $commands  = $this->pdf_text( $page_height, $x, $top, $label, 'F1', 10, [ 0.35, 0.43, 0.56 ] );
        $value_top = $top + 12;
        $commands .= $this->pdf_wrapped_text( $page_height, $x + 52, $value_top, $value, max( 54.0, $width - 52.0 ), 'F2', 10, [ 0.10, 0.16, 0.28 ], 11, $value_top );

        return $commands;
    }

    private function pdf_wrap_lines( string $text, int $max_chars ): array {
        $text     = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
        $wrapped  = wordwrap( $text, max( 10, $max_chars ), "\n", true );
        $lines    = array_filter( array_map( 'trim', explode( "\n", $wrapped ) ), static fn( string $line ): bool => '' !== $line );

        return [] !== $lines ? array_values( $lines ) : [ '' ];
    }

    private function pdf_estimate_text_width( string $text, float $size, float $factor = 0.52 ): float {
        return strlen( $this->normalize_pdf_text( $text ) ) * $size * $factor;
    }

    private function format_pdf_money( float $amount, string $currency ): string {
        return sprintf( '%s %s', strtoupper( $currency ), number_format( $amount, 2 ) );
    }

    private function format_pdf_number( float $number ): string {
        if ( abs( $number - round( $number ) ) < 0.000001 ) {
            return (string) (int) round( $number );
        }

        return number_format( $number, 2 );
    }

    private function format_pdf_date( string $date ): string {
        $timestamp = strtotime( $date );

        if ( false === $timestamp ) {
            return $date;
        }

        return gmdate( 'M j, Y', $timestamp );
    }

    private function escape_pdf_text( string $text ): string {
        $normalized = $this->normalize_pdf_text( $text );

        return str_replace( [ '\\', '(', ')' ], [ '\\\\', '\\(', '\\)' ], $normalized );
    }

    private function normalize_pdf_text( string $text ): string {
        $text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );

        if ( function_exists( 'iconv' ) ) {
            $converted = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text );

            if ( false !== $converted ) {
                $text = $converted;
            }
        }

        return $text;
    }

    public function contribute_to_dashboard( array $module, DashboardRegistry $registry, $plugin ): void {
        unset( $module, $plugin );

        $plans_table         = new PlansTable();
        $subscriptions_table = new SubscriptionsTable();
        $invoices_table      = new InvoicesTable();

        $plan_count          = $plans_table->count();
        $active_subscribers  = $subscriptions_table->count( [ 'status' => 'active' ] );
        $trialing_count      = $subscriptions_table->count( [ 'status' => 'trialing' ] );
        $past_due_count      = $subscriptions_table->count( [ 'status' => 'past_due' ] );
        $open_invoice_count  = $invoices_table->count( [ 'status' => 'open' ] );
        $paid_invoice_count  = $invoices_table->count( [ 'status' => 'paid' ] );
        $recent_invoices     = $invoices_table->find_where( [], 8, 0 );
        $recognized_revenue  = 0.0;
        $currency            = (string) $this->plugin->settings->get_option( 'billing_currency', 'USD' );

        foreach ( $recent_invoices as $invoice ) {
            if ( 'paid' === ( $invoice['status'] ?? '' ) ) {
                $recognized_revenue += (float) ( $invoice['total'] ?? 0 );
            }
        }

        do_action(
            'subscriptionpro_dashboard_register_stat',
            [
                'id'       => 'billing-active-subscribers',
                'title'    => __( 'Live Subscribers', 'subscriptionpro' ),
                'value'    => $active_subscribers,
                'format'   => 'number',
                'icon'     => 'fa-solid fa-users',
                'class'    => $active_subscribers > 0 ? 'success' : 'info',
                'priority' => 10,
                'span'     => 3,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_stat',
            [
                'id'       => 'billing-open-invoices',
                'title'    => __( 'Open Invoices', 'subscriptionpro' ),
                'value'    => $open_invoice_count,
                'format'   => 'number',
                'icon'     => 'fa-solid fa-file-invoice-dollar',
                'class'    => $open_invoice_count > 0 ? 'warning' : 'success',
                'priority' => 11,
                'span'     => 3,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_status',
            [
                'id'       => 'billing-collection-health',
                'text'     => __( 'Billing Collection Health', 'subscriptionpro' ),
                'detail'   => sprintf(
                    /* translators: 1: trial count, 2: past due count */
                    __( '%1$d trialing, %2$d past due', 'subscriptionpro' ),
                    $trialing_count,
                    $past_due_count
                ),
                'icon'     => 'fa-solid fa-sack-dollar',
                'badge'    => [
                    'text'       => $past_due_count > 0 ? __( 'Needs Attention', 'subscriptionpro' ) : __( 'Healthy', 'subscriptionpro' ),
                    'badge_type' => $past_due_count > 0 ? 'warning' : 'success',
                ],
                'priority' => 5,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_coverage',
            [
                'id'       => 'billing-paid-invoices',
                'title'    => __( 'Invoice Resolution', 'subscriptionpro' ),
                'value'    => $paid_invoice_count,
                'max'      => max( 1, $paid_invoice_count + $open_invoice_count ),
                'status'   => $open_invoice_count > 0 ? 'warning' : 'success',
                'label'    => sprintf(
                    /* translators: 1: paid invoice count, 2: open invoice count */
                    __( '%1$d paid, %2$d still open', 'subscriptionpro' ),
                    $paid_invoice_count,
                    $open_invoice_count
                ),
                'priority' => 5,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_tile',
            [
                'title'    => __( 'Billing Control', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-sack-dollar',
                'content'  => __( 'Manage plans, subscriptions, invoices, and gateway readiness.', 'subscriptionpro' ),
                'footer'   => [
                    'label' => __( 'Open Billing', 'subscriptionpro' ),
                    'url'   => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=billing-dashboard' ),
                ],
                'priority' => 8,
            ]
        );

        $registry->add_extra_card(
            [
                'span'      => 6,
                'priority'  => 10,
                'component' => [
                    'type'  => 'card',
                    'title' => __( 'Billing Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-line',
                    'data'  => [
                        [
                            'type'    => 'list',
                            'items'   => [
                                [
                                    'title'       => __( 'Plans Published', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d plans are currently available.', 'subscriptionpro' ), $plan_count ),
                                    'icon'        => 'fa-solid fa-cubes-stacked',
                                ],
                                [
                                    'title'       => __( 'Recent Revenue', 'subscriptionpro' ),
                                    'description' => sprintf(
                                        /* translators: 1: currency code, 2: revenue amount */
                                        __( 'Recent paid invoices total %1$s %2$s.', 'subscriptionpro' ),
                                        $currency,
                                        number_format_i18n( $recognized_revenue, 2 )
                                    ),
                                    'icon'        => 'fa-solid fa-coins',
                                ],
                                [
                                    'title'       => __( 'Trial Pipeline', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d subscriptions are still in trial.', 'subscriptionpro' ), $trialing_count ),
                                    'icon'        => 'fa-solid fa-hourglass-half',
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

        if ( 0 === $plan_count ) {
            do_action(
                'subscriptionpro_dashboard_register_recommendation',
                [
                    'title'        => __( 'Create Your First Plan', 'subscriptionpro' ),
                    'description'  => __( 'Billing Core is active, but there are no plans yet. Add at least one plan before publishing checkout or pricing pages.', 'subscriptionpro' ),
                    'priority'     => 'high',
                    'action'       => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=plans' ),
                    'action_label' => __( 'Open Plans', 'subscriptionpro' ),
                ]
            );
        }
    }

    public static function get_settings_schema(): array {
        return [
            'billing_gateway_manual_enabled'   => [ 'type' => 'bool',   'default' => true ],
            'billing_gateway_stripe_enabled'   => [ 'type' => 'bool',   'default' => false ],
            'billing_gateway_paypal_enabled'   => [ 'type' => 'bool',   'default' => false ],
            'billing_gateway_paddle_enabled'   => [ 'type' => 'bool',   'default' => false ],
            'billing_gateway_razorpay_enabled' => [ 'type' => 'bool',   'default' => false ],
            'billing_gateway_mollie_enabled'   => [ 'type' => 'bool',   'default' => false ],
            'billing_currency'                 => [ 'type' => 'string', 'default' => 'USD' ],
            'billing_invoice_prefix'           => [ 'type' => 'string', 'default' => 'INV' ],
            'billing_pdf_enabled'              => [ 'type' => 'bool',   'default' => true ],
            'billing_tax_enabled'              => [ 'type' => 'bool',   'default' => false ],
            'billing_dunning_schedule'         => [ 'type' => 'string', 'default' => '3,7,14,21' ],
        ];
    }

}
