<?php
/**
 * Webhook manager schema.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\webhook_manager\schema;

use SubscriptionPro\modules\core\AbstractModuleSchema;
use SubscriptionPro\modules\webhook_manager\db\OutboundWebhooksTable;
use SubscriptionPro\modules\webhook_manager\db\WebhookDeliveriesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WebhookManagerSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'webhook_manager';
    }

    public function get_schemas(): array {
        $webhooks   = new OutboundWebhooksTable();
        $deliveries = new WebhookDeliveriesTable();

        return [
            $webhooks->get_table_name()   => $webhooks->get_create_sql(),
            $deliveries->get_table_name() => $deliveries->get_create_sql(),
        ];
    }

    public function get_table_map(): array {
        return [
            'outbound_webhooks'  => OutboundWebhooksTable::class,
            'webhook_deliveries' => WebhookDeliveriesTable::class,
        ];
    }
}
