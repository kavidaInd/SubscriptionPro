<?php
/**
 * Webhook deliveries table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\webhook_manager\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WebhookDeliveriesTable extends AbstractWebhookManagerTable {

    protected $table_name = 'subscriptionpro_webhook_deliveries';

    protected $cache_group = 'subscriptionpro_webhook_deliveries';

    protected array $required_columns = [ 'webhook_id', 'event_type', 'status' ];

    protected array $json_columns = [ 'payload', 'headers', 'metadata' ];

    protected string $default_orderby = 'created_at';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'             => 0,
            'webhook_id'     => 0,
            'event_type'     => '',
            'delivery_key'   => '',
            'status'         => 'pending',
            'attempt_count'  => 1,
            'response_code'  => 0,
            'response_body'  => '',
            'duration_ms'    => 0,
            'payload'        => [],
            'headers'        => [],
            'metadata'       => [],
            'created_at'     => '',
            'updated_at'     => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            webhook_id BIGINT UNSIGNED NOT NULL,
            event_type VARCHAR(120) NOT NULL,
            delivery_key VARCHAR(191) NOT NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'pending',
            attempt_count INT UNSIGNED NOT NULL DEFAULT 1,
            response_code INT NOT NULL DEFAULT 0,
            response_body LONGTEXT NULL,
            duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
            payload LONGTEXT NULL,
            headers LONGTEXT NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY webhook_id (webhook_id),
            KEY event_type (event_type),
            KEY delivery_key (delivery_key),
            KEY status (status)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'webhook_id', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'event_type', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'delivery_key', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'status', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'attempt_count', static fn( $value ) => max( 1, (int) $value ) );
        $this->field( $row, $data, 'response_code', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'response_body', static fn( $value ) => sanitize_textarea_field( (string) $value ) );
        $this->field( $row, $data, 'duration_ms', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'payload', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'headers', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                 = parent::normalize_row( $row );
        $row['webhook_id']   = (int) $row['webhook_id'];
        $row['attempt_count']= (int) $row['attempt_count'];
        $row['response_code']= (int) $row['response_code'];
        $row['duration_ms']  = (int) $row['duration_ms'];

        return $row;
    }
}
