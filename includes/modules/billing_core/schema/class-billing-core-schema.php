<?php
/**
 * Billing core schema registry.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\schema;

use SubscriptionPro\modules\billing_core\db\InvoiceItemsTable;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\PaymentMethodsTable;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\billing_core\db\WebhookEventsTable;
use SubscriptionPro\modules\core\AbstractModuleSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BillingCoreSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'billing_core';
    }

    public function get_schemas(): array {
        $tables  = [
            new PlansTable(),
            new SubscriptionsTable(),
            new InvoicesTable(),
            new InvoiceItemsTable(),
            new PaymentMethodsTable(),
            new WebhookEventsTable(),
        ];
        $schemas = [];

        foreach ( $tables as $table ) {
            $schemas[ $table->get_table_name() ] = $table->get_create_sql();
        }

        return $schemas;
    }

    public function get_table_map(): array {
        return [
            'plans'           => PlansTable::class,
            'subscriptions'   => SubscriptionsTable::class,
            'invoices'        => InvoicesTable::class,
            'invoice_items'   => InvoiceItemsTable::class,
            'payment_methods' => PaymentMethodsTable::class,
            'webhook_events'  => WebhookEventsTable::class,
        ];
    }
}
