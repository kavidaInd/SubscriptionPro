<?php
/**
 * Usage limits table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\usage_metering\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UsageLimitsTable extends AbstractUsageMeteringTable {

    protected $table_name = 'subscriptionpro_usage_limits';

    protected $cache_group = 'subscriptionpro_usage_limits';

    protected array $required_columns = [ 'plan_id', 'metric_key' ];

    protected array $json_columns = [];

    protected string $default_orderby = 'plan_id';

    protected string $default_order = 'ASC';

    public function get_defaults(): array {
        return [
            'id'                  => 0,
            'plan_id'             => 0,
            'metric_key'          => '',
            'included_quantity'   => 0,
            'overage_unit_price'  => 0.0,
            'hard_limit'          => 0,
            'soft_limit'          => 0,
            'reset_interval'      => 'billing_period',
            'created_at'          => '',
            'updated_at'          => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            plan_id BIGINT UNSIGNED NOT NULL,
            metric_key VARCHAR(120) NOT NULL,
            included_quantity BIGINT NOT NULL DEFAULT 0,
            overage_unit_price DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            hard_limit BIGINT NOT NULL DEFAULT 0,
            soft_limit BIGINT NOT NULL DEFAULT 0,
            reset_interval VARCHAR(40) NOT NULL DEFAULT 'billing_period',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY plan_metric (plan_id, metric_key),
            KEY plan_id (plan_id),
            KEY metric_key (metric_key)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'plan_id', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'metric_key', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'included_quantity', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'overage_unit_price', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'hard_limit', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'soft_limit', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'reset_interval', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                    = parent::normalize_row( $row );
        $row['plan_id']         = (int) $row['plan_id'];
        $row['included_quantity'] = (int) $row['included_quantity'];
        $row['overage_unit_price'] = (float) $row['overage_unit_price'];
        $row['hard_limit']      = (int) $row['hard_limit'];
        $row['soft_limit']      = (int) $row['soft_limit'];

        return $row;
    }
}
