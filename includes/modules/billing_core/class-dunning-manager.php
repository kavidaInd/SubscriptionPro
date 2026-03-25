<?php
/**
 * Dunning management.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class DunningManager {

    private Plugin $plugin;

    private SubscriptionsTable $subscriptions;

    public function __construct( Plugin $plugin ) {
        $this->plugin        = $plugin;
        $this->subscriptions = new SubscriptionsTable();
    }

    public function run_dunning_cycle(): void {
        if ( ! $this->acquire_lock() ) {
            return;
        }

        $schedule      = $this->get_schedule();
        $now_timestamp = current_time( 'timestamp', true );
        $now_mysql     = gmdate( 'Y-m-d H:i:s', $now_timestamp );
        $past_due      = $this->subscriptions->find_where( [ 'status' => 'past_due' ], 500, 0 );
        try {
            foreach ( $past_due as $subscription ) {
                $metadata          = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
                $retry_count       = max( 0, (int) ( $metadata['dunning_retry_count'] ?? 0 ) );
                $first_failed_at   = $metadata['dunning_first_failed_at'] ?? $subscription['updated_at'] ?? $now_mysql;
                $first_failed_time = strtotime( (string) $first_failed_at ) ?: $now_timestamp;

                if ( $retry_count >= count( $schedule ) ) {
                    $this->subscriptions->update(
                        (int) $subscription['id'],
                        [
                            'status'       => 'cancelled',
                            'cancelled_at' => $now_mysql,
                            'metadata'     => array_merge(
                                $metadata,
                                [
                                    'dunning_retry_count'   => count( $schedule ),
                                    'dunning_next_retry_at' => null,
                                ]
                            ),
                        ]
                    );

                    do_action( BillingCoreModule::HOOK_SUBSCRIPTION_FAILED_FINAL, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ) );
                    continue;
                }

                $retry_day      = $schedule[ $retry_count ];
                $retry_due_time = strtotime( '+' . $retry_day . ' days', $first_failed_time );

                if ( $retry_due_time > $now_timestamp ) {
                    $metadata['dunning_first_failed_at'] = gmdate( 'Y-m-d H:i:s', $first_failed_time );
                    $metadata['dunning_next_retry_at']   = gmdate( 'Y-m-d H:i:s', $retry_due_time );
                    $this->subscriptions->update( (int) $subscription['id'], [ 'metadata' => $metadata ] );
                    continue;
                }

                $metadata['dunning_retry_count']     = $retry_count + 1;
                $metadata['dunning_first_failed_at'] = gmdate( 'Y-m-d H:i:s', $first_failed_time );
                $metadata['dunning_next_retry_at']   = isset( $schedule[ $retry_count + 1 ] )
                    ? gmdate( 'Y-m-d H:i:s', strtotime( '+' . $schedule[ $retry_count + 1 ] . ' days', $first_failed_time ) )
                    : null;

                $this->subscriptions->update( (int) $subscription['id'], [ 'metadata' => $metadata ] );

                do_action( 'subscriptionpro/billing/retry_payment', (int) $subscription['id'], $subscription, $metadata );
                do_action(
                    'subscriptionpro/mail/send',
                    'dunning_retry_' . ( $retry_count + 1 ),
                    (int) $subscription['user_id'],
                    [
                        'subscription_id' => (int) $subscription['id'],
                        'retry_count'     => $retry_count + 1,
                        'next_retry_at'   => $metadata['dunning_next_retry_at'],
                    ]
                );

                if ( $metadata['dunning_retry_count'] >= count( $schedule ) ) {
                    $this->subscriptions->update(
                        (int) $subscription['id'],
                        [
                            'status'       => 'cancelled',
                            'cancelled_at' => $now_mysql,
                            'metadata'     => $metadata,
                        ]
                    );

                    do_action( BillingCoreModule::HOOK_SUBSCRIPTION_FAILED_FINAL, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ) );
                }
            }
        } finally {
            $this->release_lock();
        }
    }

    private function get_schedule(): array {
        $raw = (string) $this->plugin->settings->get_option( 'billing_dunning_schedule', '3,7,14,21' );
        $days = array_values(
            array_filter(
                array_map(
                    'absint',
                    preg_split( '/\s*,\s*/', $raw ) ?: []
                ),
                static fn( int $day ): bool => $day > 0
            )
        );

        return empty( $days ) ? [ 3, 7, 14, 21 ] : $days;
    }

    private function acquire_lock(): bool {
        global $wpdb;

        $result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', 'subscriptionpro_dunning_cycle' ) );

        return '1' === (string) $result || 1 === (int) $result;
    }

    private function release_lock(): void {
        global $wpdb;

        $wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', 'subscriptionpro_dunning_cycle' ) );
    }
}
