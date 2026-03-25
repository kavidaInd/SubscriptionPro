<?php
/**
 * Base database schema registry for the framework plugin.
 *
 * The core framework no longer ships security-specific tables. Future modules
 * can register their own schemas through the shared database tables module.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\db_tables\schema;

use SubscriptionPro\modules\core\AbstractModuleSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class DbTablesSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'db_tables';
    }

    public function get_table_map(): array {
        return [];
    }

    public function get_schemas(): array {
        return [];
    }
}
