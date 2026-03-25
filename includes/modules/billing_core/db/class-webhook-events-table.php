<?php
/**
 * Billing webhook events table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WebhookEventsTable extends AbstractBillingTable {

    protected $table_name = 'subscriptionpro_webhook_events';

    protected $cache_group = 'subscriptionpro_webhook_events';

    protected array $required_columns = [ 'gateway', 'event_id' ];

    protected array $json_columns = [ 'payload' ];

    public function get_defaults(): array {
        return [
            'id'            => 0,
            'gateway'       => '',
            'event_id'      => '',
            'event_type'    => '',
            'payload'       => [],
            'processed'     => 0,
            'processed_at'  => '',
            'response_code' => 0,
            'error_message' => '',
            'created_at'    => '',
            'updated_at'    => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            gateway VARCHAR(50) NOT NULL,
            event_id VARCHAR(191) NOT NULL,
            event_type VARCHAR(191) NULL,
            payload LONGTEXT NULL,
            processed TINYINT(1) NOT NULL DEFAULT 0,
            processed_at DATETIME NULL,
            response_code INT NULL,
            error_message TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY gateway_event (gateway, event_id),
            KEY processed (processed),
            KEY event_type (event_type)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'gateway', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'event_id', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'event_type', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'payload', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'processed', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'processed_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'response_code', static fn( $value ) => '' === (string) $value ? null : (int) $value );
        $this->field( $row, $data, 'error_message', static fn( $value ) => sanitize_textarea_field( (string) $value ) );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                  = parent::normalize_row( $row );
        $row['processed']     = ! empty( $row['processed'] );
        $row['response_code'] = (int) $row['response_code'];

        return $row;
    }
}
