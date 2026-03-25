<?php
/**
 * Content access messages table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AccessMessagesTable extends AbstractContentAccessTable {

    protected $table_name = 'subscriptionpro_access_messages';

    protected $cache_group = 'subscriptionpro_access_messages';

    protected array $required_columns = [ 'name', 'body_html' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'id';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'              => 0,
            'name'            => '',
            'body_html'       => '',
            'cta_button_text' => '',
            'cta_button_url'  => '',
            'is_active'       => 1,
            'metadata'        => [],
            'created_at'      => '',
            'updated_at'      => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(191) NOT NULL,
            body_html LONGTEXT NOT NULL,
            cta_button_text VARCHAR(191) NULL,
            cta_button_url TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY is_active (is_active)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'name', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'body_html', static fn( $value ) => wp_kses_post( (string) $value ) );
        $this->field( $row, $data, 'cta_button_text', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'cta_button_url', static fn( $value ) => '' === (string) $value ? '' : esc_url_raw( (string) $value ) );
        $this->field( $row, $data, 'is_active', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row              = parent::normalize_row( $row );
        $row['is_active'] = ! empty( $row['is_active'] );

        return $row;
    }
}
