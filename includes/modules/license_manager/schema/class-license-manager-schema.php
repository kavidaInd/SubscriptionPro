<?php
/**
 * License manager schema registry.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager\schema;

use SubscriptionPro\modules\core\AbstractModuleSchema;
use SubscriptionPro\modules\license_manager\db\LicenseActivationsTable;
use SubscriptionPro\modules\license_manager\db\LicenseKeysTable;
use SubscriptionPro\modules\license_manager\db\LicenseProductsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseManagerSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'license_manager';
    }

    public function get_schemas(): array {
        $tables = [
            new LicenseKeysTable(),
            new LicenseActivationsTable(),
            new LicenseProductsTable(),
        ];
        $schemas = [];

        foreach ( $tables as $table ) {
            $schemas[ $table->get_table_name() ] = $table->get_create_sql();
        }

        return $schemas;
    }

    public function get_table_map(): array {
        return [
            'license_keys'        => LicenseKeysTable::class,
            'license_activations' => LicenseActivationsTable::class,
            'license_products'    => LicenseProductsTable::class,
        ];
    }
}
