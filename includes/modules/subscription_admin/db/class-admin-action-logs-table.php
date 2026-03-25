<?php
/**
 * Admin action logs table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AdminActionLogsTable extends AbstractSubscriptionAdminTable {

    protected $table_name = 'subscriptionpro_admin_action_logs';

    protected $cache_group = 'subscriptionpro_admin_action_logs';

    protected array $required_columns = [ 'admin_user_id', 'action_type', 'target_type' ];

    protected array $json_columns = [ 'details' ];

    protected string $default_orderby = 'created_at';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'            => 0,
            'admin_user_id' => 0,
            'action_type'   => '',
            'target_type'   => '',
            'target_id'     => 0,
            'details'       => [],
            'created_at'    => '',
            'updated_at'    => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            admin_user_id BIGINT UNSIGNED NOT NULL,
            action_type VARCHAR(80) NOT NULL,
            target_type VARCHAR(80) NOT NULL,
            target_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            details LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY admin_user_id (admin_user_id),
            KEY action_type (action_type),
            KEY target_type (target_type),
            KEY created_at (created_at)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'admin_user_id', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'action_type', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'target_type', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'target_id', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'details', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                  = parent::normalize_row( $row );
        $row['admin_user_id'] = (int) $row['admin_user_id'];
        $row['target_id']     = (int) $row['target_id'];

        return $row;
    }
}
