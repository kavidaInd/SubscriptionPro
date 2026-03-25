<?php
/**
 * Affiliate referrals page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\affiliate_system\db\AffiliateReferralsTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReferralsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode = $this->is_soft_gated_module_preview( 'affiliate_system' );
        $referrals    = $preview_mode ? [] : ( new AffiliateReferralsTable() )->find_where( [], 500, 0 );
        $rows         = [];

        if ( $preview_mode ) {
            $rows = [
                [
                    'affiliate'    => 'A-104',
                    'invoice'      => 'INV-24018',
                    'subscription' => 'SUB-1008',
                    'amount'       => '$120.00',
                    'status'       => [ 'content' => __( 'Approved', 'subscriptionpro' ), 'class' => 'success' ],
                    'created'      => '2026-03-04 10:20',
                    'actions'      => '—',
                ],
                [
                    'affiliate'    => 'A-118',
                    'invoice'      => 'INV-24031',
                    'subscription' => 'SUB-1022',
                    'amount'       => '$84.00',
                    'status'       => [ 'content' => __( 'Pending', 'subscriptionpro' ), 'class' => 'warning' ],
                    'created'      => '2026-03-07 08:10',
                    'actions'      => '—',
                ],
                [
                    'affiliate'    => 'A-127',
                    'invoice'      => 'INV-24056',
                    'subscription' => 'SUB-1041',
                    'amount'       => '$140.00',
                    'status'       => [ 'content' => __( 'Paid', 'subscriptionpro' ), 'class' => 'success' ],
                    'created'      => '2026-03-11 17:42',
                    'actions'      => '—',
                ],
            ];
        }

        foreach ( $referrals as $referral ) {
            $rows[] = [
                'affiliate'   => esc_html( (string) (int) $referral['affiliate_id'] ),
                'invoice'     => esc_html( (string) (int) $referral['invoice_id'] ),
                'subscription'=> esc_html( (string) (int) $referral['subscription_id'] ),
                'amount'      => esc_html( '$' . number_format_i18n( (float) ( $referral['commission_amount'] ?? 0 ), 2 ) ),
                'status'      => [
                    'content' => esc_html( ucfirst( (string) ( $referral['status'] ?? 'pending' ) ) ),
                    'class'   => in_array( (string) ( $referral['status'] ?? '' ), [ 'approved', 'paid' ], true ) ? 'success' : 'warning',
                ],
                'created'     => esc_html( (string) ( $referral['created_at'] ?? '' ) ),
                'actions'     => 'pending' === (string) ( $referral['status'] ?? '' )
                    ? $this->row_actions(
                        [
                            $this->create_ajax_button(
                                __( 'Approve', 'subscriptionpro' ),
                                'subscriptionpro_approve_affiliate_referral',
                                [ 'referral_id' => (int) $referral['id'] ],
                                'secondary',
                                'fa-solid fa-circle-check'
                            ),
                        ]
                    )
                    : '—',
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-affiliate-referrals',
            'page_slug' => 'affiliate-referrals',
            'class'     => 'subscriptionpro-affiliate-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Affiliate Referrals', 'subscriptionpro' ),
                'subtitle' => __( 'Inspect every commission record, review the pending queue, and promote mature referrals into the approved state when needed.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-arrow-trend-up',
            ],
            'data'      => array_values(
                array_filter(
                    [
                        $preview_mode ? [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                            'message'    => __( 'This referrals queue is showing sample commission records. Upgrade your license to unlock live affiliate referrals.', 'subscriptionpro' ),
                        ] : null,
                [
                    'type'  => 'section',
                    'title' => __( 'Referral Queue', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-table-list',
                    'data'  => [
                        [
                            'type'       => 'data-table',
                            'id'         => 'subscriptionpro-affiliate-referrals-table',
                            'columns'    => [
                                'affiliate'    => [ 'title' => __( 'Affiliate ID', 'subscriptionpro' ) ],
                                'invoice'      => [ 'title' => __( 'Invoice ID', 'subscriptionpro' ) ],
                                'subscription' => [ 'title' => __( 'Subscription ID', 'subscriptionpro' ) ],
                                'amount'       => [ 'title' => __( 'Commission', 'subscriptionpro' ) ],
                                'status'       => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                'created'      => [ 'title' => __( 'Created', 'subscriptionpro' ) ],
                                'actions'      => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                            ],
                            'data'       => $rows,
                            'searchable' => false,
                            'pagination' => [ 'enabled' => false ],
                            'empty_state'=> [ 'title' => __( 'No referral commissions have been created yet.', 'subscriptionpro' ) ],
                        ],
                    ],
                ],
                    ]
                )
            ),
        ];
    }
}
