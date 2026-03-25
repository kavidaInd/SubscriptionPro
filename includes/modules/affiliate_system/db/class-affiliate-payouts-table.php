<?php
/**
 * Affiliate payouts table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliatePayoutsTable extends AbstractAffiliateTable {

    protected $table_name = 'subscriptionpro_affiliate_payouts';

    protected $cache_group = 'subscriptionpro_affiliate_payouts';

    protected array $required_columns = [ 'affiliate_id', 'amount', 'status' ];

    protected array $json_columns = [ 'referral_ids', 'metadata' ];

    protected string $default_orderby = 'id';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'                => 0,
            'affiliate_id'      => 0,
            'amount'            => 0.0,
            'currency'          => 'USD',
            'payment_reference' => '',
            'status'            => 'pending',
            'referral_ids'      => [],
            'requested_at'      => '',
            'processed_at'      => '',
            'metadata'          => [],
            'created_at'        => '',
            'updated_at'        => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            affiliate_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            currency VARCHAR(10) NOT NULL DEFAULT 'USD',
            payment_reference VARCHAR(191) NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            referral_ids LONGTEXT NULL,
            requested_at DATETIME NULL,
            processed_at DATETIME NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY affiliate_id (affiliate_id),
            KEY status (status)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'affiliate_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'amount', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'currency', static fn( $value ) => strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'payment_reference', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'status', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'referral_ids', static fn( $value ) => array_values( array_filter( array_map( 'absint', is_array( $value ) ? $value : [] ) ) ) );
        $this->field( $row, $data, 'requested_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'processed_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                 = parent::normalize_row( $row );
        $row['affiliate_id'] = (int) $row['affiliate_id'];
        $row['amount']       = (float) $row['amount'];

        return $row;
    }
}
