<?php
/**
 * Customer tax info table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\tax_engine\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CustomerTaxInfoTable extends AbstractTaxTable {

    protected $table_name = 'subscriptionpro_customer_tax_info';

    protected $cache_group = 'subscriptionpro_customer_tax_info';

    protected array $required_columns = [ 'user_id' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'updated_at';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'              => 0,
            'user_id'         => 0,
            'country_code'    => '',
            'state_code'      => '',
            'city'            => '',
            'postal_code'     => '',
            'company_name'    => '',
            'tax_id'          => '',
            'tax_id_verified' => 0,
            'is_business'     => 0,
            'metadata'        => [],
            'updated_at'      => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            country_code VARCHAR(10) NULL,
            state_code VARCHAR(50) NULL,
            city VARCHAR(120) NULL,
            postal_code VARCHAR(40) NULL,
            company_name VARCHAR(191) NULL,
            tax_id VARCHAR(100) NULL,
            tax_id_verified TINYINT(1) NOT NULL DEFAULT 0,
            is_business TINYINT(1) NOT NULL DEFAULT 0,
            metadata LONGTEXT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY user_id (user_id),
            KEY country_code (country_code),
            KEY state_code (state_code)
        ) {$wpdb->get_charset_collate()};";
    }

    public function find_by_user_id( int $user_id ): ?array {
        $rows = $this->find_where( [ 'user_id' => $user_id ], 1, 0 );

        return $rows[0] ?? null;
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'user_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'country_code', static fn( $value ) => '' === trim( (string) $value ) ? null : strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'state_code', static fn( $value ) => '' === trim( (string) $value ) ? null : strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'city', static fn( $value ) => '' === trim( (string) $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'postal_code', static fn( $value ) => '' === trim( (string) $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'company_name', static fn( $value ) => '' === trim( (string) $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'tax_id', static fn( $value ) => '' === trim( (string) $value ) ? null : strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'tax_id_verified', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'is_business', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                    = parent::normalize_row( $row );
        $row['user_id']         = (int) $row['user_id'];
        $row['tax_id_verified'] = ! empty( $row['tax_id_verified'] );
        $row['is_business']     = ! empty( $row['is_business'] );

        return $row;
    }
}
