<?php
/**
 * Ticket categories table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TicketCategoriesTable extends AbstractSupportTicketTable {

    protected $table_name = 'subscriptionpro_ticket_categories';

    protected $cache_group = 'subscriptionpro_ticket_categories';

    protected array $required_columns = [ 'name', 'slug' ];

    protected array $json_columns = [];

    protected string $default_orderby = 'name';

    protected string $default_order = 'ASC';

    public function get_defaults(): array {
        return [
            'id'               => 0,
            'name'             => '',
            'slug'             => '',
            'default_assignee' => 0,
            'auto_close_days'  => 0,
            'created_at'       => '',
            'updated_at'       => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(150) NOT NULL,
            slug VARCHAR(150) NOT NULL,
            default_assignee BIGINT UNSIGNED NOT NULL DEFAULT 0,
            auto_close_days INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY default_assignee (default_assignee),
            KEY name (name)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'name', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'slug', static fn( $value ) => sanitize_title( (string) $value ) );
        $this->field( $row, $data, 'default_assignee', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'auto_close_days', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                     = parent::normalize_row( $row );
        $row['default_assignee'] = (int) $row['default_assignee'];
        $row['auto_close_days']  = (int) $row['auto_close_days'];

        return $row;
    }
}
