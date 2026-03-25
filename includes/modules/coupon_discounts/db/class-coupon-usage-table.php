<?php
/**
 * Coupon usage table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\coupon_discounts\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CouponUsageTable extends AbstractCouponTable {

    protected $table_name = 'subscriptionpro_coupon_usage';

    protected $cache_group = 'subscriptionpro_coupon_usage';

    protected array $required_columns = [ 'coupon_id', 'user_id', 'invoice_id' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'created_at';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'              => 0,
            'coupon_id'       => 0,
            'user_id'         => 0,
            'invoice_id'      => 0,
            'subscription_id' => 0,
            'discount_amount' => 0.0,
            'metadata'        => [],
            'created_at'      => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            coupon_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            invoice_id BIGINT UNSIGNED NOT NULL,
            subscription_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            discount_amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY coupon_id (coupon_id),
            KEY user_id (user_id),
            KEY invoice_id (invoice_id),
            KEY subscription_id (subscription_id)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'coupon_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'user_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'invoice_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'subscription_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'discount_amount', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                    = parent::normalize_row( $row );
        $row['coupon_id']       = (int) $row['coupon_id'];
        $row['user_id']         = (int) $row['user_id'];
        $row['invoice_id']      = (int) $row['invoice_id'];
        $row['subscription_id'] = (int) $row['subscription_id'];
        $row['discount_amount'] = (float) $row['discount_amount'];

        return $row;
    }
}
