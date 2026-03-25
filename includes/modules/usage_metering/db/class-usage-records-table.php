<?php
/**
 * Usage records table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\usage_metering\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UsageRecordsTable extends AbstractUsageMeteringTable {

    protected $table_name = 'subscriptionpro_usage_records';

    protected $cache_group = 'subscriptionpro_usage_records';

    protected array $required_columns = [ 'subscription_id', 'metric_key', 'quantity', 'period_start', 'period_end' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'created_at';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'              => 0,
            'subscription_id' => 0,
            'metric_key'      => '',
            'quantity'        => 0,
            'period_start'    => '',
            'period_end'      => '',
            'billed'          => 0,
            'metadata'        => [],
            'created_at'      => '',
            'updated_at'      => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            subscription_id BIGINT UNSIGNED NOT NULL,
            metric_key VARCHAR(120) NOT NULL,
            quantity BIGINT NOT NULL DEFAULT 0,
            period_start DATETIME NOT NULL,
            period_end DATETIME NOT NULL,
            billed TINYINT(1) NOT NULL DEFAULT 0,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY subscription_id (subscription_id),
            KEY metric_key (metric_key),
            KEY period_start (period_start),
            KEY period_end (period_end),
            KEY billed (billed)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'subscription_id', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'metric_key', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'quantity', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'period_start', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'period_end', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'billed', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                    = parent::normalize_row( $row );
        $row['subscription_id'] = (int) $row['subscription_id'];
        $row['quantity']        = (int) $row['quantity'];
        $row['billed']          = ! empty( $row['billed'] );

        return $row;
    }
}
