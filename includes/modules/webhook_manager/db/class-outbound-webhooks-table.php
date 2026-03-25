<?php
/**
 * Outbound webhooks table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\webhook_manager\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OutboundWebhooksTable extends AbstractWebhookManagerTable {

    protected $table_name = 'subscriptionpro_outbound_webhooks';

    protected $cache_group = 'subscriptionpro_outbound_webhooks';

    protected array $required_columns = [ 'name', 'url', 'secret' ];

    protected array $json_columns = [ 'events', 'metadata' ];

    protected string $default_orderby = 'created_at';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'              => 0,
            'name'            => '',
            'url'             => '',
            'secret'          => '',
            'events'          => [],
            'timeout_seconds' => 10,
            'retry_count'     => 3,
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
            url TEXT NOT NULL,
            secret VARCHAR(191) NOT NULL,
            events LONGTEXT NULL,
            timeout_seconds INT UNSIGNED NOT NULL DEFAULT 10,
            retry_count INT UNSIGNED NOT NULL DEFAULT 3,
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
        $this->field( $row, $data, 'url', static fn( $value ) => esc_url_raw( (string) $value ) );
        $this->field( $row, $data, 'secret', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'events', static fn( $value ) => is_array( $value ) ? array_values( array_filter( array_map( 'sanitize_text_field', $value ) ) ) : [] );
        $this->field( $row, $data, 'timeout_seconds', static fn( $value ) => max( 1, (int) $value ) );
        $this->field( $row, $data, 'retry_count', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'is_active', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                    = parent::normalize_row( $row );
        $row['timeout_seconds'] = (int) $row['timeout_seconds'];
        $row['retry_count']     = (int) $row['retry_count'];
        $row['is_active']       = ! empty( $row['is_active'] );

        return $row;
    }
}
