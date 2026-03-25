<?php
/**
 * Content access rules table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AccessRulesTable extends AbstractContentAccessTable {

    protected $table_name = 'subscriptionpro_access_rules';

    protected $cache_group = 'subscriptionpro_access_rules';

    protected array $required_columns = [ 'name', 'content_type', 'restriction_type' ];

    protected array $json_columns = [ 'content_ids', 'plan_ids', 'metadata' ];

    protected string $default_orderby = 'priority';

    protected string $default_order = 'ASC';

    public function get_defaults(): array {
        return [
            'id'                => 0,
            'name'              => '',
            'content_type'      => 'post',
            'content_ids'       => [],
            'plan_ids'          => [],
            'restriction_type'  => 'full',
            'message_template_id' => 0,
            'redirect_url'      => '',
            'teaser_length'     => 220,
            'priority'          => 10,
            'is_active'         => 1,
            'metadata'          => [],
            'created_at'        => '',
            'updated_at'        => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(191) NOT NULL,
            content_type VARCHAR(100) NOT NULL DEFAULT 'post',
            content_ids LONGTEXT NULL,
            plan_ids LONGTEXT NULL,
            restriction_type VARCHAR(30) NOT NULL DEFAULT 'full',
            message_template_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            redirect_url TEXT NULL,
            teaser_length INT UNSIGNED NOT NULL DEFAULT 220,
            priority INT UNSIGNED NOT NULL DEFAULT 10,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY content_type (content_type),
            KEY restriction_type (restriction_type),
            KEY priority (priority),
            KEY is_active (is_active),
            KEY message_template_id (message_template_id)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'name', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'content_type', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'content_ids', static fn( $value ) => array_values( array_filter( array_map( 'absint', is_array( $value ) ? $value : [] ) ) ) );
        $this->field( $row, $data, 'plan_ids', static fn( $value ) => array_values( array_filter( array_map( 'absint', is_array( $value ) ? $value : [] ) ) ) );
        $this->field( $row, $data, 'restriction_type', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'message_template_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'redirect_url', static fn( $value ) => '' === (string) $value ? '' : esc_url_raw( (string) $value ) );
        $this->field( $row, $data, 'teaser_length', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'priority', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'is_active', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                        = parent::normalize_row( $row );
        $row['message_template_id'] = (int) $row['message_template_id'];
        $row['teaser_length']       = (int) $row['teaser_length'];
        $row['priority']            = (int) $row['priority'];
        $row['is_active']           = ! empty( $row['is_active'] );

        return $row;
    }
}
