<?php
/**
 * Tax dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\tax_engine\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\tax_engine\db\TaxRatesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TaxDashboardPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $rates_table    = new TaxRatesTable();
        $invoices_table = new InvoicesTable();
        $rates          = $rates_table->find_where( [], 500, 0 );
        $invoices       = $invoices_table->find_where( [], 500, 0 );
        $active_rates   = array_filter( $rates, static fn( array $rate ): bool => ! empty( $rate['is_active'] ) );
        $tax_collected  = 0.0;
        $invoices_taxed = 0;
        $country_counts = [];

        foreach ( $invoices as $invoice ) {
            $tax_amount = (float) ( $invoice['tax_amount'] ?? 0 );

            if ( $tax_amount <= 0 ) {
                continue;
            }

            $tax_collected += $tax_amount;
            $invoices_taxed++;

            $metadata = is_array( $invoice['metadata'] ?? null ) ? $invoice['metadata'] : [];
            $country  = strtoupper( (string) ( $metadata['tax_context']['country_code'] ?? '' ) );

            if ( '' !== $country ) {
                $country_counts[ $country ] = (int) ( $country_counts[ $country ] ?? 0 ) + 1;
            }
        }

        arsort( $country_counts );
        $top_country = (string) key( $country_counts );
        $recent_rate_rows = [];

        foreach ( array_slice( $rates, 0, 8 ) as $rate ) {
            $recent_rate_rows[] = [
                'country'  => esc_html( (string) $rate['country_code'] . ( ! empty( $rate['state_code'] ) ? ' / ' . (string) $rate['state_code'] : '' ) ),
                'name'     => esc_html( (string) $rate['tax_name'] ),
                'rate'     => esc_html( number_format_i18n( (float) $rate['tax_rate'], 2 ) . '%' ),
                'status'   => [
                    'content' => ! empty( $rate['is_active'] ) ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ),
                    'class'   => ! empty( $rate['is_active'] ) ? 'success' : 'warning',
                ],
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-tax-dashboard',
            'page_slug' => 'tax-dashboard',
            'class'     => 'subscriptionpro-tax-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Tax Engine', 'subscriptionpro' ),
                'subtitle' => __( 'Manage regional tax rates, validate VAT IDs, and monitor collected tax across your billing activity from one place.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-calculator',
                'actions'  => [
                    $this->create_url_button( __( 'Manage Rates', 'subscriptionpro' ), $this->get_page_url( 'tax-rates' ), 'secondary', 'fa-solid fa-percent' ),
                    $this->create_url_button( __( 'View Reports', 'subscriptionpro' ), $this->get_page_url( 'tax-report' ), 'secondary', 'fa-solid fa-file-invoice' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Tax Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-gauge-high',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Configured Rates', 'subscriptionpro' ), 'value' => (string) count( $rates ), 'icon' => 'fa-solid fa-percent' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active Rates', 'subscriptionpro' ), 'value' => (string) count( $active_rates ), 'icon' => 'fa-solid fa-circle-check' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Taxed Invoices', 'subscriptionpro' ), 'value' => (string) $invoices_taxed, 'icon' => 'fa-solid fa-file-invoice-dollar' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Tax Collected', 'subscriptionpro' ), 'value' => '$' . number_format_i18n( $tax_collected, 2 ), 'icon' => 'fa-solid fa-sack-dollar' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'    => 'grid',
                    'columns' => 12,
                    'gap'     => '16px',
                    'items'   => [
                        [
                            'span'      => 8,
                            'component' => [
                                'type'  => 'section',
                                'title' => __( 'Recent Tax Rates', 'subscriptionpro' ),
                                'icon'  => 'fa-solid fa-table-list',
                                'data'  => [
                                    [
                                        'type'       => 'data-table',
                                        'id'         => 'subscriptionpro-tax-dashboard-rates',
                                        'columns'    => [
                                            'country' => [ 'title' => __( 'Region', 'subscriptionpro' ) ],
                                            'name'    => [ 'title' => __( 'Tax Name', 'subscriptionpro' ) ],
                                            'rate'    => [ 'title' => __( 'Rate', 'subscriptionpro' ) ],
                                            'status'  => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                        ],
                                        'data'       => $recent_rate_rows,
                                        'searchable' => false,
                                        'pagination' => [ 'enabled' => false ],
                                        'empty_state'=> [ 'title' => __( 'No tax rates have been configured yet.', 'subscriptionpro' ) ],
                                    ],
                                ],
                            ],
                        ],
                        [
                            'span'      => 4,
                            'component' => [
                                'type'  => 'section',
                                'title' => __( 'Operational Notes', 'subscriptionpro' ),
                                'icon'  => 'fa-solid fa-circle-info',
                                'data'  => [
                                    [
                                        'type'       => 'alert-box',
                                        'alert_type' => 'info',
                                        'title'      => __( 'Top Tax Region', 'subscriptionpro' ),
                                        'message'    => '' !== $top_country
                                            ? sprintf(
                                                /* translators: %s: country code */
                                                __( 'Most taxed invoices currently resolve to %s.', 'subscriptionpro' ),
                                                $top_country
                                            )
                                            : __( 'No taxed invoices have been recorded yet.', 'subscriptionpro' ),
                                    ],
                                    [
                                        'type'  => 'list',
                                        'items' => [
                                            __( 'Use the Rates page to maintain country and state-level rules.', 'subscriptionpro' ),
                                            __( 'Import Standard EU VAT Rates to seed the 27 member-state defaults quickly.', 'subscriptionpro' ),
                                            __( 'Tax reports are built from invoice tax metadata, so they become richer as billing activity grows.', 'subscriptionpro' ),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
