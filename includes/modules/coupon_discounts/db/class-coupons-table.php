<?php
/**
 * Coupons table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\coupon_discounts\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CouponsTable extends AbstractCouponTable {

    protected $table_name = 'subscriptionpro_coupons';

    protected $cache_group = 'subscriptionpro_coupons';

    protected array $required_columns = [ 'code', 'coupon_type' ];

    protected array $json_columns = [ 'plan_ids', 'metadata' ];

    protected string $default_orderby = 'id';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'              => 0,
            'code'            => '',
            'name'            => '',
            'description'     => '',
            'coupon_type'     => 'percentage',
            'discount_value'  => 0.0,
            'minimum_amount'  => 0.0,
            'usage_limit'     => 0,
            'usage_count'     => 0,
            'user_limit'      => 0,
            'starts_at'       => '',
            'expires_at'      => '',
            'is_active'       => 1,
            'plan_ids'        => [],
            'metadata'        => [],
            'created_at'      => '',
            'updated_at'      => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            code VARCHAR(100) NOT NULL,
            name VARCHAR(191) NULL,
            description LONGTEXT NULL,
            coupon_type VARCHAR(50) NOT NULL DEFAULT 'percentage',
            discount_value DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            minimum_amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            usage_limit INT UNSIGNED NOT NULL DEFAULT 0,
            usage_count INT UNSIGNED NOT NULL DEFAULT 0,
            user_limit INT UNSIGNED NOT NULL DEFAULT 0,
            starts_at DATETIME NULL,
            expires_at DATETIME NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            plan_ids LONGTEXT NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY code (code),
            KEY coupon_type (coupon_type),
            KEY is_active (is_active),
            KEY expires_at (expires_at)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'code', static fn( $value ) => strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'name', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'description', static fn( $value ) => wp_kses_post( (string) $value ) );
        $this->field( $row, $data, 'coupon_type', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'discount_value', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'minimum_amount', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'usage_limit', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'usage_count', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'user_limit', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'starts_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'expires_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'is_active', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'plan_ids', static fn( $value ) => array_values( array_filter( array_map( 'absint', is_array( $value ) ? $value : [] ) ) ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                   = parent::normalize_row( $row );
        $row['discount_value'] = (float) $row['discount_value'];
        $row['minimum_amount'] = (float) $row['minimum_amount'];
        $row['usage_limit']    = (int) $row['usage_limit'];
        $row['usage_count']    = (int) $row['usage_count'];
        $row['user_limit']     = (int) $row['user_limit'];
        $row['is_active']      = ! empty( $row['is_active'] );

        return $row;
    }

    public function find_by_code( string $code ): ?array {
        $rows = $this->find_where( [ 'code' => strtoupper( sanitize_text_field( $code ) ) ], 1, 0 );

        return $rows[0] ?? null;
    }
}
