<?php
/**
 * Metrics snapshots table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\reports_analytics\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MetricsSnapshotsTable extends AbstractReportsAnalyticsTable {

    protected $table_name = 'subscriptionpro_metrics_snapshots';

    protected $cache_group = 'subscriptionpro_metrics_snapshots';

    protected array $required_columns = [ 'snapshot_date' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'snapshot_date';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'                    => 0,
            'snapshot_date'         => '',
            'mrr'                   => 0.0,
            'arr'                   => 0.0,
            'active_subscribers'    => 0,
            'churn_rate'            => 0.0,
            'new_today'             => 0,
            'trial_conversion_rate' => 0.0,
            'revenue'               => 0.0,
            'metadata'              => [],
            'created_at'            => '',
            'updated_at'            => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            snapshot_date DATE NOT NULL,
            mrr DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            arr DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            active_subscribers BIGINT UNSIGNED NOT NULL DEFAULT 0,
            churn_rate DECIMAL(10,6) NOT NULL DEFAULT 0.000000,
            new_today BIGINT UNSIGNED NOT NULL DEFAULT 0,
            trial_conversion_rate DECIMAL(10,6) NOT NULL DEFAULT 0.000000,
            revenue DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY snapshot_date (snapshot_date)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'snapshot_date', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'mrr', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'arr', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'active_subscribers', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'churn_rate', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'new_today', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'trial_conversion_rate', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'revenue', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                         = parent::normalize_row( $row );
        $row['mrr']                  = (float) $row['mrr'];
        $row['arr']                  = (float) $row['arr'];
        $row['active_subscribers']   = (int) $row['active_subscribers'];
        $row['churn_rate']           = (float) $row['churn_rate'];
        $row['new_today']            = (int) $row['new_today'];
        $row['trial_conversion_rate']= (float) $row['trial_conversion_rate'];
        $row['revenue']              = (float) $row['revenue'];

        return $row;
    }

    public function find_by_date( string $snapshot_date ): ?array {
        $rows = $this->find_where( [ 'snapshot_date' => $snapshot_date ], 1, 0 );

        return $rows[0] ?? null;
    }
}
