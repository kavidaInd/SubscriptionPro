<?php
/**
 * License products table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager\db;

use SubscriptionPro\modules\billing_core\db\AbstractBillingTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseProductsTable extends AbstractBillingTable {

    protected $table_name = 'subscriptionpro_license_products';

    protected $cache_group = 'subscriptionpro_license_products';

    protected array $required_columns = [ 'name', 'slug', 'version' ];

    protected array $json_columns = [ 'metadata' ];

    public function get_defaults(): array {
        return [
            'id'            => 0,
            'name'          => '',
            'slug'          => '',
            'version'       => '',
            'download_url'  => '',
            'changelog_url' => '',
            'icon_url'      => '',
            'requires'      => '',
            'tested'        => '',
            'metadata'      => [],
            'created_at'    => '',
            'updated_at'    => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(191) NOT NULL,
            slug VARCHAR(191) NOT NULL,
            version VARCHAR(50) NOT NULL,
            download_url TEXT NULL,
            changelog_url TEXT NULL,
            icon_url TEXT NULL,
            requires VARCHAR(50) NULL,
            tested VARCHAR(50) NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];
        $this->field( $row, $data, 'name', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'slug', static fn( $value ) => sanitize_title( (string) $value ) );
        $this->field( $row, $data, 'version', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'download_url', static fn( $value ) => esc_url_raw( (string) $value ) );
        $this->field( $row, $data, 'changelog_url', static fn( $value ) => esc_url_raw( (string) $value ) );
        $this->field( $row, $data, 'icon_url', static fn( $value ) => esc_url_raw( (string) $value ) );
        $this->field( $row, $data, 'requires', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'tested', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        return $row;
    }
}
