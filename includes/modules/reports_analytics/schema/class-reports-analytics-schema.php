<?php
/**
 * Reports analytics schema.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\reports_analytics\schema;

use SubscriptionPro\modules\core\AbstractModuleSchema;
use SubscriptionPro\modules\reports_analytics\db\MetricsSnapshotsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReportsAnalyticsSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'reports_analytics';
    }

    public function get_schemas(): array {
        $snapshots = new MetricsSnapshotsTable();

        return [
            $snapshots->get_table_name() => $snapshots->get_create_sql(),
        ];
    }

    public function get_table_map(): array {
        return [
            'metrics_snapshots' => MetricsSnapshotsTable::class,
        ];
    }
}
