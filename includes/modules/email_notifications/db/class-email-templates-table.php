<?php
/**
 * Email templates table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\email_notifications\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailTemplatesTable extends AbstractEmailTable {

    protected $table_name = 'subscriptionpro_email_templates';

    protected $cache_group = 'subscriptionpro_email_templates';

    protected array $required_columns = [ 'template_key', 'subject' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'template_key';

    protected string $default_order = 'ASC';

    public function get_defaults(): array {
        return [
            'id'           => 0,
            'template_key' => '',
            'name'         => '',
            'subject'      => '',
            'body_html'    => '',
            'body_text'    => '',
            'is_active'    => 1,
            'metadata'     => [],
            'created_at'   => '',
            'updated_at'   => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            template_key VARCHAR(100) NOT NULL,
            name VARCHAR(191) NULL,
            subject VARCHAR(255) NOT NULL,
            body_html LONGTEXT NULL,
            body_text LONGTEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY template_key (template_key),
            KEY is_active (is_active)
        ) {$wpdb->get_charset_collate()};";
    }

    public function find_by_key( string $template_key ): ?array {
        $rows = $this->find_where( [ 'template_key' => sanitize_key( $template_key ) ], 1, 0 );

        return $rows[0] ?? null;
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'template_key', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'name', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'subject', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'body_html', static fn( $value ) => wp_kses_post( (string) $value ) );
        $this->field( $row, $data, 'body_text', static fn( $value ) => sanitize_textarea_field( (string) $value ) );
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
