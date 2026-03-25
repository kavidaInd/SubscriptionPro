<?php
/**
 * Tax engine schema registry.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\tax_engine\schema;

use SubscriptionPro\modules\core\AbstractModuleSchema;
use SubscriptionPro\modules\tax_engine\db\CustomerTaxInfoTable;
use SubscriptionPro\modules\tax_engine\db\TaxRatesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TaxEngineSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'tax_engine';
    }

    public function get_schemas(): array {
        $tables  = [
            new TaxRatesTable(),
            new CustomerTaxInfoTable(),
        ];
        $schemas = [];

        foreach ( $tables as $table ) {
            $schemas[ $table->get_table_name() ] = $table->get_create_sql();
        }

        return $schemas;
    }

    public function get_table_map(): array {
        return [
            'tax_rates'         => TaxRatesTable::class,
            'customer_tax_info' => CustomerTaxInfoTable::class,
        ];
    }
}
