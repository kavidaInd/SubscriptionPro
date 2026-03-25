<?php
/**
 * Content access rule evaluator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\content_access\db\AccessRulesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AccessRuleEvaluator {

    private Plugin $plugin;

    private AccessRulesTable $rules_table;

    private SubscriptionsTable $subscriptions_table;

    public function __construct( Plugin $plugin ) {
        $this->plugin              = $plugin;
        $this->rules_table         = new AccessRulesTable();
        $this->subscriptions_table = new SubscriptionsTable();
    }

    public function can_access( int $content_id, string $content_type, int $user_id ): bool {
        $cache_key = 'subscriptionpro_access_' . $user_id . '_' . $content_id;
        $cached    = wp_cache_get( $cache_key, 'subscriptionpro_content_access' );

        if ( false !== $cached ) {
            return (bool) $cached;
        }

        $rules = $this->get_matching_rules( $content_id, $content_type );

        if ( empty( $rules ) ) {
            wp_cache_set( $cache_key, true, 'subscriptionpro_content_access' );
            return true;
        }

        $active_subscriptions = $this->get_user_active_subscriptions( $user_id );
        $plan_ids             = array_values(
            array_unique(
                array_filter(
                    array_map(
                        static fn( array $subscription ): int => (int) ( $subscription['plan_id'] ?? 0 ),
                        $active_subscriptions
                    )
                )
            )
        );

        foreach ( $rules as $rule ) {
            $required_plan_ids = array_values( array_filter( array_map( 'absint', (array) ( $rule['plan_ids'] ?? [] ) ) ) );

            if ( empty( $required_plan_ids ) ) {
                wp_cache_set( $cache_key, true, 'subscriptionpro_content_access' );
                return true;
            }

            if ( array_intersect( $required_plan_ids, $plan_ids ) && $this->passes_drip_delay( $rule, $active_subscriptions ) ) {
                wp_cache_set( $cache_key, true, 'subscriptionpro_content_access' );
                return true;
            }
        }

        wp_cache_set( $cache_key, false, 'subscriptionpro_content_access' );
        return false;
    }

    public function get_matching_rules( int $content_id, string $content_type ): array {
        $rules = $this->rules_table->find_where(
            [
                'content_type' => sanitize_key( $content_type ),
                'is_active'    => 1,
            ],
            500,
            0
        );

        $matches = [];

        foreach ( $rules as $rule ) {
            $rule_content_ids = array_values( array_filter( array_map( 'absint', (array) ( $rule['content_ids'] ?? [] ) ) ) );

            if ( empty( $rule_content_ids ) || in_array( $content_id, $rule_content_ids, true ) ) {
                $matches[] = $rule;
            }
        }

        usort(
            $matches,
            static function ( array $left, array $right ): int {
                return (int) ( $left['priority'] ?? 0 ) <=> (int) ( $right['priority'] ?? 0 );
            }
        );

        return $matches;
    }

    public function get_user_active_plan_ids( int $user_id ): array {
        return array_values(
            array_unique(
                array_filter(
                    array_map(
                        static fn( array $subscription ): int => (int) ( $subscription['plan_id'] ?? 0 ),
                        $this->get_user_active_subscriptions( $user_id )
                    )
                )
            )
        );
    }

    public function get_drip_unlock_details( int $content_id, string $content_type, int $user_id ): ?array {
        if ( $user_id <= 0 ) {
            return null;
        }

        $rules                = $this->get_matching_rules( $content_id, $content_type );
        $active_subscriptions = $this->get_user_active_subscriptions( $user_id );

        if ( empty( $rules ) || empty( $active_subscriptions ) ) {
            return null;
        }

        foreach ( $rules as $rule ) {
            $metadata        = is_array( $rule['metadata'] ?? null ) ? $rule['metadata'] : [];
            $drip_delay_days = isset( $metadata['drip_delay_days'] ) ? max( 0, (int) $metadata['drip_delay_days'] ) : 0;
            $required_plan_ids = array_values( array_filter( array_map( 'absint', (array) ( $rule['plan_ids'] ?? [] ) ) ) );

            if ( $drip_delay_days <= 0 || empty( $required_plan_ids ) ) {
                continue;
            }

            foreach ( $active_subscriptions as $subscription ) {
                if ( ! in_array( (int) ( $subscription['plan_id'] ?? 0 ), $required_plan_ids, true ) ) {
                    continue;
                }

                $anchor = $this->get_subscription_access_anchor( $subscription );

                if ( ! $anchor ) {
                    continue;
                }

                $unlock_at = strtotime( '+' . $drip_delay_days . ' days', $anchor );

                if ( ! $unlock_at || $unlock_at <= time() ) {
                    continue;
                }

                return [
                    'unlock_at'         => gmdate( 'Y-m-d H:i:s', $unlock_at ),
                    'seconds_remaining' => max( 0, $unlock_at - time() ),
                    'days_remaining'    => (int) ceil( max( 0, $unlock_at - time() ) / DAY_IN_SECONDS ),
                    'rule'              => $rule,
                    'subscription'      => $subscription,
                ];
            }
        }

        return null;
    }

    private function get_user_active_subscriptions( int $user_id ): array {
        if ( $user_id <= 0 ) {
            return [];
        }

        $subscriptions = $this->subscriptions_table->find_where(
            [
                'user_id' => $user_id,
            ],
            200,
            0
        );

        $active_subscriptions = [];

        foreach ( $subscriptions as $subscription ) {
            if ( in_array( (string) ( $subscription['status'] ?? '' ), [ 'active', 'trialing' ], true ) ) {
                $active_subscriptions[] = $subscription;
            }
        }

        return $active_subscriptions;
    }

    private function passes_drip_delay( array $rule, array $active_subscriptions ): bool {
        $metadata        = is_array( $rule['metadata'] ?? null ) ? $rule['metadata'] : [];
        $drip_delay_days = isset( $metadata['drip_delay_days'] ) ? max( 0, (int) $metadata['drip_delay_days'] ) : 0;

        if ( $drip_delay_days <= 0 ) {
            return true;
        }

        $required_plan_ids = array_values( array_filter( array_map( 'absint', (array) ( $rule['plan_ids'] ?? [] ) ) ) );

        foreach ( $active_subscriptions as $subscription ) {
            if ( ! in_array( (int) ( $subscription['plan_id'] ?? 0 ), $required_plan_ids, true ) ) {
                continue;
            }

            $anchor = $this->get_subscription_access_anchor( $subscription );

            if ( ! $anchor ) {
                continue;
            }

            if ( strtotime( '+' . $drip_delay_days . ' days', $anchor ) <= time() ) {
                return true;
            }
        }

        return false;
    }

    private function get_subscription_access_anchor( array $subscription ): int {
        $candidates = [
            (string) ( $subscription['trial_start'] ?? '' ),
            (string) ( $subscription['current_period_start'] ?? '' ),
            (string) ( $subscription['created_at'] ?? '' ),
        ];

        foreach ( $candidates as $candidate ) {
            if ( '' === $candidate ) {
                continue;
            }

            $timestamp = strtotime( $candidate );

            if ( $timestamp ) {
                return $timestamp;
            }
        }

        return 0;
    }
}
