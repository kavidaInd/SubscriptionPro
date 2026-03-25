<?php
/**
 * License activations table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager\db;

use SubscriptionPro\modules\billing_core\db\AbstractBillingTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseActivationsTable extends AbstractBillingTable {

    protected $table_name = 'subscriptionpro_license_activations';

    protected $cache_group = 'subscriptionpro_license_activations';

    protected array $required_columns = [ 'license_id', 'domain' ];

    protected array $json_columns = [ 'metadata' ];

    public function get_defaults(): array {
        return [
            'id'             => 0,
            'license_id'     => 0,
            'domain'         => '',
            'ip_address'     => '',
            'site_name'      => '',
            'wp_version'     => '',
            'plugin_version' => '',
            'is_active'      => 1,
            'activated_at'   => '',
            'deactivated_at' => '',
            'metadata'       => [],
            'created_at'     => '',
            'updated_at'     => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            license_id BIGINT UNSIGNED NOT NULL,
            domain VARCHAR(191) NOT NULL,
            ip_address VARCHAR(64) NULL,
            site_name VARCHAR(191) NULL,
            wp_version VARCHAR(50) NULL,
            plugin_version VARCHAR(50) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            activated_at DATETIME NOT NULL,
            deactivated_at DATETIME NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY license_id (license_id),
            KEY domain (domain),
            KEY is_active (is_active)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];
        $this->field( $row, $data, 'license_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'domain', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'ip_address', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'site_name', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'wp_version', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'plugin_version', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'is_active', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'activated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'deactivated_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row = parent::normalize_row( $row );
        $row['license_id'] = (int) $row['license_id'];
        $row['is_active'] = ! empty( $row['is_active'] );
        return $row;
    }
}
