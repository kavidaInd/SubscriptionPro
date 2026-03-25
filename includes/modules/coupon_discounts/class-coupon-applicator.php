<?php
/**
 * Coupon applicator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\coupon_discounts;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\coupon_discounts\db\CouponsTable;
use SubscriptionPro\modules\coupon_discounts\db\CouponUsageTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CouponApplicator {

    private Plugin $plugin;

    private InvoicesTable $invoices_table;

    private CouponsTable $coupons_table;

    private CouponUsageTable $usage_table;

    public function __construct( Plugin $plugin ) {
        $this->plugin         = $plugin;
        $this->invoices_table = new InvoicesTable();
        $this->coupons_table  = new CouponsTable();
        $this->usage_table    = new CouponUsageTable();
    }

    public function apply_to_invoice( int $invoice_id, int $coupon_id ): bool {
        $invoice = $this->invoices_table->find( $invoice_id );
        $coupon  = $this->coupons_table->find( $coupon_id );

        if ( ! $invoice || ! $coupon ) {
            return false;
        }

        $existing_usage = $this->usage_table->find_where(
            [
                'coupon_id'  => $coupon_id,
                'invoice_id' => $invoice_id,
            ],
            1,
            0
        );

        if ( ! empty( $existing_usage ) ) {
            return true;
        }

        $metadata        = is_array( $invoice['metadata'] ?? null ) ? $invoice['metadata'] : [];
        $discount_amount = isset( $metadata['coupon_discount'] ) ? (float) $metadata['coupon_discount'] : (float) ( $invoice['discount_amount'] ?? 0 );
        $discount_amount = max( 0, $discount_amount );
        $new_total       = max( 0, (float) ( $invoice['subtotal'] ?? 0 ) + (float) ( $invoice['tax_amount'] ?? 0 ) - $discount_amount );

        $this->invoices_table->update(
            $invoice_id,
            [
                'discount_amount' => $discount_amount,
                'total'           => $new_total,
                'updated_at'      => current_time( 'mysql' ),
            ]
        );

        $this->usage_table->insert(
            [
                'coupon_id'       => $coupon_id,
                'user_id'         => (int) ( $invoice['user_id'] ?? 0 ),
                'invoice_id'      => $invoice_id,
                'subscription_id' => (int) ( $invoice['subscription_id'] ?? 0 ),
                'discount_amount' => $discount_amount,
                'metadata'        => [
                    'coupon_code' => (string) ( $coupon['code'] ?? '' ),
                    'coupon_type' => (string) ( $coupon['coupon_type'] ?? '' ),
                ],
                'created_at'      => current_time( 'mysql' ),
            ]
        );

        $this->coupons_table->update(
            $coupon_id,
            [
                'usage_count' => (int) ( $coupon['usage_count'] ?? 0 ) + 1,
                'updated_at'  => current_time( 'mysql' ),
            ]
        );

        return true;
    }
}
