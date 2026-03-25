<?php
/**
 * Billing invoices table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class InvoicesTable extends AbstractBillingTable {

    protected $table_name = 'subscriptionpro_invoices';

    protected $cache_group = 'subscriptionpro_invoices';

    protected array $required_columns = [ 'invoice_number', 'subscription_id', 'user_id' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'created_at';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'                        => 0,
            'invoice_number'            => '',
            'subscription_id'           => 0,
            'user_id'                   => 0,
            'status'                    => 'draft',
            'type'                      => 'invoice',
            'gateway'                   => '',
            'gateway_invoice_id'        => '',
            'gateway_payment_intent_id' => '',
            'subtotal'                  => 0.0,
            'tax_amount'                => 0.0,
            'discount_amount'           => 0.0,
            'total'                     => 0.0,
            'currency'                  => 'USD',
            'paid_at'                   => '',
            'due_at'                    => '',
            'voided_at'                 => '',
            'refunded_amount'           => 0.0,
            'refunded_at'               => '',
            'notes'                     => '',
            'metadata'                  => [],
            'created_at'                => '',
            'updated_at'                => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoice_number VARCHAR(50) NOT NULL,
            subscription_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'draft',
            type VARCHAR(30) NOT NULL DEFAULT 'invoice',
            gateway VARCHAR(50) NULL,
            gateway_invoice_id VARCHAR(191) NULL,
            gateway_payment_intent_id VARCHAR(191) NULL,
            subtotal DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            tax_amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            discount_amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            total DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            currency VARCHAR(10) NOT NULL DEFAULT 'USD',
            paid_at DATETIME NULL,
            due_at DATETIME NULL,
            voided_at DATETIME NULL,
            refunded_amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            refunded_at DATETIME NULL,
            notes LONGTEXT NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY invoice_number (invoice_number),
            KEY subscription_id (subscription_id),
            KEY user_id (user_id),
            KEY status (status),
            KEY paid_at (paid_at)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'invoice_number', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'subscription_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'user_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'status', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'type', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'gateway', static fn( $value ) => '' === (string) $value ? null : sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'gateway_invoice_id', static fn( $value ) => '' === (string) $value ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'gateway_payment_intent_id', static fn( $value ) => '' === (string) $value ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'subtotal', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'tax_amount', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'discount_amount', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'total', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'currency', static fn( $value ) => strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'paid_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'due_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'voided_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'refunded_amount', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'refunded_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'notes', static fn( $value ) => wp_kses_post( (string) $value ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                    = parent::normalize_row( $row );
        $row['subscription_id'] = (int) $row['subscription_id'];
        $row['user_id']         = (int) $row['user_id'];
        $row['subtotal']        = (float) $row['subtotal'];
        $row['tax_amount']      = (float) $row['tax_amount'];
        $row['discount_amount'] = (float) $row['discount_amount'];
        $row['total']           = (float) $row['total'];
        $row['refunded_amount'] = (float) $row['refunded_amount'];

        return $row;
    }
}
