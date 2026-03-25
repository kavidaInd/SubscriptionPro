<?php
/**
 * Tax rates table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\tax_engine\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TaxRatesTable extends AbstractTaxTable {

    protected $table_name = 'subscriptionpro_tax_rates';

    protected $cache_group = 'subscriptionpro_tax_rates';

    protected array $required_columns = [ 'country_code', 'tax_name' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'priority';

    protected string $default_order = 'ASC';

    public function get_defaults(): array {
        return [
            'id'            => 0,
            'country_code'  => '',
            'state_code'    => '',
            'tax_name'      => '',
            'tax_rate'      => 0.0,
            'priority'      => 10,
            'tax_inclusive' => 0,
            'is_active'     => 1,
            'metadata'      => [],
            'created_at'    => '',
            'updated_at'    => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            country_code VARCHAR(10) NOT NULL,
            state_code VARCHAR(50) NULL,
            tax_name VARCHAR(191) NOT NULL,
            tax_rate DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
            priority INT UNSIGNED NOT NULL DEFAULT 10,
            tax_inclusive TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY country_code (country_code),
            KEY state_code (state_code),
            KEY priority (priority),
            KEY is_active (is_active)
        ) {$wpdb->get_charset_collate()};";
    }

    public function find_matching_rate( string $country_code, string $state_code = '' ): ?array {
        $country_code = strtoupper( sanitize_text_field( $country_code ) );
        $state_code   = strtoupper( sanitize_text_field( $state_code ) );

        $rows = $this->find_where(
            [
                'country_code' => $country_code,
                'is_active'    => 1,
            ],
            200,
            0
        );

        foreach ( $rows as $row ) {
            $row_state = strtoupper( (string) ( $row['state_code'] ?? '' ) );

            if ( '' !== $state_code && '' !== $row_state && $row_state !== $state_code ) {
                continue;
            }

            return $row;
        }

        return null;
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'country_code', static fn( $value ) => strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'state_code', static fn( $value ) => '' === trim( (string) $value ) ? null : strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'tax_name', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'tax_rate', static fn( $value ) => round( (float) $value, 4 ) );
        $this->field( $row, $data, 'priority', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'tax_inclusive', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'is_active', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                  = parent::normalize_row( $row );
        $row['tax_rate']      = (float) $row['tax_rate'];
        $row['priority']      = (int) $row['priority'];
        $row['tax_inclusive'] = ! empty( $row['tax_inclusive'] );
        $row['is_active']     = ! empty( $row['is_active'] );

        return $row;
    }
}
