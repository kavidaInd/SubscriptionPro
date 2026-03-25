<?php
/**
 * Billing plans table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PlansTable extends AbstractBillingTable {

    protected $table_name = 'subscriptionpro_plans';

    protected $cache_group = 'subscriptionpro_plans';

    protected array $required_columns = [ 'name', 'slug' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'sort_order';

    protected string $default_order = 'ASC';

    public function get_defaults(): array {
        return [
            'id'                     => 0,
            'name'                   => '',
            'slug'                   => '',
            'description'            => '',
            'price'                  => 0.0,
            'currency'               => 'USD',
            'billing_interval'       => 'month',
            'billing_interval_count' => 1,
            'trial_days'             => 0,
            'setup_fee'              => 0.0,
            'sort_order'             => 0,
            'is_active'              => 1,
            'metadata'               => [],
            'created_at'             => '',
            'updated_at'             => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(191) NOT NULL,
            slug VARCHAR(191) NOT NULL,
            description LONGTEXT NULL,
            price DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            currency VARCHAR(10) NOT NULL DEFAULT 'USD',
            billing_interval VARCHAR(20) NOT NULL DEFAULT 'month',
            billing_interval_count INT UNSIGNED NOT NULL DEFAULT 1,
            trial_days INT UNSIGNED NOT NULL DEFAULT 0,
            setup_fee DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            sort_order INT UNSIGNED NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY is_active (is_active),
            KEY sort_order (sort_order)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'name', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'slug', static fn( $value ) => sanitize_title( (string) $value ) );
        $this->field( $row, $data, 'description', static fn( $value ) => wp_kses_post( (string) $value ) );
        $this->field( $row, $data, 'price', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'currency', static fn( $value ) => strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'billing_interval', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'billing_interval_count', static fn( $value ) => max( 1, (int) $value ) );
        $this->field( $row, $data, 'trial_days', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'setup_fee', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'sort_order', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'is_active', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                           = parent::normalize_row( $row );
        $row['price']                  = (float) $row['price'];
        $row['setup_fee']              = (float) $row['setup_fee'];
        $row['billing_interval_count'] = (int) $row['billing_interval_count'];
        $row['trial_days']             = (int) $row['trial_days'];
        $row['sort_order']             = (int) $row['sort_order'];
        $row['is_active']              = ! empty( $row['is_active'] );

        return $row;
    }

    public function find_by_slug( string $slug ): ?array {
        $rows = $this->find_where( [ 'slug' => sanitize_title( $slug ) ], 1, 0 );

        return $rows[0] ?? null;
    }
}
