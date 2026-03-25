<?php
/**
 * Affiliate payouts page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\affiliate_system\db\AffiliatePayoutsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliatesTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PayoutsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode = $this->is_soft_gated_module_preview( 'affiliate_system' );
        $affiliates   = $preview_mode ? [] : ( new AffiliatesTable() )->find_where( [], 200, 0 );
        $payouts      = $preview_mode ? [] : ( new AffiliatePayoutsTable() )->find_where( [], 200, 0 );
        $rows         = [];
        $options      = [];

        if ( $preview_mode ) {
            $options = [
                [ 'value' => '1', 'label' => __( 'startergrowth (Unpaid: $420.00)', 'subscriptionpro' ) ],
                [ 'value' => '2', 'label' => __( 'agencylabs (Unpaid: $305.50)', 'subscriptionpro' ) ],
            ];
            $rows = [
                [
                    'affiliate' => 'A-104',
                    'amount'    => '$420.00',
                    'status'    => __( 'Paid', 'subscriptionpro' ),
                    'reference' => 'BANK-REF-2039',
                    'processed' => '2026-03-12 11:05',
                ],
                [
                    'affiliate' => 'A-118',
                    'amount'    => '$305.50',
                    'status'    => __( 'Pending', 'subscriptionpro' ),
                    'reference' => '—',
                    'processed' => __( 'Pending', 'subscriptionpro' ),
                ],
            ];
        }

        foreach ( $affiliates as $affiliate ) {
            if ( (float) ( $affiliate['total_unpaid'] ?? 0 ) > 0 ) {
                $options[] = [
                    'value' => (string) (int) $affiliate['id'],
                    'label' => sprintf(
                        /* translators: 1: referral code, 2: unpaid amount */
                        __( '%1$s (Unpaid: $%2$s)', 'subscriptionpro' ),
                        (string) $affiliate['referral_code'],
                        number_format_i18n( (float) $affiliate['total_unpaid'], 2 )
                    ),
                ];
            }
        }

        foreach ( $payouts as $payout ) {
            $rows[] = [
                'affiliate' => esc_html( (string) (int) $payout['affiliate_id'] ),
                'amount'    => esc_html( '$' . number_format_i18n( (float) ( $payout['amount'] ?? 0 ), 2 ) ),
                'status'    => esc_html( ucfirst( (string) ( $payout['status'] ?? 'pending' ) ) ),
                'reference' => esc_html( (string) ( $payout['payment_reference'] ?: '—' ) ),
                'processed' => esc_html( ! empty( $payout['processed_at'] ) ? (string) $payout['processed_at'] : __( 'Pending', 'subscriptionpro' ) ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-affiliate-payouts',
            'page_slug' => 'affiliate-payouts',
            'class'     => 'subscriptionpro-affiliate-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Affiliate Payouts', 'subscriptionpro' ),
                'subtitle' => __( 'Select affiliates with unpaid balances, process payout batches, and review the complete payout history for your partner program.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-wallet',
                'actions'  => $preview_mode ? [] : [
                    $this->create_url_button(
                        __( 'Export CSV', 'subscriptionpro' ),
                        wp_nonce_url(
                            add_query_arg(
                                [
                                    'page'                           => 'subscriptionpro-dashboard',
                                    'ug_page'                        => 'affiliate-payouts',
                                    'subscriptionpro_affiliate_export' => 'csv',
                                ],
                                admin_url( 'admin.php' )
                            ),
                            'subscriptionpro_affiliate_export'
                        ),
                        'secondary',
                        'fa-solid fa-file-csv'
                    ),
                ],
            ],
            'data'      => array_values(
                array_filter(
                    [
                        $preview_mode ? [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                            'message'    => __( 'This payouts area is showing sample payout batches. Upgrade your license to unlock live affiliate payout processing and exports.', 'subscriptionpro' ),
                        ] : null,
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'processor' => [
                            'title' => __( 'Process Payouts', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-money-check-dollar',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Payout Batch', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-layer-group',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Batch Details', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-wallet',
                                            'data'  => [
                                                [ 'type' => 'select', 'name' => 'affiliate_ids', 'label' => __( 'Affiliates With Unpaid Balance', 'subscriptionpro' ), 'value' => [], 'options' => $options, 'multiple' => true, 'size' => max( 4, min( 8, count( $options ) ) ) ],
                                                [ 'type' => 'text', 'name' => 'payment_reference', 'label' => __( 'Payment Reference', 'subscriptionpro' ), 'value' => '', 'description' => __( 'Store the bank transfer ID, gateway transaction ID, or other payout reference for later audits.', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'history' => [
                            'title' => __( 'History', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Processed Payouts', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-clock-rotate-left',
                                    'data'  => [
                                        [
                                            'type'       => 'data-table',
                                            'id'         => 'subscriptionpro-affiliate-payouts-table',
                                            'columns'    => [
                                                'affiliate' => [ 'title' => __( 'Affiliate ID', 'subscriptionpro' ) ],
                                                'amount'    => [ 'title' => __( 'Amount', 'subscriptionpro' ) ],
                                                'status'    => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'reference' => [ 'title' => __( 'Reference', 'subscriptionpro' ) ],
                                                'processed' => [ 'title' => __( 'Processed At', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $rows,
                                            'searchable' => false,
                                            'pagination' => [ 'enabled' => false ],
                                            'empty_state'=> [ 'title' => __( 'No payout batches have been created yet.', 'subscriptionpro' ) ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                    ]
                )
            ),
            'form'      => [
                'enable' => ! $preview_mode,
                'id'     => 'subscriptionpro-affiliate-payout-form',
                'ajax'   => ! $preview_mode,
                'action' => 'subscriptionpro_process_affiliate_payouts',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Process Payout Batch', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-paper-plane',
                ],
            ],
        ];
    }
}
