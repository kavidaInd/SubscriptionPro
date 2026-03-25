<?php
/**
 * Credit note manager.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\InvoiceItemsTable;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\subscription_admin\db\AdminActionLogsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CreditNoteManager {

    private Plugin $plugin;

    private BillingEngine $billing;

    private InvoicesTable $invoices;

    private InvoiceItemsTable $items;

    private SubscriptionsTable $subscriptions;

    private AdminActionLogsTable $logs;

    public function __construct( Plugin $plugin ) {
        $this->plugin        = $plugin;
        $this->billing       = new BillingEngine( $plugin );
        $this->invoices      = new InvoicesTable();
        $this->items         = new InvoiceItemsTable();
        $this->subscriptions = new SubscriptionsTable();
        $this->logs          = new AdminActionLogsTable();
    }

    public function issue_credit( int $subscription_id, float $amount, string $reason ): int {
        $subscription = $this->billing->get_subscription( $subscription_id );

        if ( ! $subscription || $amount <= 0 ) {
            return 0;
        }

        $amount   = round( $amount, 6 );
        $reason   = sanitize_textarea_field( $reason );
        $metadata = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
        $now      = current_time( 'mysql' );

        $invoice_id = $this->invoices->insert(
            [
                'invoice_number'  => $this->billing->generate_invoice_number(),
                'subscription_id' => $subscription_id,
                'user_id'         => (int) $subscription['user_id'],
                'status'          => 'paid',
                'type'            => 'credit',
                'gateway'         => 'manual',
                'subtotal'        => -1 * $amount,
                'tax_amount'      => 0,
                'discount_amount' => 0,
                'total'           => -1 * $amount,
                'currency'        => (string) ( $subscription['currency'] ?? 'USD' ),
                'paid_at'         => $now,
                'due_at'          => $now,
                'notes'           => $reason,
                'metadata'        => [
                    'issued_by_admin' => get_current_user_id(),
                    'credit_amount'   => $amount,
                ],
                'created_at'      => $now,
                'updated_at'      => $now,
            ]
        );

        if ( $invoice_id <= 0 ) {
            return 0;
        }

        $this->items->insert(
            [
                'invoice_id'      => $invoice_id,
                'subscription_id' => $subscription_id,
                'description'     => __( 'Admin-issued credit note', 'subscriptionpro' ),
                'quantity'        => 1,
                'unit_amount'     => -1 * $amount,
                'total_amount'    => -1 * $amount,
                'item_type'       => 'credit',
                'reference_type'  => 'subscription',
                'reference_id'    => $subscription_id,
                'metadata'        => [ 'reason' => $reason ],
                'created_at'      => $now,
                'updated_at'      => $now,
            ]
        );

        $metadata['pending_credit'] = round( (float) ( $metadata['pending_credit'] ?? 0 ) + $amount, 6 );

        $this->subscriptions->update(
            $subscription_id,
            [
                'metadata'   => $metadata,
                'updated_at' => $now,
            ]
        );

        $this->log_action(
            'credit_note_issued',
            'invoice',
            $invoice_id,
            [
                'subscription_id' => $subscription_id,
                'amount'          => $amount,
                'reason'          => $reason,
            ]
        );

        return $invoice_id;
    }

    private function log_action( string $action_type, string $target_type, int $target_id, array $details ): void {
        $now = current_time( 'mysql' );

        $this->logs->insert(
            [
                'admin_user_id' => get_current_user_id(),
                'action_type'   => $action_type,
                'target_type'   => $target_type,
                'target_id'     => $target_id,
                'details'       => $details,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]
        );
    }
}
