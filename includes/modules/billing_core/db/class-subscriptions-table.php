<?php
/**
 * Billing subscriptions table.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\db;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriptionsTable extends AbstractBillingTable {

    protected $table_name = 'subscriptionpro_subscriptions';

    protected $cache_group = 'subscriptionpro_subscriptions';

    protected array $required_columns = [ 'user_id', 'plan_id' ];

    protected array $json_columns = [ 'metadata' ];

    protected string $default_orderby = 'id';

    protected string $default_order = 'DESC';

    public function get_defaults(): array {
        return [
            'id'                      => 0,
            'user_id'                 => 0,
            'plan_id'                 => 0,
            'status'                  => 'incomplete',
            'gateway'                 => 'manual',
            'gateway_customer_id'     => '',
            'gateway_subscription_id' => '',
            'discount_id'             => 0,
            'amount'                  => 0.0,
            'currency'                => 'USD',
            'current_period_start'    => '',
            'current_period_end'      => '',
            'trial_start'             => '',
            'trial_end'               => '',
            'cancel_at_period_end'    => 0,
            'cancelled_at'            => '',
            'pause_start'             => '',
            'pause_end'               => '',
            'metadata'                => [],
            'created_at'              => '',
            'updated_at'              => '',
        ];
    }

    public function get_create_sql(): string {
        global $wpdb;

        return "CREATE TABLE {$this->get_table_name()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            plan_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'incomplete',
            gateway VARCHAR(50) NOT NULL DEFAULT 'manual',
            gateway_customer_id VARCHAR(191) NULL,
            gateway_subscription_id VARCHAR(191) NULL,
            discount_id BIGINT UNSIGNED NULL,
            amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            currency VARCHAR(10) NOT NULL DEFAULT 'USD',
            current_period_start DATETIME NULL,
            current_period_end DATETIME NULL,
            trial_start DATETIME NULL,
            trial_end DATETIME NULL,
            cancel_at_period_end TINYINT(1) NOT NULL DEFAULT 0,
            cancelled_at DATETIME NULL,
            pause_start DATETIME NULL,
            pause_end DATETIME NULL,
            metadata LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY plan_id (plan_id),
            KEY status (status),
            KEY gateway (gateway),
            KEY gateway_subscription_id (gateway_subscription_id)
        ) {$wpdb->get_charset_collate()};";
    }

    protected function sanitize_row( array $data ): array {
        $row = [];

        $this->field( $row, $data, 'user_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'plan_id', static fn( $value ) => (int) $value );
        $this->field( $row, $data, 'status', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'gateway', static fn( $value ) => sanitize_key( (string) $value ) );
        $this->field( $row, $data, 'gateway_customer_id', static fn( $value ) => '' === (string) $value ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'gateway_subscription_id', static fn( $value ) => '' === (string) $value ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'discount_id', static fn( $value ) => '' === (string) $value ? null : (int) $value );
        $this->field( $row, $data, 'amount', static fn( $value ) => round( (float) $value, 6 ) );
        $this->field( $row, $data, 'currency', static fn( $value ) => strtoupper( sanitize_text_field( (string) $value ) ) );
        $this->field( $row, $data, 'current_period_start', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'current_period_end', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'trial_start', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'trial_end', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'cancel_at_period_end', static fn( $value ) => empty( $value ) ? 0 : 1 );
        $this->field( $row, $data, 'cancelled_at', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'pause_start', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'pause_end', static fn( $value ) => empty( $value ) ? null : sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'metadata', static fn( $value ) => is_array( $value ) ? $value : [] );
        $this->field( $row, $data, 'created_at', static fn( $value ) => sanitize_text_field( (string) $value ) );
        $this->field( $row, $data, 'updated_at', static fn( $value ) => sanitize_text_field( (string) $value ) );

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row                         = parent::normalize_row( $row );
        $row['user_id']              = (int) $row['user_id'];
        $row['plan_id']              = (int) $row['plan_id'];
        $row['discount_id']          = (int) $row['discount_id'];
        $row['amount']               = (float) $row['amount'];
        $row['cancel_at_period_end'] = ! empty( $row['cancel_at_period_end'] );

        return $row;
    }
}
