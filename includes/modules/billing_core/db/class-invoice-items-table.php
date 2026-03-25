<?php
/**
 * Billing invoice items table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class InvoiceItemsTable extends AbstractBillingTable {

    protected $table_name = 'subscriptionpro_invoice_items';

    protected $cache_group = 'subscriptionpro_invoice_items';

    protected array $required_columns = [ 'invoice_id', 'subscription_id', 'description' ];

    protected array $json_columns = [ 'metadata' ];

    public function get_defaults(): array {
        return [
            'id'              => 0,
            'invoice_id'      => 0,
            'subscription_id' => 0,
            'description'     => '',
            'quantity'        => 1.0,
            'unit_amount'     => 0.0,
            'total_amount'    => 0.0,
            'item_type'       => 'line_item',
            'reference_type'  => '',
            'reference_id'    => 0,
            'metadata'        => [],
            'created_at'      => '',
            'updated_at'      => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoice_id BIGINT UNSIGNED NOT NULL,
            subscription_id BIGINT UNSIGNED NOT NULL,
            description TEXT NOT NULL,
            quantity DECIMAL(18,6) NOT NULL DEFAULT 1.000000,
            unit_amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            total_amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            item_type VARCHAR(50) NOT NULL DEFAULT 'line_item',
            reference_type VARCHAR(50) NULL,
            reference_id BIGINT UNSIGNED NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY invoice_id (invoice_id),
            KEY subscription_id (subscription_id),
            KEY item_type (item_type)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'invoice_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'subscription_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'description', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'quantity', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'unit_amount', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'total_amount', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'item_type', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'reference_type', static fn( $value ) => '' === (string) $value ? null : sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'reference_id', static fn( $value ) => '' === (string) $value ? null : (int) $value );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                    = parent::normalize_row( $row );
        $row['invoice_id']      = (int) $row['invoice_id'];
        $row['subscription_id'] = (int) $row['subscription_id'];
        $row['reference_id']    = (int) $row['reference_id'];
        $row['quantity']        = (float) $row['quantity'];
        $row['unit_amount']     = (float) $row['unit_amount'];
        $row['total_amount']    = (float) $row['total_amount'];

        return $row;
    }
}
