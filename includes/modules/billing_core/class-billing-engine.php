<?php
/**
 * Billing engine.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\InvoiceItemsTable;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BillingEngine {

    private Plugin $plugin;

    private PlansTable $plans;

    private SubscriptionsTable $subscriptions;

    private InvoicesTable $invoices;

    private InvoiceItemsTable $invoice_items;

    public function __construct( Plugin $plugin ) {
        $this->plugin        = $plugin;
        $this->plans         = new PlansTable();
        $this->subscriptions = new SubscriptionsTable();
        $this->invoices      = new InvoicesTable();
        $this->invoice_items = new InvoiceItemsTable();
    }

    public function create_subscription( int $user_id, int $plan_id, string $gateway, array $gateway_data ): array {
        $user = get_userdata( $user_id );
        $plan = $this->get_plan( $plan_id );

        if ( ! $user || ! $plan || empty( $plan['is_active'] ) ) {
            return [];
        }

        $now        = gmdate( 'Y-m-d H:i:s' );
        $trial_days = max( 0, (int) ( $plan['trial_days'] ?? 0 ) );
        $status     = sanitize_key( (string) ( $gateway_data['status'] ?? ( $trial_days > 0 ? 'trialing' : 'active' ) ) );
        $period_end = $trial_days > 0
            ? gmdate( 'Y-m-d H:i:s', strtotime( '+' . $trial_days . ' days', strtotime( $now ) ) )
            : $this->add_billing_interval( $now, $plan );
        $metadata   = is_array( $gateway_data['metadata'] ?? null ) ? $gateway_data['metadata'] : [];

        $subscription_id = $this->subscriptions->insert(
            [
                'user_id'                 => $user_id,
                'plan_id'                 => $plan_id,
                'status'                  => $status,
                'gateway'                 => sanitize_key( $gateway ),
                'gateway_customer_id'     => $gateway_data['gateway_customer_id'] ?? null,
                'gateway_subscription_id' => $gateway_data['gateway_subscription_id'] ?? null,
                'discount_id'             => $gateway_data['discount_id'] ?? null,
                'amount'                  => (float) ( $plan['price'] ?? 0 ),
                'currency'                => strtoupper( (string) ( $gateway_data['currency'] ?? $plan['currency'] ?? 'USD' ) ),
                'current_period_start'    => $now,
                'current_period_end'      => $period_end,
                'trial_start'             => $trial_days > 0 ? $now : null,
                'trial_end'               => $trial_days > 0 ? $period_end : null,
                'cancel_at_period_end'    => 0,
                'metadata'                => array_merge(
                    $metadata,
                    [
                        'created_via'             => 'billing_engine',
                        'pending_plan_id'         => 0,
                        'dunning_retry_count'     => 0,
                        'dunning_first_failed_at' => null,
                        'dunning_next_retry_at'   => null,
                    ]
                ),
            ]
        );

        if ( $subscription_id <= 0 ) {
            return [];
        }

        if ( (float) ( $plan['setup_fee'] ?? 0 ) > 0 ) {
            $invoice_id = $this->invoices->insert(
                [
                    'invoice_number'  => $this->generate_invoice_number(),
                    'subscription_id' => $subscription_id,
                    'user_id'         => $user_id,
                    'status'          => 'open',
                    'type'            => 'setup_fee',
                    'gateway'         => sanitize_key( $gateway ),
                    'subtotal'        => (float) $plan['setup_fee'],
                    'tax_amount'      => 0,
                    'discount_amount' => 0,
                    'total'           => (float) $plan['setup_fee'],
                    'currency'        => strtoupper( (string) ( $plan['currency'] ?? 'USD' ) ),
                    'due_at'          => $now,
                    'notes'           => __( 'Setup fee invoice created automatically.', 'subscriptionpro' ),
                    'metadata'        => [ 'auto_created' => true ],
                ]
            );

            if ( $invoice_id > 0 ) {
                $this->invoice_items->insert(
                    [
                        'invoice_id'      => $invoice_id,
                        'subscription_id' => $subscription_id,
                        'description'     => sprintf(
                            /* translators: %s: plan name */
                            __( '%s setup fee', 'subscriptionpro' ),
                            (string) ( $plan['name'] ?? __( 'Subscription', 'subscriptionpro' ) )
                        ),
                        'quantity'        => 1,
                        'unit_amount'     => (float) $plan['setup_fee'],
                        'total_amount'    => (float) $plan['setup_fee'],
                        'item_type'       => 'setup_fee',
                        'reference_type'  => 'plan',
                        'reference_id'    => $plan_id,
                        'metadata'        => [ 'auto_created' => true ],
                    ]
                );
            }
        }

        $subscription = $this->get_subscription( $subscription_id );

        if ( $subscription ) {
            do_action( BillingCoreModule::HOOK_SUBSCRIPTION_CREATED, $subscription_id, $subscription );
        }

        return $subscription ?: [];
    }

    public function cancel_subscription( int $subscription_id, bool $immediate = false ): bool {
        $subscription = $this->get_subscription( $subscription_id );

        if ( ! $subscription ) {
            return false;
        }

        $result = $this->subscriptions->update(
            $subscription_id,
            $immediate
                ? [
                    'status'               => 'cancelled',
                    'cancelled_at'         => gmdate( 'Y-m-d H:i:s' ),
                    'cancel_at_period_end' => 0,
                ]
                : [
                    'cancel_at_period_end' => 1,
                ]
        );

        if ( $result ) {
            do_action( BillingCoreModule::HOOK_SUBSCRIPTION_CANCELLED, $subscription_id, $this->get_subscription( $subscription_id ), $immediate );
        }

        return $result;
    }

    public function pause_subscription( int $subscription_id, ?string $resume_date ): bool {
        $subscription = $this->get_subscription( $subscription_id );

        if ( ! $subscription ) {
            return false;
        }

        $result = $this->subscriptions->update(
            $subscription_id,
            [
                'status'      => 'paused',
                'pause_start' => gmdate( 'Y-m-d H:i:s' ),
                'pause_end'   => $resume_date ?: null,
            ]
        );

        if ( $result ) {
            do_action( 'subscriptionpro/billing/subscription_paused', $subscription_id, $this->get_subscription( $subscription_id ) );
        }

        return $result;
    }

    public function resume_subscription( int $subscription_id ): bool {
        $subscription = $this->get_subscription( $subscription_id );

        if ( ! $subscription ) {
            return false;
        }

        $result = $this->subscriptions->update(
            $subscription_id,
            [
                'status'      => 'active',
                'pause_start' => null,
                'pause_end'   => null,
            ]
        );

        if ( $result ) {
            do_action( 'subscriptionpro/billing/subscription_resumed', $subscription_id, $this->get_subscription( $subscription_id ) );
        }

        return $result;
    }

    public function change_plan( int $subscription_id, int $new_plan_id, string $proration_mode ): array {
        $subscription = $this->get_subscription( $subscription_id );
        $new_plan     = $this->get_plan( $new_plan_id );

        if ( ! $subscription || ! $new_plan ) {
            return [];
        }

        $metadata = $this->get_subscription_metadata( $subscription );

        if ( 'next_period' === $proration_mode ) {
            $metadata['pending_plan_id'] = $new_plan_id;
            $this->subscriptions->update( $subscription_id, [ 'metadata' => $metadata ] );
        } else {
            $updates = [
                'plan_id'   => $new_plan_id,
                'amount'    => (float) ( $new_plan['price'] ?? 0 ),
                'currency'  => (string) ( $new_plan['currency'] ?? $subscription['currency'] ?? 'USD' ),
            ];

            if ( 'immediate' === $proration_mode ) {
                $proration_amount = $this->calculate_proration_amount( $subscription, $new_plan );
                $metadata['last_proration_amount'] = $proration_amount;

                if ( abs( $proration_amount ) > 0.000001 ) {
                    if ( $proration_amount > 0 ) {
                        $invoice_id = $this->invoices->insert(
                            [
                                'invoice_number'  => $this->generate_invoice_number(),
                                'subscription_id' => $subscription_id,
                                'user_id'         => (int) $subscription['user_id'],
                                'status'          => 'open',
                                'type'            => 'proration',
                                'gateway'         => (string) ( $subscription['gateway'] ?? 'manual' ),
                                'subtotal'        => $proration_amount,
                                'tax_amount'      => 0,
                                'discount_amount' => 0,
                                'total'           => $proration_amount,
                                'currency'        => (string) ( $new_plan['currency'] ?? 'USD' ),
                                'due_at'          => gmdate( 'Y-m-d H:i:s' ),
                                'notes'           => __( 'Plan change proration invoice.', 'subscriptionpro' ),
                                'metadata'        => [ 'proration_mode' => $proration_mode ],
                            ]
                        );

                        if ( $invoice_id > 0 ) {
                            $this->invoice_items->insert(
                                [
                                    'invoice_id'      => $invoice_id,
                                    'subscription_id' => $subscription_id,
                                    'description'     => sprintf(
                                        /* translators: %s: plan name */
                                        __( 'Proration for switching to %s', 'subscriptionpro' ),
                                        (string) ( $new_plan['name'] ?? __( 'new plan', 'subscriptionpro' ) )
                                    ),
                                    'quantity'        => 1,
                                    'unit_amount'     => $proration_amount,
                                    'total_amount'    => $proration_amount,
                                    'item_type'       => 'proration',
                                    'reference_type'  => 'plan',
                                    'reference_id'    => $new_plan_id,
                                ]
                            );
                        }
                    } else {
                        $credit_amount              = abs( $proration_amount );
                        $metadata['pending_credit'] = round( (float) ( $metadata['pending_credit'] ?? 0 ) + $credit_amount, 6 );
                        $invoice_id                 = $this->invoices->insert(
                            [
                                'invoice_number'  => $this->generate_invoice_number(),
                                'subscription_id' => $subscription_id,
                                'user_id'         => (int) $subscription['user_id'],
                                'status'          => 'paid',
                                'type'            => 'credit',
                                'gateway'         => 'manual',
                                'subtotal'        => -1 * $credit_amount,
                                'tax_amount'      => 0,
                                'discount_amount' => 0,
                                'total'           => -1 * $credit_amount,
                                'currency'        => (string) ( $new_plan['currency'] ?? 'USD' ),
                                'paid_at'         => gmdate( 'Y-m-d H:i:s' ),
                                'due_at'          => gmdate( 'Y-m-d H:i:s' ),
                                'notes'           => __( 'Plan change credit generated from downgrade proration.', 'subscriptionpro' ),
                                'metadata'        => [
                                    'proration_mode' => $proration_mode,
                                    'credit_source'  => 'plan_change',
                                ],
                            ]
                        );

                        if ( $invoice_id > 0 ) {
                            $this->invoice_items->insert(
                                [
                                    'invoice_id'      => $invoice_id,
                                    'subscription_id' => $subscription_id,
                                    'description'     => sprintf(
                                        /* translators: %s: plan name */
                                        __( 'Proration credit for switching to %s', 'subscriptionpro' ),
                                        (string) ( $new_plan['name'] ?? __( 'new plan', 'subscriptionpro' ) )
                                    ),
                                    'quantity'        => 1,
                                    'unit_amount'     => -1 * $credit_amount,
                                    'total_amount'    => -1 * $credit_amount,
                                    'item_type'       => 'credit',
                                    'reference_type'  => 'plan',
                                    'reference_id'    => $new_plan_id,
                                ]
                            );
                        }
                    }
                }
            }

            $updates['metadata'] = $metadata;
            $this->subscriptions->update( $subscription_id, $updates );
        }

        $updated = $this->get_subscription( $subscription_id );

        if ( $updated ) {
            do_action( 'subscriptionpro/billing/subscription_plan_changed', $subscription_id, $updated, $new_plan_id, $proration_mode );
        }

        return $updated ?: [];
    }

    public function apply_discount( int $subscription_id, int $discount_id ): bool {
        $subscription = $this->get_subscription( $subscription_id );

        if ( ! $subscription || $discount_id <= 0 ) {
            return false;
        }

        $result = $this->subscriptions->update( $subscription_id, [ 'discount_id' => $discount_id ] );

        if ( $result ) {
            do_action( 'subscriptionpro/billing/discount_applied', $subscription_id, $discount_id, $this->get_subscription( $subscription_id ) );
        }

        return $result;
    }

    public function record_payment( int $subscription_id, array $payment_data ): int {
        $subscription = $this->get_subscription( $subscription_id );

        if ( ! $subscription ) {
            return 0;
        }

        $plan     = $this->get_plan( (int) $subscription['plan_id'] );
        $items    = is_array( $payment_data['items'] ?? null ) ? $payment_data['items'] : [];
        $paid_at  = $payment_data['paid_at'] ?? gmdate( 'Y-m-d H:i:s' );
        $currency = strtoupper( (string) ( $payment_data['currency'] ?? $subscription['currency'] ?? 'USD' ) );
        $gateway  = sanitize_key( (string) ( $payment_data['gateway'] ?? $subscription['gateway'] ?? 'manual' ) );
        $subtotal = 0.0;

        if ( empty( $items ) && $plan ) {
            $items[] = [
                'description' => sprintf(
                    /* translators: %s: plan name */
                    __( '%s renewal', 'subscriptionpro' ),
                    (string) ( $plan['name'] ?? __( 'Subscription', 'subscriptionpro' ) )
                ),
                'quantity'    => 1,
                'amount'      => (float) ( $plan['price'] ?? $subscription['amount'] ?? 0 ),
                'item_type'   => 'renewal',
            ];
        }

        foreach ( $items as $item ) {
            $quantity  = isset( $item['quantity'] ) ? (float) $item['quantity'] : 1.0;
            $unit      = isset( $item['amount'] ) ? (float) $item['amount'] : (float) ( $item['unit_amount'] ?? 0 );
            $subtotal += $quantity * $unit;
        }

        $metadata       = $this->get_subscription_metadata( $subscription );
        $pending_credit = isset( $metadata['pending_credit'] ) ? (float) $metadata['pending_credit'] : 0.0;
        $tax_amount     = isset( $payment_data['tax_amount'] ) ? (float) $payment_data['tax_amount'] : 0.0;
        $discount       = isset( $payment_data['discount_amount'] ) ? (float) $payment_data['discount_amount'] : 0.0;
        $total          = isset( $payment_data['amount'] )
            ? (float) $payment_data['amount']
            : max( 0, $subtotal + $tax_amount - $discount - $pending_credit );

        $checkout_totals = apply_filters(
            'subscriptionpro/billing/checkout_calculate_total',
            [
                'subtotal'       => $subtotal,
                'tax_amount'     => $tax_amount,
                'discount_amount'=> $discount,
                'pending_credit' => $pending_credit,
                'total'          => $total,
                'currency'       => $currency,
            ],
            $subscription,
            $payment_data,
            $plan
        );

        if ( is_array( $checkout_totals ) ) {
            $subtotal       = isset( $checkout_totals['subtotal'] ) ? (float) $checkout_totals['subtotal'] : $subtotal;
            $tax_amount     = isset( $checkout_totals['tax_amount'] ) ? (float) $checkout_totals['tax_amount'] : $tax_amount;
            $discount       = isset( $checkout_totals['discount_amount'] ) ? (float) $checkout_totals['discount_amount'] : $discount;
            $pending_credit = isset( $checkout_totals['pending_credit'] ) ? (float) $checkout_totals['pending_credit'] : $pending_credit;
            $total          = isset( $checkout_totals['total'] ) ? (float) $checkout_totals['total'] : $total;
        }

        $applied_credit = min( max( 0, $pending_credit ), max( 0, $subtotal + $tax_amount - $discount ) );

        if ( $applied_credit > 0 ) {
            $items[] = [
                'description'    => __( 'Applied account credit', 'subscriptionpro' ),
                'quantity'       => 1,
                'amount'         => -1 * $applied_credit,
                'item_type'      => 'credit',
                'reference_type' => 'subscription',
                'reference_id'   => $subscription_id,
                'metadata'       => [ 'source' => 'pending_credit' ],
            ];

            if ( ! isset( $payment_data['amount'] ) ) {
                $total = max( 0, $subtotal + $tax_amount - $discount - $applied_credit );
            }
        }

        $invoice_data = [
            'invoice_number'            => $this->generate_invoice_number(),
            'subscription_id'           => $subscription_id,
            'user_id'                   => (int) $subscription['user_id'],
            'status'                    => 'paid',
            'type'                      => 'invoice',
            'gateway'                   => $gateway,
            'gateway_invoice_id'        => $payment_data['gateway_invoice_id'] ?? null,
            'gateway_payment_intent_id' => $payment_data['gateway_payment_intent_id'] ?? null,
            'subtotal'                  => $subtotal,
            'tax_amount'                => $tax_amount,
            'discount_amount'           => $discount + $applied_credit,
            'total'                     => $total,
            'currency'                  => $currency,
            'paid_at'                   => $paid_at,
            'due_at'                    => $paid_at,
            'notes'                     => __( 'Payment recorded by billing engine.', 'subscriptionpro' ),
            'metadata'                  => [ 'payment_data' => $payment_data ],
        ];

        $invoice_data = apply_filters(
            'subscriptionpro/billing/pre_invoice_create',
            $invoice_data,
            $subscription,
            $payment_data,
            $items
        );

        $invoice_data = apply_filters(
            'subscriptionpro/billing/invoice_generate',
            $invoice_data,
            $subscription,
            $payment_data,
            $items
        );

        if ( is_array( $invoice_data ) && isset( $invoice_data['items'] ) && is_array( $invoice_data['items'] ) ) {
            $items = $invoice_data['items'];
            unset( $invoice_data['items'] );
        }

        $invoice_id = $this->invoices->insert( is_array( $invoice_data ) ? $invoice_data : [] );

        if ( $invoice_id <= 0 ) {
            return 0;
        }

        foreach ( $items as $item ) {
            $quantity = isset( $item['quantity'] ) ? (float) $item['quantity'] : 1.0;
            $unit     = isset( $item['amount'] ) ? (float) $item['amount'] : (float) ( $item['unit_amount'] ?? 0 );

            $this->invoice_items->insert(
                [
                    'invoice_id'      => $invoice_id,
                    'subscription_id' => $subscription_id,
                    'description'     => sanitize_text_field( (string) ( $item['description'] ?? __( 'Subscription item', 'subscriptionpro' ) ) ),
                    'quantity'        => $quantity,
                    'unit_amount'     => $unit,
                    'total_amount'    => $quantity * $unit,
                    'item_type'       => sanitize_key( (string) ( $item['item_type'] ?? 'line_item' ) ),
                    'reference_type'  => sanitize_key( (string) ( $item['reference_type'] ?? 'plan' ) ),
                    'reference_id'    => isset( $item['reference_id'] ) ? (int) $item['reference_id'] : (int) $subscription['plan_id'],
                    'metadata'        => is_array( $item['metadata'] ?? null ) ? $item['metadata'] : [],
                ]
            );
        }

        $period_start = $paid_at;

        if ( ! empty( $subscription['current_period_end'] ) && strtotime( (string) $subscription['current_period_end'] ) > strtotime( $paid_at ) ) {
            $period_start = (string) $subscription['current_period_end'];
        }

        $period_end = $plan ? $this->add_billing_interval( $period_start, $plan ) : null;

        if ( $pending_credit > 0 ) {
            $metadata['pending_credit'] = max( 0, $pending_credit - $applied_credit );
        }

        if ( ! empty( $metadata['pending_plan_id'] ) ) {
            $pending_plan = $this->get_plan( (int) $metadata['pending_plan_id'] );
            if ( $pending_plan ) {
                $subscription['plan_id'] = (int) $pending_plan['id'];
                $plan                    = $pending_plan;
            }
            $metadata['pending_plan_id'] = 0;
        }

        $metadata['dunning_retry_count']     = 0;
        $metadata['dunning_first_failed_at'] = null;
        $metadata['dunning_next_retry_at']   = null;

        $this->subscriptions->update(
            $subscription_id,
            [
                'plan_id'              => (int) $subscription['plan_id'],
                'status'               => 'active',
                'amount'               => (float) ( $plan['price'] ?? $subscription['amount'] ?? 0 ),
                'currency'             => (string) ( $plan['currency'] ?? $currency ),
                'current_period_start' => $period_start,
                'current_period_end'   => $period_end,
                'trial_start'          => null,
                'trial_end'            => null,
                'cancel_at_period_end' => 0,
                'metadata'             => $metadata,
            ]
        );

        $invoice     = $this->invoices->find( $invoice_id );
        $updated_sub = $this->get_subscription( $subscription_id );

        do_action( BillingCoreModule::HOOK_INVOICE_PAID, $invoice_id, $invoice, $updated_sub );
        do_action( BillingCoreModule::HOOK_SUBSCRIPTION_RENEWED, $subscription_id, $updated_sub, $invoice_id, $invoice );

        return $invoice_id;
    }

    public function generate_invoice_number(): string {
        global $wpdb;

        $month    = gmdate( 'Ym' );
        $lock_key = 'subscriptionpro_invoice_' . $month;
        $prefix   = 'INV-' . $month . '-';
        $number   = 1;

        try {
            $wpdb->query( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock_key ) );

            $count = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->invoices->get_table_name()} WHERE invoice_number LIKE %s",
                    $prefix . '%'
                )
            );

            $number = $count + 1;
        } finally {
            $wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', $lock_key ) );
        }

        return sprintf( '%s%06d', $prefix, $number );
    }

    public function get_subscription( int $id ): ?array {
        return $this->subscriptions->find( $id );
    }

    public function get_user_subscriptions( int $user_id, string $status = 'all' ): array {
        $conditions = [ 'user_id' => $user_id ];

        if ( 'all' !== $status ) {
            $conditions['status'] = $status;
        }

        return $this->subscriptions->find_where( $conditions, 200, 0 );
    }

    public function get_plan( int $id ): ?array {
        return $this->plans->find( $id );
    }

    public function get_all_plans( bool $active_only = true ): array {
        return $this->plans->find_where( $active_only ? [ 'is_active' => 1 ] : [], 500, 0 );
    }

    private function add_billing_interval( string $start_date, array $plan ): string {
        $interval = (string) ( $plan['billing_interval'] ?? 'month' );
        $count    = max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) );
        $base     = strtotime( $start_date );

        return match ( $interval ) {
            'day', 'daily' => gmdate( 'Y-m-d H:i:s', strtotime( '+' . $count . ' days', $base ) ),
            'week', 'weekly' => gmdate( 'Y-m-d H:i:s', strtotime( '+' . $count . ' weeks', $base ) ),
            'year', 'yearly', 'annual' => gmdate( 'Y-m-d H:i:s', strtotime( '+' . $count . ' years', $base ) ),
            default => gmdate( 'Y-m-d H:i:s', strtotime( '+' . $count . ' months', $base ) )
        };
    }

    private function get_subscription_metadata( array $subscription ): array {
        return is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
    }

    private function calculate_proration_amount( array $subscription, array $new_plan ): float {
        $current_start = ! empty( $subscription['current_period_start'] ) ? strtotime( (string) $subscription['current_period_start'] ) : 0;
        $current_end   = ! empty( $subscription['current_period_end'] ) ? strtotime( (string) $subscription['current_period_end'] ) : 0;
        $now           = time();

        if ( $current_start <= 0 || $current_end <= $now || $current_end <= $current_start ) {
            return round( (float) ( $new_plan['price'] ?? 0 ) - (float) ( $subscription['amount'] ?? 0 ), 6 );
        }

        $remaining_ratio = ( $current_end - $now ) / max( 1, $current_end - $current_start );
        $old_unused      = (float) ( $subscription['amount'] ?? 0 ) * $remaining_ratio;
        $new_prorated    = (float) ( $new_plan['price'] ?? 0 ) * $remaining_ratio;

        return round( $new_prorated - $old_unused, 6 );
    }
}
