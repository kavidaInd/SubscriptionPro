<?php
/**
 * Usage metering schema.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\usage_metering\schema;

use SubscriptionPro\modules\core\AbstractModuleSchema;
use SubscriptionPro\modules\usage_metering\db\UsageLimitsTable;
use SubscriptionPro\modules\usage_metering\db\UsageRecordsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UsageMeteringSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'usage_metering';
    }

    public function get_schemas(): array {
        $records = new UsageRecordsTable();
        $limits  = new UsageLimitsTable();

        return [
            $records->get_table_name() => $records->get_create_sql(),
            $limits->get_table_name()  => $limits->get_create_sql(),
        ];
    }

    public function get_table_map(): array {
        return [
            'usage_records' => UsageRecordsTable::class,
            'usage_limits'  => UsageLimitsTable::class,
        ];
    }
}
