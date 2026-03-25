<?php
/**
 * Billing invoices page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class InvoicesPage extends BasePage {

    private InvoicesTable $invoices;

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
        $this->invoices          = new InvoicesTable();
    }

    public function get_scheme( $context ): array {
        $status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : 'all';
        $query    = 'all' === $status ? [] : [ 'status' => $status ];
        $invoices = $this->invoices->find_where( $query, 400, 0 );
        $totals   = $this->summaries( $this->invoices->find_where( [], 400, 0 ) );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-billing-invoices',
            'page_slug' => 'invoices',
            'class'     => 'subscriptionpro-billing-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Invoices', 'subscriptionpro' ),
                'subtitle' => __( 'Review payment history, download invoice PDFs, and manage voids or refunds from the billing module.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-file-invoice-dollar',
                'actions'  => [
                    $this->create_url_button( __( 'All', 'subscriptionpro' ), $this->get_page_url( 'invoices' ), 'secondary', 'fa-solid fa-table-list' ),
                    $this->create_url_button( __( 'Paid', 'subscriptionpro' ), $this->get_page_url( 'invoices', [ 'status' => 'paid' ] ), 'secondary', 'fa-solid fa-circle-check' ),
                    $this->create_url_button( __( 'Open', 'subscriptionpro' ), $this->get_page_url( 'invoices', [ 'status' => 'open' ] ), 'secondary', 'fa-regular fa-clock' ),
                    $this->create_url_button( __( 'Refunded', 'subscriptionpro' ), $this->get_page_url( 'invoices', [ 'status' => 'refunded' ] ), 'secondary', 'fa-solid fa-rotate-left' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Invoice Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-pie',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Paid Invoices', 'subscriptionpro' ), 'value' => $totals['paid_count'], 'format' => 'number', 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Open Invoices', 'subscriptionpro' ), 'value' => $totals['open_count'], 'format' => 'number', 'icon' => 'fa-regular fa-clock', 'class' => 'warning' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Net Revenue', 'subscriptionpro' ), 'value' => round( $totals['net_revenue'], 2 ), 'format' => 'currency', 'icon' => 'fa-solid fa-money-bill-trend-up', 'class' => 'info' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'card',
                    'title' => __( 'Invoice Register', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-file-invoice-dollar',
                    'data'  => [ [
                        'type'       => 'data-table',
                        'id'         => 'subscriptionpro-billing-invoice-table',
                        'title'      => __( 'Invoice Register', 'subscriptionpro' ),
                        'columns'    => [
                            'invoice'  => [ 'title' => __( 'Invoice', 'subscriptionpro' ) ],
                            'user'     => [ 'title' => __( 'Subscriber', 'subscriptionpro' ) ],
                            'status'   => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                            'gateway'  => [ 'title' => __( 'Gateway', 'subscriptionpro' ) ],
                            'total'    => [ 'title' => __( 'Total', 'subscriptionpro' ) ],
                            'paid'     => [ 'title' => __( 'Paid / Due', 'subscriptionpro' ) ],
                            'actions'  => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                        ],
                        'data'       => $this->build_rows( $invoices ),
                        'searchable' => true,
                        'search_placeholder' => __( 'Search invoices, subscribers, gateways, or statuses…', 'subscriptionpro' ),
                        'pagination' => [ 'enabled' => count( $invoices ) > 15, 'page_size' => 15 ],
                        'empty_state'=> [
                            'title'       => __( 'No invoices match the current filter.', 'subscriptionpro' ),
                            'description' => __( 'Invoices will appear here as subscriptions are charged, renewed, refunded, or voided.', 'subscriptionpro' ),
                        ],
                    ] ],
                ],
            ],
            'form'      => [ 'enable' => false ],
        ];
    }

    private function build_rows( array $invoices ): array {
        $rows = [];

        foreach ( $invoices as $invoice ) {
            $user = get_userdata( (int) ( $invoice['user_id'] ?? 0 ) );
            $rows[] = [
                'invoice' => esc_html( (string) ( $invoice['invoice_number'] ?: '#' . (int) $invoice['id'] ) ),
                'user'    => esc_html( $user ? $user->display_name : __( 'Unknown user', 'subscriptionpro' ) ),
                'status'  => [
                    'content' => esc_html( ucfirst( (string) ( $invoice['status'] ?? 'draft' ) ) ),
                    'class'   => $this->status_class( (string) ( $invoice['status'] ?? 'draft' ) ),
                ],
                'gateway' => esc_html( ucfirst( (string) ( $invoice['gateway'] ?? 'manual' ) ) ),
                'total'   => esc_html( sprintf( '%s %s', strtoupper( (string) ( $invoice['currency'] ?? 'USD' ) ), number_format_i18n( (float) ( $invoice['total'] ?? 0 ), 2 ) ) ),
                'paid'    => esc_html( ! empty( $invoice['paid_at'] ) ? $this->format_date_time( (string) $invoice['paid_at'] ) : ( ! empty( $invoice['due_at'] ) ? $this->format_date_time( (string) $invoice['due_at'] ) : __( 'Not scheduled', 'subscriptionpro' ) ) ),
                'actions' => $this->build_actions( $invoice ),
            ];
        }

        return $rows;
    }

    private function build_actions( array $invoice ): array {
        $id      = (int) ( $invoice['id'] ?? 0 );
        $status  = (string) ( $invoice['status'] ?? '' );
        $buttons = [
            $this->create_url_button(
                __( 'PDF', 'subscriptionpro' ),
                wp_nonce_url(
                    add_query_arg(
                        [
                            'page'                               => 'subscriptionpro-dashboard',
                            'ug_page'                            => 'invoices',
                            'subscriptionpro_billing_download_pdf' => 1,
                            'invoice_id'                         => $id,
                        ],
                        admin_url( 'admin.php' )
                    ),
                    'subscriptionpro_billing_pdf_' . $id
                ),
                'secondary',
                'fa-solid fa-download'
            ),
        ];

        if ( 'paid' === $status ) {
            $buttons[] = $this->create_ajax_button( __( 'Refund', 'subscriptionpro' ), 'subscriptionpro_billing_invoice_action', [ 'invoice_id' => $id, 'billing_action' => 'refund' ], 'danger', 'fa-solid fa-rotate-left', __( 'Create a refund for this invoice?', 'subscriptionpro' ) );
        }

        if ( ! in_array( $status, [ 'void', 'refunded' ], true ) ) {
            $buttons[] = $this->create_ajax_button( __( 'Void', 'subscriptionpro' ), 'subscriptionpro_billing_invoice_action', [ 'invoice_id' => $id, 'billing_action' => 'void' ], 'secondary', 'fa-solid fa-ban', __( 'Void this invoice?', 'subscriptionpro' ) );
        }

        return $this->row_actions( $buttons );
    }

    private function summaries( array $invoices ): array {
        $summary = [
            'paid_count'  => 0,
            'open_count'  => 0,
            'net_revenue' => 0.0,
        ];

        foreach ( $invoices as $invoice ) {
            $status = (string) ( $invoice['status'] ?? '' );
            if ( 'paid' === $status ) {
                ++$summary['paid_count'];
                $summary['net_revenue'] += (float) ( $invoice['total'] ?? 0 );
            }
            if ( 'open' === $status ) {
                ++$summary['open_count'];
            }
            if ( 'refunded' === $status ) {
                $summary['net_revenue'] -= abs( (float) ( $invoice['total'] ?? 0 ) );
            }
        }

        return $summary;
    }

    private function status_class( string $status ): string {
        switch ( $status ) {
            case 'paid':
                return 'success';

            case 'open':
                return 'warning';

            case 'refunded':
                return 'danger';

            case 'void':
                return 'secondary';

            default:
                return 'info';
        }
    }
}

