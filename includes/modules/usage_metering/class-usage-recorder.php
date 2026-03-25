<?php
/**
 * Usage recorder service.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\usage_metering;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\usage_metering\db\UsageRecordsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UsageRecorder {

    private Plugin $plugin;

    private UsageRecordsTable $records;

    private SubscriptionsTable $subscriptions;

    public function __construct( Plugin $plugin ) {
        $this->plugin        = $plugin;
        $this->records       = new UsageRecordsTable();
        $this->subscriptions = new SubscriptionsTable();
    }

    public function record( int $subscription_id, string $metric_key, int $quantity, array $metadata = [] ): bool {
        $subscription = $this->subscriptions->find( $subscription_id );
        $metric_key   = sanitize_key( $metric_key );

        if ( ! $subscription || '' === $metric_key || $quantity <= 0 ) {
            return false;
        }

        $period_start = (string) ( $subscription['current_period_start'] ?? '' );
        $period_end   = (string) ( $subscription['current_period_end'] ?? '' );

        if ( '' === $period_start || '' === $period_end ) {
            return false;
        }

        $record_id = $this->records->insert(
            [
                'subscription_id' => $subscription_id,
                'metric_key'      => $metric_key,
                'quantity'        => $quantity,
                'period_start'    => $period_start,
                'period_end'      => $period_end,
                'billed'          => 0,
                'metadata'        => array_merge(
                    [
                        'recorded_via' => 'usage_metering',
                    ],
                    $metadata
                ),
                'created_at'      => current_time( 'mysql' ),
                'updated_at'      => current_time( 'mysql' ),
            ]
        );

        return $record_id > 0;
    }

    public function get_current_usage( int $subscription_id, string $metric_key ): int {
        $subscription = $this->subscriptions->find( $subscription_id );

        if ( ! $subscription ) {
            return 0;
        }

        return $this->get_usage_in_period(
            $subscription_id,
            $metric_key,
            (string) ( $subscription['current_period_start'] ?? '' ),
            (string) ( $subscription['current_period_end'] ?? '' ),
            true
        );
    }

    public function get_usage_in_period( int $subscription_id, string $metric_key, string $period_start, string $period_end, bool $unbilled_only = false ): int {
        $metric_key = sanitize_key( $metric_key );

        if ( $subscription_id <= 0 || '' === $metric_key || '' === $period_start || '' === $period_end ) {
            return 0;
        }

        $rows = $this->records->find_where(
            [
                'subscription_id' => $subscription_id,
                'metric_key'      => $metric_key,
            ],
            5000,
            0
        );

        $total = 0;

        foreach ( $rows as $row ) {
            if ( (string) $row['period_start'] !== $period_start || (string) $row['period_end'] !== $period_end ) {
                continue;
            }

            if ( $unbilled_only && ! empty( $row['billed'] ) ) {
                continue;
            }

            $total += (int) ( $row['quantity'] ?? 0 );
        }

        return $total;
    }

    public function mark_period_billed( int $subscription_id, string $period_start, string $period_end ): void {
        $rows = $this->records->find_where(
            [
                'subscription_id' => $subscription_id,
            ],
            5000,
            0
        );

        foreach ( $rows as $row ) {
            if ( (string) $row['period_start'] !== $period_start || (string) $row['period_end'] !== $period_end ) {
                continue;
            }

            if ( ! empty( $row['billed'] ) ) {
                continue;
            }

            $this->records->update(
                (int) $row['id'],
                [
                    'billed'     => 1,
                    'updated_at' => current_time( 'mysql' ),
                ]
            );
        }
    }

    public function get_records(): UsageRecordsTable {
        return $this->records;
    }
}
