<?php
/**
 * Email notifications schema registry.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\email_notifications\schema;

use SubscriptionPro\modules\core\AbstractModuleSchema;
use SubscriptionPro\modules\email_notifications\db\EmailLogTable;
use SubscriptionPro\modules\email_notifications\db\EmailTemplatesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailNotificationsSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'email_notifications';
    }

    public function get_schemas(): array {
        $tables  = [
            new EmailTemplatesTable(),
            new EmailLogTable(),
        ];
        $schemas = [];

        foreach ( $tables as $table ) {
            $schemas[ $table->get_table_name() ] = $table->get_create_sql();
        }

        return $schemas;
    }

    public function get_table_map(): array {
        return [
            'email_templates' => EmailTemplatesTable::class,
            'email_log'       => EmailLogTable::class,
        ];
    }
}
