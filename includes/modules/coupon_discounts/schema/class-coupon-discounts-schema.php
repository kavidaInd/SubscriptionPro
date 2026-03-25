<?php
/**
 * Coupon discounts schema registry.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\coupon_discounts\schema;

use SubscriptionPro\modules\core\AbstractModuleSchema;
use SubscriptionPro\modules\coupon_discounts\db\CouponsTable;
use SubscriptionPro\modules\coupon_discounts\db\CouponUsageTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CouponDiscountsSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'coupon_discounts';
    }

    public function get_schemas(): array {
        $tables = [
            new CouponsTable(),
            new CouponUsageTable(),
        ];
        $schemas = [];

        foreach ( $tables as $table ) {
            $schemas[ $table->get_table_name() ] = $table->get_create_sql();
        }

        return $schemas;
    }

    public function get_table_map(): array {
        return [
            'coupons'      => CouponsTable::class,
            'coupon_usage' => CouponUsageTable::class,
        ];
    }
}
