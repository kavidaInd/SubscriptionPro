<?php
/**
 * Revenue forecaster.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\reports_analytics;

use SubscriptionPro\modules\reports_analytics\db\MetricsSnapshotsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RevenueForecaster {

    public function forecast_mrr( int $months_ahead = 6 ): array {
        $table     = new MetricsSnapshotsTable();
        $snapshots = array_reverse( $table->find_where( [], 6, 0 ) );

        if ( count( $snapshots ) < 2 ) {
            return [];
        }

        $x = [];
        $y = [];

        foreach ( array_values( $snapshots ) as $index => $snapshot ) {
            $x[] = $index;
            $y[] = (float) ( $snapshot['mrr'] ?? 0 );
        }

        $count = count( $x );
        $sum_x = array_sum( $x );
        $sum_y = array_sum( $y );
        $sum_xy = 0.0;
        $sum_x2 = 0.0;

        for ( $i = 0; $i < $count; ++$i ) {
            $sum_xy += $x[ $i ] * $y[ $i ];
            $sum_x2 += $x[ $i ] * $x[ $i ];
        }

        $denominator = ( $count * $sum_x2 ) - ( $sum_x * $sum_x );
        $slope       = 0.0;
        $intercept   = $count > 0 ? $sum_y / $count : 0.0;

        if ( 0.0 !== $denominator ) {
            $slope     = ( ( $count * $sum_xy ) - ( $sum_x * $sum_y ) ) / $denominator;
            $intercept = ( $sum_y - ( $slope * $sum_x ) ) / $count;
        }

        $residuals = [];

        for ( $i = 0; $i < $count; ++$i ) {
            $residuals[] = $y[ $i ] - ( $intercept + ( $slope * $x[ $i ] ) );
        }

        $variance = 0.0;

        foreach ( $residuals as $residual ) {
            $variance += $residual * $residual;
        }

        $stddev = $count > 0 ? sqrt( $variance / $count ) : 0.0;
        $last_snapshot = end( $snapshots );
        $last_month    = new \DateTimeImmutable( (string) ( $last_snapshot['snapshot_date'] ?? gmdate( 'Y-m-d' ) ), new \DateTimeZone( 'UTC' ) );
        $forecast      = [];

        for ( $offset = 1; $offset <= $months_ahead; ++$offset ) {
            $x_value  = ( $count - 1 ) + $offset;
            $predicted = max( 0, $intercept + ( $slope * $x_value ) );
            $month     = $last_month->modify( '+' . $offset . ' month' );

            $forecast[] = [
                'month'         => $month->format( 'Y-m' ),
                'predicted_mrr' => round( $predicted, 2 ),
                'lower'         => round( max( 0, $predicted - $stddev ), 2 ),
                'upper'         => round( $predicted + $stddev, 2 ),
            ];
        }

        return $forecast;
    }
}
