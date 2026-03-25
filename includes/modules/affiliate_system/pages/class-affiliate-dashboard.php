<?php
/**
 * Affiliate dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\affiliate_system\db\AffiliateClicksTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliateReferralsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliatesTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliateDashboard extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode = $this->is_soft_gated_module_preview( 'affiliate_system' );
        $affiliates = $preview_mode ? [] : ( new AffiliatesTable() )->find_where( [], 200, 0 );
        $clicks     = $preview_mode ? [] : ( new AffiliateClicksTable() )->find_where( [], 500, 0 );
        $referrals  = $preview_mode ? [] : ( new AffiliateReferralsTable() )->find_where( [], 500, 0 );

        $active_affiliates = 0;
        $pending_affiliates = 0;
        $total_paid        = 0.0;
        $approved_count    = 0;
        $top_rows          = [];

        if ( $preview_mode ) {
            $active_affiliates  = 18;
            $pending_affiliates = 4;
            $total_paid         = 8420.50;
            $approved_count     = 36;
            $top_rows           = [
                [ 'partner' => 'PARTNER10', 'status' => [ 'content' => __( 'Active', 'subscriptionpro' ), 'class' => 'success' ], 'referrals' => '18', 'unpaid' => '$540.00', 'paid' => '$3,250.00', '_paid_sort' => 3250 ],
                [ 'partner' => 'CREATORLAB', 'status' => [ 'content' => __( 'Active', 'subscriptionpro' ), 'class' => 'success' ], 'referrals' => '12', 'unpaid' => '$220.00', 'paid' => '$2,180.50', '_paid_sort' => 2180.5 ],
                [ 'partner' => 'AGENCYHQ', 'status' => [ 'content' => __( 'Pending', 'subscriptionpro' ), 'class' => 'warning' ], 'referrals' => '6', 'unpaid' => '$95.00', 'paid' => '$890.00', '_paid_sort' => 890 ],
            ];
            $clicks    = array_fill( 0, 1280, [] );
            $referrals = array_fill( 0, 74, [] );
        } else {
            foreach ( $affiliates as $affiliate ) {
                if ( 'active' === (string) ( $affiliate['status'] ?? '' ) ) {
                    $active_affiliates++;
                } else {
                    $pending_affiliates++;
                }

                $total_paid += (float) ( $affiliate['total_paid'] ?? 0 );

                $affiliate_referrals = array_filter(
                    $referrals,
                    static fn( array $row ): bool => (int) ( $row['affiliate_id'] ?? 0 ) === (int) $affiliate['id']
                );

                $top_rows[] = [
                    'partner'     => esc_html( (string) $affiliate['referral_code'] ),
                    'status'      => [
                        'content' => esc_html( ucfirst( (string) ( $affiliate['status'] ?? 'pending' ) ) ),
                        'class'   => 'active' === (string) ( $affiliate['status'] ?? '' ) ? 'success' : 'warning',
                    ],
                    'referrals'   => esc_html( (string) count( $affiliate_referrals ) ),
                    'unpaid'      => esc_html( '$' . number_format_i18n( (float) ( $affiliate['total_unpaid'] ?? 0 ), 2 ) ),
                    'paid'        => esc_html( '$' . number_format_i18n( (float) ( $affiliate['total_paid'] ?? 0 ), 2 ) ),
                    '_paid_sort'  => (float) ( $affiliate['total_paid'] ?? 0 ),
                ];
            }
        }

        usort(
            $top_rows,
            static fn( array $left, array $right ): int => ( $right['_paid_sort'] ?? 0 ) <=> ( $left['_paid_sort'] ?? 0 )
        );

        if ( ! $preview_mode ) {
            foreach ( $referrals as $referral ) {
                if ( in_array( (string) ( $referral['status'] ?? '' ), [ 'approved', 'paid' ], true ) ) {
                    $approved_count++;
                }
            }
        }

        $conversion_rate = count( $clicks ) > 0 ? round( count( $referrals ) / count( $clicks ) * 100, 2 ) : 0;
        $funnel_labels    = [ __( 'Clicks', 'subscriptionpro' ), __( 'Referrals', 'subscriptionpro' ), __( 'Approved', 'subscriptionpro' ) ];
        $funnel_values    = [ count( $clicks ), count( $referrals ), $approved_count ];

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-affiliate-dashboard',
            'page_slug' => 'affiliate-dashboard',
            'class'     => 'subscriptionpro-affiliate-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Affiliate System', 'subscriptionpro' ),
                'subtitle' => __( 'Track partner recruitment, referral conversion, unpaid balances, and payout throughput from a single commerce workspace.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-handshake-angle',
                'actions'  => [
                    $this->create_url_button( __( 'Partner Settings', 'subscriptionpro' ), $this->get_page_url( 'affiliate-settings' ), 'secondary', 'fa-solid fa-sliders' ),
                ],
            ],
            'data'      => $this->prepend_soft_gated_module_notice(
                'affiliate_system',
                __( 'Affiliate System', 'subscriptionpro' ),
                [
                    $preview_mode ? [
                        'type'       => 'alert-box',
                        'alert_type' => 'info',
                        'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                        'message'    => __( 'This affiliate dashboard is showing example program data only. Activate Pro to unlock live partners, clicks, referrals, and payout reporting.', 'subscriptionpro' ),
                    ] : null,
                    [
                    'type'  => 'section',
                    'title' => __( 'Affiliate Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Total Affiliates', 'subscriptionpro' ), 'value' => count( $affiliates ), 'icon' => 'fa-solid fa-users', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active Affiliates', 'subscriptionpro' ), 'value' => $active_affiliates, 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Total Commissions Paid', 'subscriptionpro' ), 'value' => '$' . number_format_i18n( $total_paid, 2 ), 'icon' => 'fa-solid fa-wallet', 'class' => 'secondary' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Conversion Rate', 'subscriptionpro' ), 'value' => $conversion_rate . '%', 'icon' => 'fa-solid fa-arrow-trend-up', 'class' => 'warning' ] ],
                                [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Recorded Clicks', 'subscriptionpro' ), 'value' => count( $clicks ), 'icon' => 'fa-solid fa-link', 'class' => 'info' ] ],
                                [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Approved Referrals', 'subscriptionpro' ), 'value' => $approved_count, 'icon' => 'fa-solid fa-badge-dollar', 'class' => 'success' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Affiliate Visuals', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-pie',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Affiliate Status Mix', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-pie',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'doughnut',
                                                'height'     => '260px',
                                                'labels'     => [
                                                    __( 'Active', 'subscriptionpro' ),
                                                    __( 'Pending', 'subscriptionpro' ),
                                                ],
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Affiliates', 'subscriptionpro' ),
                                                        'data'            => [ $active_affiliates, $pending_affiliates ],
                                                        'backgroundColor' => [ '#20a464', '#f59e0b' ],
                                                        'borderWidth'     => 0,
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Referral Funnel', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-column',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'bar',
                                                'height'     => '260px',
                                                'labels'     => $funnel_labels,
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Volume', 'subscriptionpro' ),
                                                        'data'            => $funnel_values,
                                                        'backgroundColor' => [ '#1f7ae0', '#20a464', '#0f8f55' ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Top Partners', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-ranking-star',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 8,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Affiliate Leaderboard', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-trophy',
                                        'data'  => [
                                            [
                                                'type'       => 'data-table',
                                                'id'         => 'subscriptionpro-affiliate-dashboard-top',
                                                'columns'    => [
                                                    'partner'   => [ 'title' => __( 'Partner', 'subscriptionpro' ) ],
                                                    'status'    => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                    'referrals' => [ 'title' => __( 'Referrals', 'subscriptionpro' ) ],
                                                    'unpaid'    => [ 'title' => __( 'Unpaid', 'subscriptionpro' ) ],
                                                    'paid'      => [ 'title' => __( 'Paid', 'subscriptionpro' ) ],
                                                ],
                                                'data'       => array_slice( $top_rows, 0, 10 ),
                                                'searchable' => false,
                                                'pagination' => [ 'enabled' => false ],
                                                'empty_state'=> [ 'title' => __( 'No affiliate partners exist yet.', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Program Notes', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-compass',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Affiliate cookies are set when a valid `?ref=` code is visited on the site.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Referral commissions are created only after an invoice is marked as paid by billing.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Pending referrals can auto-mature during the daily cron cycle based on the hold period.', 'subscriptionpro' ) ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    ],
                ]
            ),
        ];
    }
}
