<?php
/**
 * Affiliate referrals table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliateReferralsTable extends AbstractAffiliateTable {

    protected $table_name = 'subscriptionpro_affiliate_referrals';

    protected $cache_group = 'subscriptionpro_affiliate_referrals';

    protected array $required_columns = [ 'affiliate_id', 'invoice_id', 'subscription_id', 'commission_amount' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'id';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'                => 0,
            'affiliate_id'      => 0,
            'invoice_id'        => 0,
            'subscription_id'   => 0,
            'user_id'           => 0,
            'commission_type'   => 'percentage',
            'commission_rate'   => 0.0,
            'commission_base'   => 0.0,
            'commission_amount' => 0.0,
            'status'            => 'pending',
            'approved_at'       => '',
            'paid_at'           => '',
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
            invoice_id BIGINT UNSIGNED NOT NULL,
            subscription_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            commission_type VARCHAR(30) NOT NULL DEFAULT 'percentage',
            commission_rate DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
            commission_base DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            commission_amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            approved_at DATETIME NULL,
            paid_at DATETIME NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY affiliate_id (affiliate_id),
            KEY invoice_id (invoice_id),
            KEY subscription_id (subscription_id),
            KEY status (status)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'affiliate_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'invoice_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'subscription_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'user_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'commission_type', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'commission_rate', static fn( $value ) => round( (float) $value, 4 ) );
        $this->field( $row, $data, 'commission_base', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'commission_amount', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'status', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'approved_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'paid_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                      = parent::normalize_row( $row );
        $row['affiliate_id']      = (int) $row['affiliate_id'];
        $row['invoice_id']        = (int) $row['invoice_id'];
        $row['subscription_id']   = (int) $row['subscription_id'];
        $row['user_id']           = (int) $row['user_id'];
        $row['commission_rate']   = (float) $row['commission_rate'];
        $row['commission_base']   = (float) $row['commission_base'];
        $row['commission_amount'] = (float) $row['commission_amount'];

        return $row;
    }
}
