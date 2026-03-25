<?php
/**
 * Tickets table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TicketsTable extends AbstractSupportTicketTable {

    protected $table_name = 'subscriptionpro_tickets';

    protected $cache_group = 'subscriptionpro_tickets';

    protected array $required_columns = [ 'ticket_number', 'user_id', 'subject', 'status' ];

    protected array $json_columns = [ 'attachments', 'metadata' ];

    protected string $default_orderby = 'last_reply_at';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'                 => 0,
            'ticket_number'      => '',
            'user_id'            => 0,
            'category_id'        => 0,
            'subject'            => '',
            'status'             => 'open',
            'priority'           => 'normal',
            'assigned_to'        => 0,
            'first_response_at'  => '',
            'last_reply_at'      => '',
            'resolved_at'        => '',
            'closed_at'          => '',
            'satisfaction_score' => 0,
            'attachments'        => [],
            'metadata'           => [],
            'created_at'         => '',
            'updated_at'         => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket_number VARCHAR(40) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            category_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            subject VARCHAR(255) NOT NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'open',
            priority VARCHAR(40) NOT NULL DEFAULT 'normal',
            assigned_to BIGINT UNSIGNED NOT NULL DEFAULT 0,
            first_response_at DATETIME NULL,
            last_reply_at DATETIME NOT NULL,
            resolved_at DATETIME NULL,
            closed_at DATETIME NULL,
            satisfaction_score DECIMAL(5,2) NOT NULL DEFAULT 0,
            attachments LONGTEXT NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY ticket_number (ticket_number),
            KEY user_id (user_id),
            KEY category_id (category_id),
            KEY status (status),
            KEY priority (priority),
            KEY assigned_to (assigned_to),
            KEY last_reply_at (last_reply_at)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'ticket_number', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'user_id', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'category_id', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'subject', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'status', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'priority', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'assigned_to', static fn( $value ) => max( 0, (int) $value ) );
        $this->field( $row, $data, 'first_response_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'last_reply_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'resolved_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'closed_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'satisfaction_score', static fn( $value ) => (float) $value );
        $this->field( $row, $data, 'attachments', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                     = parent::normalize_row( $row );
        $row['user_id']          = (int) $row['user_id'];
        $row['category_id']      = (int) $row['category_id'];
        $row['assigned_to']      = (int) $row['assigned_to'];
        $row['satisfaction_score'] = (float) $row['satisfaction_score'];

        return $row;
    }
}
