<?php
/**
 * Affiliate payout manager.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\affiliate_system\db\AffiliatePayoutsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliateReferralsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliatesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliatePayoutManager {

    private Plugin $plugin;

    private AffiliatesTable $affiliates_table;

    private AffiliateReferralsTable $referrals_table;

    private AffiliatePayoutsTable $payouts_table;

    public function __construct( Plugin $plugin ) {
        $this->plugin           = $plugin;
        $this->affiliates_table = new AffiliatesTable();
        $this->referrals_table  = new AffiliateReferralsTable();
        $this->payouts_table    = new AffiliatePayoutsTable();
    }

    public function create_payout_batch( array $affiliate_ids ): int {
        $last_payout_id = 0;

        foreach ( array_values( array_unique( array_filter( array_map( 'absint', $affiliate_ids ) ) ) ) as $affiliate_id ) {
            $affiliate = $this->affiliates_table->find( $affiliate_id );

            if ( ! $affiliate ) {
                continue;
            }

            $approved_referrals = $this->referrals_table->find_where(
                [
                    'affiliate_id' => $affiliate_id,
                    'status'       => 'approved',
                ],
                500,
                0
            );

            if ( empty( $approved_referrals ) ) {
                continue;
            }

            $amount       = 0.0;
            $referral_ids = [];

            foreach ( $approved_referrals as $referral ) {
                $amount += (float) $referral['commission_amount'];
                $referral_ids[] = (int) $referral['id'];
            }

            if ( $amount <= 0 ) {
                continue;
            }

            $last_payout_id = (int) $this->payouts_table->insert(
                [
                    'affiliate_id' => $affiliate_id,
                    'amount'       => $amount,
                    'currency'     => 'USD',
                    'status'       => 'paid',
                    'referral_ids' => $referral_ids,
                    'requested_at' => current_time( 'mysql' ),
                    'processed_at' => current_time( 'mysql' ),
                    'created_at'   => current_time( 'mysql' ),
                    'updated_at'   => current_time( 'mysql' ),
                ]
            );

            foreach ( $approved_referrals as $referral ) {
                $this->referrals_table->update(
                    (int) $referral['id'],
                    [
                        'status'     => 'paid',
                        'paid_at'    => current_time( 'mysql' ),
                        'updated_at' => current_time( 'mysql' ),
                    ]
                );
            }

            $this->affiliates_table->update(
                $affiliate_id,
                [
                    'total_paid'   => (float) $affiliate['total_paid'] + $amount,
                    'total_unpaid' => max( 0, (float) $affiliate['total_unpaid'] - $amount ),
                    'updated_at'   => current_time( 'mysql' ),
                ]
            );

            do_action(
                'subscriptionpro/affiliate/payout_processed',
                $last_payout_id,
                [
                    'affiliate_id' => $affiliate_id,
                    'amount'       => $amount,
                    'referral_ids' => $referral_ids,
                ]
            );
        }

        return $last_payout_id;
    }
}
