<?php
/**
 * Ticket replies table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TicketRepliesTable extends AbstractSupportTicketTable {

    protected $table_name = 'subscriptionpro_ticket_replies';

    protected $cache_group = 'subscriptionpro_ticket_replies';

    protected array $required_columns = [ 'ticket_id', 'content' ];

    protected array $json_columns = [ 'attachments', 'metadata' ];

    protected string $default_orderby = 'created_at';

    protected string $default_order = 'ASC';

    public function get_defaults(): array {
        return [
            'id'          => 0,
            'ticket_id'   => 0,
            'user_id'     => 0,
            'content'     => '',
            'is_staff'    => 0,
            'is_note'     => 0,
            'attachments' => [],
            'metadata'    => [],
            'created_at'  => '',
            'updated_at'  => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            content LONGTEXT NOT NULL,
            is_staff TINYINT(1) NOT NULL DEFAULT 0,
            is_note TINYINT(1) NOT NULL DEFAULT 0,
            attachments LONGTEXT NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY ticket_id (ticket_id),
            KEY user_id (user_id),
            KEY is_staff (is_staff),
            KEY is_note (is_note),
            KEY created_at (created_at)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'ticket_id', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'user_id', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'content', static fn( $value ) => wp_kses_post( (string) $value ) );
        $this->field( $row, $data, 'is_staff', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'is_note', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'attachments', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row            = parent::normalize_row( $row );
        $row['ticket_id'] = (int) $row['ticket_id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['is_staff'] = ! empty( $row['is_staff'] );
        $row['is_note'] = ! empty( $row['is_note'] );

        return $row;
    }
}
