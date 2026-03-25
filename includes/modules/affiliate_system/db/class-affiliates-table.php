<?php
/**
 * Affiliates table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliatesTable extends AbstractAffiliateTable {

    protected $table_name = 'subscriptionpro_affiliates';

    protected $cache_group = 'subscriptionpro_affiliates';

    protected array $required_columns = [ 'user_id', 'referral_code' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'id';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'               => 0,
            'user_id'          => 0,
            'referral_code'    => '',
            'status'           => 'pending',
            'commission_type'  => 'percentage',
            'commission_rate'  => 20.0,
            'cookie_days'      => 30,
            'payout_email'     => '',
            'total_paid'       => 0.0,
            'total_unpaid'     => 0.0,
            'metadata'         => [],
            'created_at'       => '',
            'updated_at'       => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            referral_code VARCHAR(100) NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            commission_type VARCHAR(30) NOT NULL DEFAULT 'percentage',
            commission_rate DECIMAL(10,4) NOT NULL DEFAULT 20.0000,
            cookie_days INT UNSIGNED NOT NULL DEFAULT 30,
            payout_email VARCHAR(191) NULL,
            total_paid DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            total_unpaid DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY referral_code (referral_code),
            KEY user_id (user_id),
            KEY status (status)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'user_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'referral_code', static fn( $value ) => strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'status', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'commission_type', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'commission_rate', static fn( $value ) => round( (float) $value, 4 ) );
        $this->field( $row, $data, 'cookie_days', static fn( $value ) => max( 1, (int) $value ) );
        $this->field( $row, $data, 'payout_email', static fn( $value ) => sanitize_email( (string) $value ) );
        $this->field( $row, $data, 'total_paid', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'total_unpaid', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                    = parent::normalize_row( $row );
        $row['user_id']         = (int) $row['user_id'];
        $row['commission_rate'] = (float) $row['commission_rate'];
        $row['cookie_days']     = (int) $row['cookie_days'];
        $row['total_paid']      = (float) $row['total_paid'];
        $row['total_unpaid']    = (float) $row['total_unpaid'];

        return $row;
    }
}
