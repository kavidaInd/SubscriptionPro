<?php
/**
 * Content access schema registry.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access\schema;

use SubscriptionPro\modules\content_access\db\AccessMessagesTable;
use SubscriptionPro\modules\content_access\db\AccessRulesTable;
use SubscriptionPro\modules\core\AbstractModuleSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ContentAccessSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'content_access';
    }

    public function get_schemas(): array {
        $tables = [
            new AccessRulesTable(),
            new AccessMessagesTable(),
        ];
        $schemas = [];

        foreach ( $tables as $table ) {
            $schemas[ $table->get_table_name() ] = $table->get_create_sql();
        }

        return $schemas;
    }

    public function get_table_map(): array {
        return [
            'access_rules'    => AccessRulesTable::class,
            'access_messages' => AccessMessagesTable::class,
        ];
    }
}
