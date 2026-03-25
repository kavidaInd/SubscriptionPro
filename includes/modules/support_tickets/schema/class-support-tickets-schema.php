<?php
/**
 * Support tickets schema.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets\schema;

use SubscriptionPro\modules\core\AbstractModuleSchema;
use SubscriptionPro\modules\support_tickets\db\TicketCategoriesTable;
use SubscriptionPro\modules\support_tickets\db\TicketRepliesTable;
use SubscriptionPro\modules\support_tickets\db\TicketsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SupportTicketsSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'support_tickets';
    }

    public function get_schemas(): array {
        $tickets    = new TicketsTable();
        $replies    = new TicketRepliesTable();
        $categories = new TicketCategoriesTable();

        return [
            $tickets->get_table_name()    => $tickets->get_create_sql(),
            $replies->get_table_name()    => $replies->get_create_sql(),
            $categories->get_table_name() => $categories->get_create_sql(),
        ];
    }

    public function get_table_map(): array {
        return [
            'tickets'           => TicketsTable::class,
            'ticket_replies'    => TicketRepliesTable::class,
            'ticket_categories' => TicketCategoriesTable::class,
        ];
    }
}
