<?php
/**
 * License keys table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager\db;

use SubscriptionPro\modules\billing_core\db\AbstractBillingTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseKeysTable extends AbstractBillingTable {

    protected $table_name = 'subscriptionpro_license_keys';

    protected $cache_group = 'subscriptionpro_license_keys';

    protected array $required_columns = [ 'license_key', 'user_id' ];

    protected array $json_columns = [ 'metadata' ];

    public function get_defaults(): array {
        return [
            'id'                => 0,
            'user_id'           => 0,
            'subscription_id'   => 0,
            'product_id'        => 0,
            'license_key'       => '',
            'status'            => 'active',
            'expires_at'        => '',
            'activations_limit' => 1,
            'activations_used'  => 0,
            'metadata'          => [],
            'created_at'        => '',
            'updated_at'        => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            subscription_id BIGINT UNSIGNED NULL,
            product_id BIGINT UNSIGNED NULL,
            license_key VARCHAR(191) NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'active',
            expires_at DATETIME NULL,
            activations_limit INT UNSIGNED NOT NULL DEFAULT 1,
            activations_used INT UNSIGNED NOT NULL DEFAULT 0,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY license_key (license_key),
            KEY user_id (user_id),
            KEY subscription_id (subscription_id),
            KEY product_id (product_id),
            KEY status (status)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];
        $this->field( $row, $data, 'user_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'subscription_id', static fn( $value ) => empty( $value ) ? null : (int) $value );
        $this->field( $row, $data, 'product_id', static fn( $value ) => empty( $value ) ? null : (int) $value );
        $this->field( $row, $data, 'license_key', static fn( $value ) => strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'status', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'expires_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'activations_limit', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'activations_used', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row = parent::normalize_row( $row );
        $row['user_id'] = (int) $row['user_id'];
        $row['subscription_id'] = (int) $row['subscription_id'];
        $row['product_id'] = (int) $row['product_id'];
        $row['activations_limit'] = (int) $row['activations_limit'];
        $row['activations_used'] = (int) $row['activations_used'];
        return $row;
    }

    public function find_by_key( string $license_key ): ?array {
        $rows = $this->find_where( [ 'license_key' => strtoupper( sanitize_text_field( $license_key ) ) ], 1, 0 );
        return $rows[0] ?? null;
    }
}
