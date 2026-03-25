<?php
/**
 * Subscription admin schema registry.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin\schema;

use SubscriptionPro\modules\core\AbstractModuleSchema;
use SubscriptionPro\modules\subscription_admin\db\AdminActionLogsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriptionAdminSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'subscription_admin';
    }

    public function get_schemas(): array {
        $logs = new AdminActionLogsTable();

        return [
            $logs->get_table_name() => $logs->get_create_sql(),
        ];
    }

    public function get_table_map(): array {
        return [
            'admin_action_logs' => AdminActionLogsTable::class,
        ];
    }
}
