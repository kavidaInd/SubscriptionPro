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

        $referrals = ( new AffiliateReferralsTable() )->find_where( [], 500, 0 );
        $rows      = [];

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
            'data'      => [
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
            ],
        ];
    }
}
