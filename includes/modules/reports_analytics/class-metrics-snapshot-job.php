<?php
/**
 * Metrics snapshot job.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\reports_analytics;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\reports_analytics\db\MetricsSnapshotsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MetricsSnapshotJob {

    private Plugin $plugin;

    private MetricsCalculator $calculator;

    private MetricsSnapshotsTable $snapshots;

    public function __construct( Plugin $plugin, MetricsCalculator $calculator ) {
        $this->plugin     = $plugin;
        $this->calculator = $calculator;
        $this->snapshots  = new MetricsSnapshotsTable();
    }

    public function run(): void {
        $metrics       = $this->calculator->get_snapshot_metrics_for_today();
        $existing      = $this->snapshots->find_by_date( (string) $metrics['snapshot_date'] );
        $metrics['updated_at'] = current_time( 'mysql' );
        $metrics['metadata']   = [
            'generated_by' => 'reports_analytics',
        ];

        if ( $existing ) {
            $this->snapshots->update( (int) $existing['id'], $metrics );
            return;
        }

        $metrics['created_at'] = current_time( 'mysql' );
        $this->snapshots->insert( $metrics );
    }
}
