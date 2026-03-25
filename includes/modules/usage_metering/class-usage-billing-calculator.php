<?php
/**
 * Usage billing calculator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\usage_metering;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\usage_metering\db\UsageLimitsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UsageBillingCalculator {

    private Plugin $plugin;

    private UsageRecorder $recorder;

    private SubscriptionsTable $subscriptions;

    private PlansTable $plans;

    private UsageLimitsTable $limits;

    public function __construct( Plugin $plugin, UsageRecorder $recorder ) {
        $this->plugin        = $plugin;
        $this->recorder      = $recorder;
        $this->subscriptions = new SubscriptionsTable();
        $this->plans         = new PlansTable();
        $this->limits        = new UsageLimitsTable();
    }

    public function calculate_overage( int $subscription_id, string $billing_period_start, string $billing_period_end ): array {
        $subscription = $this->subscriptions->find( $subscription_id );

        if ( ! $subscription ) {
            return [];
        }

        $plan_id      = (int) ( $subscription['plan_id'] ?? 0 );
        $plan         = $this->plans->find( $plan_id );
        $limit_rows   = $this->limits->find_where( [ 'plan_id' => $plan_id ], 500, 0 );
        $overages     = [];

        foreach ( $limit_rows as $limit ) {
            $metric_key = (string) ( $limit['metric_key'] ?? '' );

            if ( '' === $metric_key ) {
                continue;
            }

            $usage_total = $this->recorder->get_usage_in_period(
                $subscription_id,
                $metric_key,
                $billing_period_start,
                $billing_period_end,
                true
            );

            $included   = max( 0, (int) ( $limit['included_quantity'] ?? 0 ) );
            $soft_limit = max( 0, (int) ( $limit['soft_limit'] ?? 0 ) );
            $hard_limit = max( 0, (int) ( $limit['hard_limit'] ?? 0 ) );

            if ( $soft_limit > 0 && $usage_total > $soft_limit ) {
                do_action( 'subscriptionpro/usage/soft_limit_warning', $subscription_id, $metric_key, $usage_total, $limit );
            }

            if ( $hard_limit > 0 && $usage_total > $hard_limit ) {
                do_action( 'subscriptionpro/usage/hard_limit_reached', $subscription_id, $metric_key, $usage_total, $limit );
            }

            $overage_units = max( 0, $usage_total - $included );

            if ( $overage_units <= 0 ) {
                continue;
            }

            $unit_price = (float) ( $limit['overage_unit_price'] ?? 0 );
            $total      = round( $overage_units * $unit_price, 6 );

            $overages[] = [
                'metric_key'     => $metric_key,
                'overage_units'  => $overage_units,
                'unit_price'     => $unit_price,
                'total'          => $total,
                'description'    => sprintf(
                    /* translators: 1: plan name, 2: usage metric */
                    __( '%1$s overage: %2$s', 'subscriptionpro' ),
                    (string) ( $plan['name'] ?? __( 'Subscription', 'subscriptionpro' ) ),
                    ucwords( str_replace( '_', ' ', $metric_key ) )
                ),
            ];
        }

        return $overages;
    }
}
