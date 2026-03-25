<?php
/**
 * Affiliate clicks table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliateClicksTable extends AbstractAffiliateTable {

    protected $table_name = 'subscriptionpro_affiliate_clicks';

    protected $cache_group = 'subscriptionpro_affiliate_clicks';

    protected array $required_columns = [ 'affiliate_id', 'referral_code' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'id';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'              => 0,
            'affiliate_id'    => 0,
            'referral_code'   => '',
            'landing_url'     => '',
            'ip_hash'         => '',
            'user_agent_hash' => '',
            'converted_user_id'=> 0,
            'metadata'        => [],
            'created_at'      => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            affiliate_id BIGINT UNSIGNED NOT NULL,
            referral_code VARCHAR(100) NOT NULL,
            landing_url TEXT NULL,
            ip_hash VARCHAR(64) NULL,
            user_agent_hash VARCHAR(64) NULL,
            converted_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY affiliate_id (affiliate_id),
            KEY referral_code (referral_code),
            KEY converted_user_id (converted_user_id)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'affiliate_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'referral_code', static fn( $value ) => strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'landing_url', static fn( $value ) => esc_url_raw( (string) $value ) );
        $this->field( $row, $data, 'ip_hash', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'user_agent_hash', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'converted_user_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                      = parent::normalize_row( $row );
        $row['affiliate_id']      = (int) $row['affiliate_id'];
        $row['converted_user_id'] = (int) $row['converted_user_id'];

        return $row;
    }
}
