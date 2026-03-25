<?php
/**
 * Email log table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\email_notifications\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailLogTable extends AbstractEmailTable {

    protected $table_name = 'subscriptionpro_email_log';

    protected $cache_group = 'subscriptionpro_email_log';

    protected array $required_columns = [ 'template_key', 'email_to', 'status' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'created_at';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'            => 0,
            'user_id'       => 0,
            'email_to'      => '',
            'template_key'  => '',
            'subject'       => '',
            'status'        => 'queued',
            'error_message' => '',
            'metadata'      => [],
            'sent_at'       => '',
            'created_at'    => '',
            'updated_at'    => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            email_to VARCHAR(191) NOT NULL,
            template_key VARCHAR(100) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'queued',
            error_message LONGTEXT NULL,
            metadata LONGTEXT NULL,
            sent_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY template_key (template_key),
            KEY status (status),
            KEY sent_at (sent_at)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'user_id', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'email_to', static fn( $value ) => sanitize_email( (string) $value ) );
        $this->field( $row, $data, 'template_key', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'subject', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'status', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'error_message', static fn( $value ) => sanitize_textarea_field( (string) $value ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'sent_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row            = parent::normalize_row( $row );
        $row['user_id'] = (int) $row['user_id'];

        return $row;
    }
}
