<?php
/**
 * Billing payment methods table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaymentMethodsTable extends AbstractBillingTable {

    protected $table_name = 'subscriptionpro_payment_methods';

    protected $cache_group = 'subscriptionpro_payment_methods';

    protected array $required_columns = [ 'user_id', 'gateway', 'gateway_payment_method_id' ];

    protected array $json_columns = [ 'metadata' ];

    public function get_defaults(): array {
        return [
            'id'                        => 0,
            'user_id'                   => 0,
            'gateway'                   => 'manual',
            'gateway_customer_id'       => '',
            'gateway_payment_method_id' => '',
            'label'                     => '',
            'brand'                     => '',
            'last4'                     => '',
            'expiry_month'              => 0,
            'expiry_year'               => 0,
            'is_default'                => 0,
            'metadata'                  => [],
            'created_at'                => '',
            'updated_at'                => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            gateway VARCHAR(50) NOT NULL,
            gateway_customer_id VARCHAR(191) NULL,
            gateway_payment_method_id VARCHAR(191) NOT NULL,
            label VARCHAR(191) NULL,
            brand VARCHAR(50) NULL,
            last4 VARCHAR(4) NULL,
            expiry_month INT UNSIGNED NULL,
            expiry_year INT UNSIGNED NULL,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY gateway (gateway),
            KEY is_default (is_default),
            KEY gateway_payment_method_id (gateway_payment_method_id)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'user_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'gateway', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'gateway_customer_id', static fn( $value ) => '' === (string) $value ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'gateway_payment_method_id', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'label', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'brand', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'last4', static fn( $value ) => preg_replace( '/[^0-9]/', '', (string) $value ) );
        $this->field( $row, $data, 'expiry_month', static fn( $value ) => '' === (string) $value ? null : max( 1, min( 12, (int) $value ) ) );
        $this->field( $row, $data, 'expiry_year', static fn( $value ) => '' === (string) $value ? null : (int) $value );
        $this->field( $row, $data, 'is_default', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                = parent::normalize_row( $row );
        $row['user_id']     = (int) $row['user_id'];
        $row['expiry_month']= (int) $row['expiry_month'];
        $row['expiry_year'] = (int) $row['expiry_year'];
        $row['is_default']  = ! empty( $row['is_default'] );

        return $row;
    }
}
