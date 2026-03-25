<?php
/**
 * Affiliate commission calculator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\affiliate_system\db\AffiliateReferralsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliatesTable;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliateCommissionCalculator {

    private Plugin $plugin;

    private InvoicesTable $invoices_table;

    private SubscriptionsTable $subscriptions_table;

    private AffiliatesTable $affiliates_table;

    private AffiliateReferralsTable $referrals_table;

    public function __construct( Plugin $plugin ) {
        $this->plugin              = $plugin;
        $this->invoices_table      = new InvoicesTable();
        $this->subscriptions_table = new SubscriptionsTable();
        $this->affiliates_table    = new AffiliatesTable();
        $this->referrals_table     = new AffiliateReferralsTable();
    }

    public function process_invoice( int $invoice_id, array $invoice = [], array $subscription = [] ): void {
        $invoice = ! empty( $invoice ) ? $invoice : $this->invoices_table->find( $invoice_id );

        if ( ! $invoice || 'paid' !== (string) ( $invoice['status'] ?? '' ) ) {
            return;
        }

        $existing = $this->referrals_table->find_where(
            [
                'invoice_id' => $invoice_id,
            ],
            1,
            0
        );

        if ( ! empty( $existing ) ) {
            return;
        }

        $subscription = ! empty( $subscription ) ? $subscription : $this->subscriptions_table->find( (int) ( $invoice['subscription_id'] ?? 0 ) );

        if ( ! $subscription ) {
            return;
        }

        $affiliate_id = (int) get_user_meta( (int) $invoice['user_id'], 'plugin_affiliate_id', true );

        if ( $affiliate_id <= 0 ) {
            return;
        }

        $affiliate = $this->affiliates_table->find( $affiliate_id );

        if ( ! $affiliate || 'active' !== (string) ( $affiliate['status'] ?? '' ) ) {
            return;
        }

        $commission_type = (string) ( $affiliate['commission_type'] ?? $this->plugin->settings->get_option( 'affiliate_default_commission_type', 'percentage' ) );
        $commission_rate = (float) ( $affiliate['commission_rate'] ?? $this->plugin->settings->get_option( 'affiliate_default_commission_rate', 20 ) );
        $commission_base = max(
            0,
            round(
                (float) ( $invoice['subtotal'] ?? 0 ) - (float) ( $invoice['discount_amount'] ?? 0 ),
                6
            )
        );
        $commission_amount = $this->calculate_commission_amount( $commission_base, $commission_type, $commission_rate );

        if ( $commission_amount <= 0 ) {
            return;
        }

        $this->referrals_table->insert(
            [
                'affiliate_id'      => $affiliate_id,
                'invoice_id'        => $invoice_id,
                'subscription_id'   => (int) $subscription['id'],
                'user_id'           => (int) $invoice['user_id'],
                'commission_type'   => $commission_type,
                'commission_rate'   => $commission_rate,
                'commission_base'   => $commission_base,
                'commission_amount' => $commission_amount,
                'status'            => 'pending',
                'created_at'        => current_time( 'mysql' ),
                'updated_at'        => current_time( 'mysql' ),
            ]
        );

        $this->affiliates_table->update(
            $affiliate_id,
            [
                'total_unpaid' => (float) $affiliate['total_unpaid'] + $commission_amount,
                'updated_at'   => current_time( 'mysql' ),
            ]
        );
    }

    public function reverse_pending_commissions_for_subscription( int $subscription_id, array $subscription ): void {
        unset( $subscription );

        $referrals = $this->referrals_table->find_where(
            [
                'subscription_id' => $subscription_id,
                'status'          => 'pending',
            ],
            200,
            0
        );

        foreach ( $referrals as $referral ) {
            $affiliate = $this->affiliates_table->find( (int) $referral['affiliate_id'] );

            $this->referrals_table->update(
                (int) $referral['id'],
                [
                    'status'     => 'reversed',
                    'updated_at' => current_time( 'mysql' ),
                ]
            );

            if ( $affiliate ) {
                $this->affiliates_table->update(
                    (int) $affiliate['id'],
                    [
                        'total_unpaid' => max( 0, (float) $affiliate['total_unpaid'] - (float) $referral['commission_amount'] ),
                        'updated_at'   => current_time( 'mysql' ),
                    ]
                );
            }
        }
    }

    public function run_auto_approval(): void {
        if ( ! $this->plugin->settings->get_option( 'affiliate_auto_approve', false ) ) {
            return;
        }

        $this->approve_mature_pending_referrals();
    }

    public function approve_mature_pending_referrals(): void {
        $hold_period = max( 0, (int) $this->plugin->settings->get_option( 'affiliate_hold_period_days', 14 ) );
        $threshold   = strtotime( '-' . $hold_period . ' days', current_time( 'timestamp', true ) );
        $referrals   = $this->referrals_table->find_where(
            [
                'status' => 'pending',
            ],
            500,
            0
        );

        foreach ( $referrals as $referral ) {
            $created_at = ! empty( $referral['created_at'] ) ? strtotime( (string) $referral['created_at'] ) : false;

            if ( ! $created_at || $created_at > $threshold ) {
                continue;
            }

            $this->referrals_table->update(
                (int) $referral['id'],
                [
                    'status'      => 'approved',
                    'approved_at' => current_time( 'mysql' ),
                    'updated_at'  => current_time( 'mysql' ),
                ]
            );
        }
    }

    private function calculate_commission_amount( float $invoice_total, string $commission_type, float $commission_rate ): float {
        if ( $invoice_total <= 0 ) {
            return 0.0;
        }

        if ( 'flat' === $commission_type ) {
            return round( $commission_rate, 6 );
        }

        return round( $invoice_total * $commission_rate / 100, 6 );
    }
}
