<?php
/**
 * Metrics calculator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\reports_analytics;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MetricsCalculator {

    private Plugin $plugin;

    private SubscriptionsTable $subscriptions;

    private PlansTable $plans;

    private InvoicesTable $invoices;

    public function __construct( Plugin $plugin ) {
        $this->plugin        = $plugin;
        $this->subscriptions = new SubscriptionsTable();
        $this->plans         = new PlansTable();
        $this->invoices      = new InvoicesTable();
    }

    public function calculate_mrr( \DateTime $date ): float {
        $subscriptions = $this->subscriptions->find_where( [], 5000, 0 );
        $target_ts     = $date->getTimestamp();
        $mrr           = 0.0;

        foreach ( $subscriptions as $subscription ) {
            if ( ! in_array( (string) ( $subscription['status'] ?? '' ), [ 'active', 'trialing', 'past_due', 'paused' ], true ) ) {
                continue;
            }

            $created_ts = strtotime( (string) ( $subscription['created_at'] ?? '' ) );
            $cancelled_ts = ! empty( $subscription['cancelled_at'] ) ? strtotime( (string) $subscription['cancelled_at'] ) : null;

            if ( $created_ts && $created_ts > $target_ts ) {
                continue;
            }

            if ( $cancelled_ts && $cancelled_ts < $target_ts ) {
                continue;
            }

            $mrr += $this->normalize_monthly_amount( $subscription );
        }

        return round( $mrr, 2 );
    }

    public function calculate_churn_rate( \DateTime $period_start, \DateTime $period_end ): float {
        $subscriptions = $this->subscriptions->find_where( [], 5000, 0 );
        $start_ts      = $period_start->getTimestamp();
        $end_ts        = $period_end->getTimestamp();
        $active_start  = 0;
        $cancelled     = 0;

        foreach ( $subscriptions as $subscription ) {
            $created_ts   = strtotime( (string) ( $subscription['created_at'] ?? '' ) );
            $cancelled_ts = ! empty( $subscription['cancelled_at'] ) ? strtotime( (string) $subscription['cancelled_at'] ) : null;

            if ( $created_ts && $created_ts <= $start_ts && ( ! $cancelled_ts || $cancelled_ts > $start_ts ) ) {
                ++$active_start;
            }

            if ( $cancelled_ts && $cancelled_ts >= $start_ts && $cancelled_ts <= $end_ts ) {
                ++$cancelled;
            }
        }

        if ( $active_start <= 0 ) {
            return 0.0;
        }

        return round( $cancelled / $active_start, 4 );
    }

    public function calculate_ltv( int $plan_id ): float {
        $subscriptions = $this->subscriptions->find_where( [ 'plan_id' => $plan_id ], 5000, 0 );
        $plan          = $this->plans->find( $plan_id );
        $monthly       = $plan ? $this->normalize_monthly_plan_amount( $plan ) : 0.0;
        $lengths       = [];

        foreach ( $subscriptions as $subscription ) {
            if ( empty( $subscription['cancelled_at'] ) ) {
                continue;
            }

            $created_ts   = strtotime( (string) ( $subscription['created_at'] ?? '' ) );
            $cancelled_ts = strtotime( (string) ( $subscription['cancelled_at'] ?? '' ) );

            if ( ! $created_ts || ! $cancelled_ts || $cancelled_ts <= $created_ts ) {
                continue;
            }

            $lengths[] = ( $cancelled_ts - $created_ts ) / DAY_IN_SECONDS / 30;
        }

        if ( $monthly <= 0 || empty( $lengths ) ) {
            return 0.0;
        }

        return round( $monthly * ( array_sum( $lengths ) / count( $lengths ) ), 2 );
    }

    public function calculate_trial_conversion_rate( \DateTime $period_start, \DateTime $period_end ): float {
        $subscriptions = $this->subscriptions->find_where( [], 5000, 0 );
        $start_ts      = $period_start->getTimestamp();
        $end_ts        = $period_end->getTimestamp();
        $trials        = 0;
        $converted     = 0;

        foreach ( $subscriptions as $subscription ) {
            $trial_start = ! empty( $subscription['trial_start'] ) ? strtotime( (string) $subscription['trial_start'] ) : null;

            if ( ! $trial_start || $trial_start < $start_ts || $trial_start > $end_ts ) {
                continue;
            }

            ++$trials;

            if ( in_array( (string) ( $subscription['status'] ?? '' ), [ 'active', 'past_due', 'paused' ], true ) ) {
                ++$converted;
            }
        }

        if ( $trials <= 0 ) {
            return 0.0;
        }

        return round( $converted / $trials, 4 );
    }

    public function get_cohort_data( int $months_back = 12 ): array {
        $subscriptions = $this->subscriptions->find_where( [], 5000, 0 );
        $months_back   = max( 1, $months_back );
        $cohorts       = [];

        foreach ( $subscriptions as $subscription ) {
            $created_ts = strtotime( (string) ( $subscription['created_at'] ?? '' ) );

            if ( ! $created_ts ) {
                continue;
            }

            $cohort_month = gmdate( 'Y-m', $created_ts );
            $months_ago   = ( (int) gmdate( 'Y' ) - (int) gmdate( 'Y', $created_ts ) ) * 12 + ( (int) gmdate( 'n' ) - (int) gmdate( 'n', $created_ts ) );

            if ( $months_ago >= $months_back ) {
                continue;
            }

            if ( ! isset( $cohorts[ $cohort_month ] ) ) {
                $cohorts[ $cohort_month ] = [
                    'size'  => 0,
                    'cells' => [],
                ];
            }

            ++$cohorts[ $cohort_month ]['size'];
        }

        foreach ( $cohorts as $cohort_month => &$cohort ) {
            for ( $month_index = 0; $month_index < $months_back; $month_index++ ) {
                $retained = 0;

                foreach ( $subscriptions as $subscription ) {
                    $created_ts = strtotime( (string) ( $subscription['created_at'] ?? '' ) );

                    if ( ! $created_ts || gmdate( 'Y-m', $created_ts ) !== $cohort_month ) {
                        continue;
                    }

                    $check_ts = strtotime( '+' . $month_index . ' months', strtotime( $cohort_month . '-01' ) );
                    $cancelled_ts = ! empty( $subscription['cancelled_at'] ) ? strtotime( (string) $subscription['cancelled_at'] ) : null;

                    if ( ! $cancelled_ts || $cancelled_ts >= $check_ts ) {
                        ++$retained;
                    }
                }

                $cohort['cells'][ $month_index ] = $cohort['size'] > 0 ? round( ( $retained / $cohort['size'] ) * 100, 1 ) : 0.0;
            }
        }

        ksort( $cohorts );

        return $cohorts;
    }

    public function get_revenue_by_month( int $months = 12 ): array {
        $invoices = $this->invoices->find_where( [ 'status' => 'paid' ], 5000, 0 );
        $months   = max( 1, $months );
        $series   = [];

        for ( $offset = $months - 1; $offset >= 0; --$offset ) {
            $month = gmdate( 'Y-m', strtotime( '-' . $offset . ' months' ) );
            $series[ $month ] = 0.0;
        }

        foreach ( $invoices as $invoice ) {
            $paid_ts = ! empty( $invoice['paid_at'] ) ? strtotime( (string) $invoice['paid_at'] ) : null;

            if ( ! $paid_ts ) {
                continue;
            }

            $month = gmdate( 'Y-m', $paid_ts );

            if ( isset( $series[ $month ] ) ) {
                $series[ $month ] += (float) ( $invoice['total'] ?? 0 );
            }
        }

        return array_map( static fn( float $value ): float => round( $value, 2 ), $series );
    }

    public function get_daily_revenue( int $days = 90 ): array {
        $invoices = $this->invoices->find_where( [ 'status' => 'paid' ], 5000, 0 );
        $days     = max( 1, $days );
        $series   = [];

        for ( $offset = $days - 1; $offset >= 0; --$offset ) {
            $day = gmdate( 'Y-m-d', strtotime( '-' . $offset . ' days' ) );
            $series[ $day ] = 0.0;
        }

        foreach ( $invoices as $invoice ) {
            $paid_ts = ! empty( $invoice['paid_at'] ) ? strtotime( (string) $invoice['paid_at'] ) : null;

            if ( ! $paid_ts ) {
                continue;
            }

            $day = gmdate( 'Y-m-d', $paid_ts );

            if ( isset( $series[ $day ] ) ) {
                $series[ $day ] += (float) ( $invoice['total'] ?? 0 );
            }
        }

        return array_map( static fn( float $value ): float => round( $value, 2 ), $series );
    }

    public function get_revenue_by_plan( ?\DateTime $start = null, ?\DateTime $end = null ): array {
        $invoices = $this->invoices->find_where( [ 'status' => 'paid' ], 5000, 0 );
        $plans    = $this->plans->find_where( [], 500, 0 );
        $map      = [];

        foreach ( $plans as $plan ) {
            $map[ (int) $plan['id'] ] = [
                'name'    => (string) $plan['name'],
                'gross'   => 0.0,
                'refunds' => 0.0,
                'net'     => 0.0,
            ];
        }

        $start_ts = $start ? $start->getTimestamp() : null;
        $end_ts   = $end ? $end->getTimestamp() : null;

        foreach ( $invoices as $invoice ) {
            $paid_ts = ! empty( $invoice['paid_at'] ) ? strtotime( (string) $invoice['paid_at'] ) : null;

            if ( ! $paid_ts ) {
                continue;
            }

            if ( $start_ts && $paid_ts < $start_ts ) {
                continue;
            }

            if ( $end_ts && $paid_ts > $end_ts ) {
                continue;
            }

            $subscription = $this->subscriptions->find( (int) ( $invoice['subscription_id'] ?? 0 ) );
            $plan_id      = (int) ( $subscription['plan_id'] ?? 0 );

            if ( ! isset( $map[ $plan_id ] ) ) {
                $map[ $plan_id ] = [
                    'name'    => __( 'Unknown Plan', 'subscriptionpro' ),
                    'gross'   => 0.0,
                    'refunds' => 0.0,
                    'net'     => 0.0,
                ];
            }

            $total = (float) ( $invoice['total'] ?? 0 );
            $map[ $plan_id ]['gross'] += $total > 0 ? $total : 0;
            $map[ $plan_id ]['refunds'] += $total < 0 ? abs( $total ) : 0;
            $map[ $plan_id ]['net'] += $total;
        }

        return $map;
    }

    public function get_subscriber_growth_series( int $months = 12 ): array {
        $subscriptions = $this->subscriptions->find_where( [], 5000, 0 );
        $months        = max( 1, $months );
        $series        = [];

        for ( $offset = $months - 1; $offset >= 0; --$offset ) {
            $month = gmdate( 'Y-m', strtotime( '-' . $offset . ' months' ) );
            $series[ $month ] = [
                'new'       => 0,
                'cancelled' => 0,
                'net'       => 0,
            ];
        }

        foreach ( $subscriptions as $subscription ) {
            $created_ts = strtotime( (string) ( $subscription['created_at'] ?? '' ) );
            if ( $created_ts ) {
                $month = gmdate( 'Y-m', $created_ts );

                if ( isset( $series[ $month ] ) ) {
                    ++$series[ $month ]['new'];
                }
            }

            if ( ! empty( $subscription['cancelled_at'] ) ) {
                $cancelled_ts = strtotime( (string) $subscription['cancelled_at'] );

                if ( $cancelled_ts ) {
                    $month = gmdate( 'Y-m', $cancelled_ts );

                    if ( isset( $series[ $month ] ) ) {
                        ++$series[ $month ]['cancelled'];
                    }
                }
            }
        }

        foreach ( $series as &$row ) {
            $row['net'] = $row['new'] - $row['cancelled'];
        }

        return $series;
    }

    public function get_country_distribution(): array {
        $subscriptions = $this->subscriptions->find_where( [], 5000, 0 );
        $countries     = [];

        foreach ( $subscriptions as $subscription ) {
            $user_id = (int) ( $subscription['user_id'] ?? 0 );

            if ( $user_id <= 0 ) {
                continue;
            }

            $country = strtoupper( (string) get_user_meta( $user_id, 'billing_country', true ) );

            if ( '' === $country ) {
                $country = strtoupper( (string) get_user_meta( $user_id, 'country', true ) );
            }

            if ( '' === $country ) {
                $country = __( 'Unknown', 'subscriptionpro' );
            }

            $countries[ $country ] = ( $countries[ $country ] ?? 0 ) + 1;
        }

        arsort( $countries );

        return $countries;
    }

    public function get_snapshot_metrics_for_today(): array {
        $today       = new \DateTimeImmutable( 'today', new \DateTimeZone( 'UTC' ) );
        $start_month = new \DateTimeImmutable( gmdate( 'Y-m-01 00:00:00' ), new \DateTimeZone( 'UTC' ) );
        $yesterday   = $today->modify( '-1 day' );
        $today_start = $today->setTime( 0, 0, 0 );
        $today_end   = $today->setTime( 23, 59, 59 );
        $subscriptions = $this->subscriptions->find_where( [], 5000, 0 );
        $active = 0;
        $new_today = 0;

        foreach ( $subscriptions as $subscription ) {
            if ( in_array( (string) ( $subscription['status'] ?? '' ), [ 'active', 'trialing', 'past_due', 'paused' ], true ) ) {
                ++$active;
            }

            $created_ts = strtotime( (string) ( $subscription['created_at'] ?? '' ) );

            if ( $created_ts && $created_ts >= $today_start->getTimestamp() && $created_ts <= $today_end->getTimestamp() ) {
                ++$new_today;
            }
        }

        return [
            'snapshot_date'         => $today->format( 'Y-m-d' ),
            'mrr'                   => $this->calculate_mrr( new \DateTime( 'now', new \DateTimeZone( 'UTC' ) ) ),
            'arr'                   => round( $this->calculate_mrr( new \DateTime( 'now', new \DateTimeZone( 'UTC' ) ) ) * 12, 2 ),
            'active_subscribers'    => $active,
            'churn_rate'            => $this->calculate_churn_rate( $start_month, $today ),
            'new_today'             => $new_today,
            'trial_conversion_rate' => $this->calculate_trial_conversion_rate( $yesterday, $today ),
            'revenue'               => array_sum( $this->get_daily_revenue( 1 ) ),
        ];
    }

    private function normalize_monthly_amount( array $subscription ): float {
        $plan = $this->plans->find( (int) ( $subscription['plan_id'] ?? 0 ) );

        if ( ! $plan ) {
            return (float) ( $subscription['amount'] ?? 0 );
        }

        return $this->normalize_monthly_plan_amount( $plan );
    }

    private function normalize_monthly_plan_amount( array $plan ): float {
        $amount   = (float) ( $plan['price'] ?? 0 );
        $interval = (string) ( $plan['billing_interval'] ?? 'month' );
        $count    = max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) );

        return match ( $interval ) {
            'day', 'daily' => ( $amount / $count ) * 30,
            'week', 'weekly' => ( $amount / $count ) * 4.33,
            'year', 'yearly', 'annual' => $amount / ( 12 * $count ),
            default => $amount / $count,
        };
    }
}
