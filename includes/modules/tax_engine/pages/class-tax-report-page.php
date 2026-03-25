<?php
/**
 * Tax report page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\tax_engine\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TaxReportPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $from          = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['from'] ) ) : gmdate( 'Y-m-01' );
        $to            = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['to'] ) ) : gmdate( 'Y-m-t' );
        $export_csv    = $this->get_page_url( 'tax-report', [ 'from' => $from, 'to' => $to, 'subscriptionpro_tax_export' => 'csv' ] );
        $export_json   = $this->get_page_url( 'tax-report', [ 'from' => $from, 'to' => $to, 'subscriptionpro_tax_export' => 'json' ] );
        $invoices      = ( new InvoicesTable() )->find_where( [], 1000, 0 );
        $from_ts       = strtotime( $from . ' 00:00:00' );
        $to_ts         = strtotime( $to . ' 23:59:59' );
        $country_totals= [];
        $moss_totals   = [];
        $tax_total     = 0.0;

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
            $rate     = (float) ( $context['tax_rate'] ?? 0 );

            if ( ! isset( $country_totals[ $country ] ) ) {
                $country_totals[ $country ] = [
                    'country'       => $country,
                    'invoice_count' => 0,
                    'tax_collected' => 0.0,
                    'tax_name'      => $tax_name,
                    'avg_rate'      => 0.0,
                    'rate_sum'      => 0.0,
                ];
            }

            $country_totals[ $country ]['invoice_count']++;
            $country_totals[ $country ]['tax_collected'] += $tax_amount;
            $country_totals[ $country ]['rate_sum'] += $rate;
            $tax_total += $tax_amount;

            if ( $this->is_eu_country( $country ) ) {
                if ( ! isset( $moss_totals[ $country ] ) ) {
                    $moss_totals[ $country ] = [
                        'country'       => $country,
                        'tax_name'      => $tax_name,
                        'net_tax'       => 0.0,
                        'invoice_count' => 0,
                    ];
                }

                $moss_totals[ $country ]['net_tax'] += $tax_amount;
                $moss_totals[ $country ]['invoice_count']++;
            }
        }

        $country_rows = [];

        foreach ( $country_totals as $country => $data ) {
            $avg_rate = $data['invoice_count'] > 0 ? ( $data['rate_sum'] / $data['invoice_count'] ) : 0;
            $country_rows[] = [
                'country'       => esc_html( $country ),
                'tax_name'      => esc_html( (string) $data['tax_name'] ),
                'invoice_count' => esc_html( (string) (int) $data['invoice_count'] ),
                'avg_rate'      => esc_html( number_format_i18n( $avg_rate, 2 ) . '%' ),
                'tax_collected' => esc_html( '$' . number_format_i18n( (float) $data['tax_collected'], 2 ) ),
            ];
        }

        usort(
            $country_rows,
            static fn( array $left, array $right ): int => strcmp( (string) $left['country'], (string) $right['country'] )
        );

        $moss_rows = [];

        foreach ( $moss_totals as $country => $data ) {
            $moss_rows[] = [
                'country'       => esc_html( $country ),
                'tax_name'      => esc_html( (string) $data['tax_name'] ),
                'invoice_count' => esc_html( (string) (int) $data['invoice_count'] ),
                'net_tax'       => esc_html( '$' . number_format_i18n( (float) $data['net_tax'], 2 ) ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-tax-report',
            'page_slug' => 'tax-report',
            'class'     => 'subscriptionpro-tax-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Tax Report', 'subscriptionpro' ),
                'subtitle' => __( 'Review collected tax by country, inspect the current reporting window, and export the report in CSV or JSON for finance workflows.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-file-invoice',
                'actions'  => [
                    $this->create_url_button( __( 'Export CSV', 'subscriptionpro' ), $export_csv, 'secondary', 'fa-solid fa-file-csv' ),
                    $this->create_url_button( __( 'Export JSON', 'subscriptionpro' ), $export_json, 'secondary', 'fa-solid fa-code' ),
                ],
            ],
            'data'      => [
                [
                    'type'       => 'alert-box',
                    'alert_type' => 'info',
                    'title'      => __( 'Report Window', 'subscriptionpro' ),
                    'message'    => sprintf(
                        /* translators: 1: start date, 2: end date */
                        __( 'Showing tax activity from %1$s to %2$s.', 'subscriptionpro' ),
                        $from,
                        $to
                    ),
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Range Controls', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-calendar-days',
                    'data'  => [
                        [
                            'type'  => 'card',
                            'title' => __( 'Reporting Window', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-calendar-range',
                            'data'  => [
                                [
                                    'type'        => 'date-picker',
                                    'name'        => 'from',
                                    'label'       => __( 'From', 'subscriptionpro' ),
                                    'value'       => $from,
                                    'description' => __( 'Start date for the tax report window.', 'subscriptionpro' ),
                                ],
                                [
                                    'type'        => 'date-picker',
                                    'name'        => 'to',
                                    'label'       => __( 'To', 'subscriptionpro' ),
                                    'value'       => $to,
                                    'description' => __( 'End date for the tax report window.', 'subscriptionpro' ),
                                ],
                                [
                                    'type'      => 'button-group',
                                    'alignment' => 'left',
                                    'buttons'   => [
                                        [
                                            'type'         => 'submit',
                                            'text'         => __( 'Apply Range', 'subscriptionpro' ),
                                            'button_style' => 'primary',
                                            'icon'         => 'fa-solid fa-filter',
                                        ],
                                        $this->create_url_button(
                                            __( 'Reset To Current Month', 'subscriptionpro' ),
                                            $this->get_page_url(
                                                'tax-report',
                                                [
                                                    'from' => gmdate( 'Y-m-01' ),
                                                    'to'   => gmdate( 'Y-m-t' ),
                                                ]
                                            ),
                                            'secondary',
                                            'fa-solid fa-rotate-left'
                                        ),
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Revenue Tax Breakdown', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-earth-americas',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Total Tax Collected', 'subscriptionpro' ), 'value' => '$' . number_format_i18n( $tax_total, 2 ), 'icon' => 'fa-solid fa-sack-dollar' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Countries Reported', 'subscriptionpro' ), 'value' => (string) count( $country_rows ), 'icon' => 'fa-solid fa-flag' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'EU MOSS Rows', 'subscriptionpro' ), 'value' => (string) count( $moss_rows ), 'icon' => 'fa-solid fa-earth-europe' ] ],
                            ],
                        ],
                        [
                            'type'       => 'data-table',
                            'id'         => 'subscriptionpro-tax-report-country-table',
                            'columns'    => [
                                'country'       => [ 'title' => __( 'Country', 'subscriptionpro' ) ],
                                'tax_name'      => [ 'title' => __( 'Tax Name', 'subscriptionpro' ) ],
                                'invoice_count' => [ 'title' => __( 'Invoices', 'subscriptionpro' ) ],
                                'avg_rate'      => [ 'title' => __( 'Average Rate', 'subscriptionpro' ) ],
                                'tax_collected' => [ 'title' => __( 'Tax Collected', 'subscriptionpro' ) ],
                            ],
                            'data'       => $country_rows,
                            'searchable' => false,
                            'pagination' => [ 'enabled' => false ],
                            'empty_state'=> [ 'title' => __( 'No tax-bearing invoices were found in this date range.', 'subscriptionpro' ) ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'EU VAT MOSS Summary', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-earth-europe',
                    'data'  => [
                        [
                            'type'       => 'data-table',
                            'id'         => 'subscriptionpro-tax-report-moss-table',
                            'columns'    => [
                                'country'       => [ 'title' => __( 'Country', 'subscriptionpro' ) ],
                                'tax_name'      => [ 'title' => __( 'Tax Name', 'subscriptionpro' ) ],
                                'invoice_count' => [ 'title' => __( 'Invoices', 'subscriptionpro' ) ],
                                'net_tax'       => [ 'title' => __( 'Net Tax', 'subscriptionpro' ) ],
                            ],
                            'data'       => $moss_rows,
                            'searchable' => false,
                            'pagination' => [ 'enabled' => false ],
                            'empty_state'=> [ 'title' => __( 'No EU VAT activity was found in this date range.', 'subscriptionpro' ) ],
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable'     => true,
                'id'         => 'subscriptionpro-tax-report-filter-form',
                'ajax'       => false,
                'method'     => 'get',
                'action'     => $this->get_page_url( 'tax-report' ),
                'attributes' => [
                    'novalidate' => 'novalidate',
                ],
            ],
        ];
    }

    private function is_eu_country( string $country_code ): bool {
        return in_array(
            strtoupper( $country_code ),
            [ 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE' ],
            true
        );
    }
}
