<?php
/**
 * Tax engine module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\tax_engine;

use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\tax_engine\ajax\TaxEngineAjax;
use SubscriptionPro\modules\tax_engine\pages\TaxDashboardPage;
use SubscriptionPro\modules\tax_engine\pages\TaxRatesPage;
use SubscriptionPro\modules\tax_engine\pages\TaxReportPage;
use SubscriptionPro\modules\tax_engine\schema\TaxEngineSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TaxEngineModule extends AbstractModule {

    private ?TaxCalculator $calculator = null;

    private ?VatIdValidator $vat_validator = null;

    private ?TaxDashboardPage $dashboard_page = null;

    private ?TaxRatesPage $rates_page = null;

    private ?TaxReportPage $report_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'tax_', 'tax' );
    }

    public function get_id(): string {
        return 'tax_engine';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new TaxEngineSchema() );
        }

        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'tax', 'tax_', $this->get_settings_schema() );
        }

        add_filter( 'subscriptionpro/billing/checkout_calculate_total', [ $this, 'inject_tax' ], 15, 4 );
        add_filter( 'subscriptionpro/billing/invoice_generate', [ $this, 'add_tax_line_item' ], 10, 4 );
        add_action( 'admin_init', [ $this, 'handle_admin_requests' ] );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 150, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );

        ( new TaxEngineAjax( $this->plugin ) )->register();
    }

    public function inject_tax( array $totals, array $subscription, array $payment_data, ?array $plan ): array {
        if ( empty( $this->plugin->settings->get_option( 'billing_tax_enabled', false ) ) ) {
            return $totals;
        }

        $amount  = (float) ( $totals['subtotal'] ?? 0 );
        $user_id = (int) ( $subscription['user_id'] ?? 0 );
        $plan_id = (int) ( $plan['id'] ?? $subscription['plan_id'] ?? 0 );
        $result  = $this->get_calculator()->calculate( $amount, $user_id, $plan_id );

        if ( empty( $result['tax_amount'] ) ) {
            return $totals;
        }

        $totals['tax_amount'] = (float) $result['tax_amount'];
        $totals['total']      = max(
            0,
            (float) ( $totals['subtotal'] ?? 0 )
            + (float) $totals['tax_amount']
            - (float) ( $totals['discount_amount'] ?? 0 )
            - (float) ( $totals['pending_credit'] ?? 0 )
        );

        return array_merge( $totals, $result );
    }

    public function add_tax_line_item( array $payload, array $subscription, array $payment_data, array $items ): array {
        if ( empty( $this->plugin->settings->get_option( 'billing_tax_enabled', false ) ) ) {
            return $payload;
        }

        $amount  = (float) ( $payload['subtotal'] ?? 0 );
        $user_id = (int) ( $subscription['user_id'] ?? 0 );
        $plan_id = (int) ( $subscription['plan_id'] ?? 0 );
        $tax     = $this->get_calculator()->calculate( $amount, $user_id, $plan_id );

        if ( empty( $tax['tax_amount'] ) ) {
            return $payload;
        }

        $payload['tax_amount'] = (float) $tax['tax_amount'];
        $payload['total']      = max(
            0,
            (float) ( $payload['subtotal'] ?? 0 )
            + (float) $payload['tax_amount']
            - (float) ( $payload['discount_amount'] ?? 0 )
        );

        $payload['tax_context'] = $tax;
        $payload['items']       = array_merge(
            $items,
            [
                [
                    'description' => (string) ( $tax['tax_name'] ?? __( 'Tax', 'subscriptionpro' ) ),
                    'quantity'    => 1,
                    'amount'      => (float) $tax['tax_amount'],
                    'item_type'   => 'tax',
                    'reference_type' => 'tax_rate',
                    'reference_id'   => (int) ( $tax['tax_rate_id'] ?? 0 ),
                    'metadata'    => $tax,
                ],
            ]
        );

        $metadata                = is_array( $payload['metadata'] ?? null ) ? $payload['metadata'] : [];
        $metadata['tax_context'] = $tax;
        $payload['metadata']     = $metadata;

        return $payload;
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'tax-dashboard',
                'page_title'      => __( 'Tax Dashboard', 'subscriptionpro' ),
                'menu_title'      => __( 'Tax Engine', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->dashboard_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 150,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-calculator',
            ],
            [
                'id'              => 'tax-rates',
                'page_title'      => __( 'Tax Rates', 'subscriptionpro' ),
                'menu_title'      => __( 'Rates', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->rates_page(), 'get_scheme' ],
                'parent_id'       => 'tax-dashboard',
                'priority'        => 151,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-percent',
            ],
            [
                'id'              => 'tax-report',
                'page_title'      => __( 'Tax Report', 'subscriptionpro' ),
                'menu_title'      => __( 'Reports', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->report_page(), 'get_scheme' ],
                'parent_id'       => 'tax-dashboard',
                'priority'        => 152,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-file-invoice',
            ],
        ];

        foreach ( $pages as $page ) {
            $admin->register_page( $page );
        }
    }

    public function handle_admin_requests(): void {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( ! isset( $_GET['page'], $_GET['ug_page'], $_GET['subscriptionpro_tax_export'] ) ) {
            return;
        }

        $page   = sanitize_key( wp_unslash( (string) $_GET['page'] ) );
        $ug_page= sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) );
        $format = sanitize_key( wp_unslash( (string) $_GET['subscriptionpro_tax_export'] ) );

        if ( 'subscriptionpro-dashboard' !== $page || 'tax-report' !== $ug_page || ! in_array( $format, [ 'csv', 'json' ], true ) ) {
            return;
        }

        $from    = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['from'] ) ) : gmdate( 'Y-m-01' );
        $to      = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['to'] ) ) : gmdate( 'Y-m-t' );
        $payload = $this->build_report_rows( $from, $to );

        if ( 'json' === $format ) {
            nocache_headers();
            header( 'Content-Type: application/json; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename="subscriptionpro-tax-report-' . gmdate( 'Ymd-His' ) . '.json"' );
            echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
            exit;
        }

        $lines = [ "country,tax_name,invoice_count,tax_collected" ];

        foreach ( $payload['rows'] as $row ) {
            $lines[] = implode(
                ',',
                [
                    $this->escape_csv( (string) $row['country'] ),
                    $this->escape_csv( (string) $row['tax_name'] ),
                    $this->escape_csv( (string) $row['invoice_count'] ),
                    $this->escape_csv( (string) $row['tax_collected'] ),
                ]
            );
        }

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="subscriptionpro-tax-report-' . gmdate( 'Ymd-His' ) . '.csv"' );
        echo implode( "\n", $lines );
        exit;
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'tax-dashboard', 'tax-rates', 'tax-report' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-tax-admin',
            $module_url . 'assets/css/tax-admin.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-tax-admin',
            $module_url . 'assets/js/tax-admin.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-tax-admin',
            'subscriptionproTaxAdmin',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
                'strings' => [
                    'importing' => __( 'Importing EU VAT rates...', 'subscriptionpro' ),
                ],
            ]
        );
    }

    public function get_calculator(): TaxCalculator {
        if ( null === $this->calculator ) {
            $this->calculator = new TaxCalculator( $this->plugin );
        }

        return $this->calculator;
    }

    public function get_vat_validator(): VatIdValidator {
        if ( null === $this->vat_validator ) {
            $this->vat_validator = new VatIdValidator( $this->plugin );
        }

        return $this->vat_validator;
    }

    private function dashboard_page(): TaxDashboardPage {
        if ( null === $this->dashboard_page ) {
            $this->dashboard_page = new TaxDashboardPage( $this->plugin );
        }

        return $this->dashboard_page;
    }

    private function rates_page(): TaxRatesPage {
        if ( null === $this->rates_page ) {
            $this->rates_page = new TaxRatesPage( $this->plugin );
        }

        return $this->rates_page;
    }

    private function report_page(): TaxReportPage {
        if ( null === $this->report_page ) {
            $this->report_page = new TaxReportPage( $this->plugin );
        }

        return $this->report_page;
    }

    public static function get_settings_schema(): array {
        return [
            'tax_enabled'                => [ 'type' => 'bool', 'default' => true ],
            'tax_seller_country'         => [ 'type' => 'text', 'default' => 'IN' ],
            'tax_seller_state'           => [ 'type' => 'text', 'default' => '' ],
            'tax_default_name'           => [ 'type' => 'text', 'default' => 'Sales Tax' ],
            'tax_stripe_delegate_enabled'=> [ 'type' => 'bool', 'default' => false ],
        ];
    }

    private function build_report_rows( string $from, string $to ): array {
        $from_ts = strtotime( $from . ' 00:00:00' );
        $to_ts   = strtotime( $to . ' 23:59:59' );
        $rows    = [];
        $totals  = [];
        $invoices = ( new InvoicesTable() )->find_where( [], 1000, 0 );

        foreach ( $invoices as $invoice ) {
            $invoice_date = ! empty( $invoice['paid_at'] ) ? strtotime( (string) $invoice['paid_at'] ) : strtotime( (string) ( $invoice['created_at'] ?? '' ) );
            $tax_amount   = (float) ( $invoice['tax_amount'] ?? 0 );

            if ( $invoice_date < $from_ts || $invoice_date > $to_ts || $tax_amount <= 0 ) {
                continue;
            }

            $metadata = is_array( $invoice['metadata'] ?? null ) ? $invoice['metadata'] : [];
            $context  = is_array( $metadata['tax_context'] ?? null ) ? $metadata['tax_context'] : [];
            $country  = strtoupper( (string) ( $context['country_code'] ?? 'UNKNOWN' ) );
            $tax_name = (string) ( $context['tax_name'] ?? __( 'Tax', 'subscriptionpro' ) );

            if ( ! isset( $totals[ $country ] ) ) {
                $totals[ $country ] = [
                    'country'       => $country,
                    'tax_name'      => $tax_name,
                    'invoice_count' => 0,
                    'tax_collected' => 0.0,
                ];
            }

            $totals[ $country ]['invoice_count']++;
            $totals[ $country ]['tax_collected'] += $tax_amount;
        }

        foreach ( $totals as $row ) {
            $rows[] = $row;
        }

        return [
            'from' => $from,
            'to'   => $to,
            'rows' => $rows,
        ];
    }

    private function escape_csv( string $value ): string {
        return '"' . str_replace( '"', '""', $value ) . '"';
    }
}
