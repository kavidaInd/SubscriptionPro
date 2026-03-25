<?php
/**
 * Coupon validator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\coupon_discounts;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\coupon_discounts\db\CouponsTable;
use SubscriptionPro\modules\coupon_discounts\db\CouponUsageTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CouponValidator {

    private Plugin $plugin;

    private CouponsTable $coupons_table;

    private CouponUsageTable $usage_table;

    public function __construct( Plugin $plugin ) {
        $this->plugin        = $plugin;
        $this->coupons_table = new CouponsTable();
        $this->usage_table   = new CouponUsageTable();
    }

    public function validate( string $code, int $user_id, int $plan_id, float $amount ): array {
        $coupon = $this->coupons_table->find_by_code( strtoupper( sanitize_text_field( $code ) ) );

        if ( ! $coupon ) {
            return $this->invalid_result( 'not_found' );
        }

        if ( empty( $coupon['is_active'] ) ) {
            return $this->invalid_result( 'inactive', $coupon );
        }

        $now = current_time( 'timestamp' );

        if ( ! empty( $coupon['starts_at'] ) && strtotime( (string) $coupon['starts_at'] ) > $now ) {
            return $this->invalid_result( 'inactive', $coupon );
        }

        if ( ! empty( $coupon['expires_at'] ) && strtotime( (string) $coupon['expires_at'] ) < $now ) {
            return $this->invalid_result( 'expired', $coupon );
        }

        if ( (int) ( $coupon['usage_limit'] ?? 0 ) > 0 && (int) ( $coupon['usage_count'] ?? 0 ) >= (int) $coupon['usage_limit'] ) {
            return $this->invalid_result( 'usage_limit_reached', $coupon );
        }

        if ( $user_id > 0 && (int) ( $coupon['user_limit'] ?? 0 ) > 0 ) {
            $user_uses = $this->usage_table->count(
                [
                    'coupon_id' => (int) $coupon['id'],
                    'user_id'   => $user_id,
                ]
            );

            if ( $user_uses >= (int) $coupon['user_limit'] ) {
                return $this->invalid_result( 'user_limit_reached', $coupon );
            }
        }

        $applicable_plan_ids = array_values( array_filter( array_map( 'absint', (array) ( $coupon['plan_ids'] ?? [] ) ) ) );

        if ( ! empty( $applicable_plan_ids ) && ! in_array( $plan_id, $applicable_plan_ids, true ) ) {
            return $this->invalid_result( 'plan_not_applicable', $coupon );
        }

        if ( $amount < (float) ( $coupon['minimum_amount'] ?? 0 ) ) {
            return $this->invalid_result( 'below_minimum_amount', $coupon );
        }

        return [
            'valid'           => true,
            'coupon'          => $coupon,
            'error_code'      => null,
            'discount_amount' => $this->calculate_discount_amount( $coupon, $amount ),
        ];
    }

    public function get_coupon_by_id( int $coupon_id ): ?array {
        return $this->coupons_table->find( $coupon_id );
    }

    private function invalid_result( string $error_code, ?array $coupon = null ): array {
        return [
            'valid'           => false,
            'coupon'          => $coupon,
            'error_code'      => $error_code,
            'discount_amount' => 0.0,
        ];
    }

    private function calculate_discount_amount( array $coupon, float $amount ): float {
        $type  = (string) ( $coupon['coupon_type'] ?? 'percentage' );
        $value = (float) ( $coupon['discount_value'] ?? 0 );

        switch ( $type ) {
            case 'flat_amount':
                return round( min( $value, max( 0, $amount ) ), 6 );

            case 'free_trial_extension':
            case 'free_months':
            case 'setup_fee_waiver':
                return 0.0;

            case 'percentage':
            default:
                return round( max( 0, $amount ) * $value / 100, 6 );
        }
    }
}
