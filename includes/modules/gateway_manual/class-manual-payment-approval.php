<?php
/**
 * Manual payment approval service.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_manual;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ManualPaymentApproval {

    private Plugin $plugin;

    private BillingEngine $billing_engine;

    private SubscriptionsTable $subscriptions;

    public function __construct( Plugin $plugin, BillingEngine $billing_engine ) {
        $this->plugin         = $plugin;
        $this->billing_engine = $billing_engine;
        $this->subscriptions  = new SubscriptionsTable();
    }

    public function get_pending_payments(): array {
        $rows = $this->subscriptions->find_where(
            [
                'gateway' => 'bank_transfer',
                'status'  => 'incomplete',
            ],
            200,
            0
        );

        foreach ( $rows as &$row ) {
            $row['user'] = get_userdata( (int) $row['user_id'] );
            $row['plan'] = $this->billing_engine->get_plan( (int) $row['plan_id'] );
        }
        unset( $row );

        return $rows;
    }

    public function approve_payment( int $subscription_id, array $payment_data ): bool {
        $subscription = $this->subscriptions->find( $subscription_id );

        if ( ! $subscription || 'bank_transfer' !== (string) ( $subscription['gateway'] ?? '' ) ) {
            return false;
        }

        $plan = $this->billing_engine->get_plan( (int) $subscription['plan_id'] );

        $payment_data = array_merge(
            [
                'gateway'                   => 'bank_transfer',
                'gateway_invoice_id'        => '',
                'gateway_payment_intent_id' => '',
                'amount'                    => (float) ( $subscription['amount'] ?? 0 ),
                'currency'                  => (string) ( $subscription['currency'] ?? 'USD' ),
                'paid_at'                   => gmdate( 'Y-m-d H:i:s' ),
                'items'                     => [
                    [
                        'description' => sprintf(
                            /* translators: %s: plan name */
                            __( '%s manual payment', 'subscriptionpro' ),
                            (string) ( $plan['name'] ?? __( 'Subscription', 'subscriptionpro' ) )
                        ),
                        'quantity'    => 1,
                        'amount'      => (float) ( $subscription['amount'] ?? 0 ),
                        'item_type'   => 'renewal',
                    ],
                ],
            ],
            $payment_data
        );

        do_action( 'subscriptionpro/billing/record_payment', $subscription_id, $payment_data );

        $updated_subscription = $this->subscriptions->find( $subscription_id );
        $result               = $updated_subscription && 'active' === (string) ( $updated_subscription['status'] ?? '' );

        if ( $result ) {
            do_action(
                'subscriptionpro/mail/send',
                (string) $this->plugin->settings->get_option( 'manual_payment_confirmation_template_key', 'manual_payment_pending' ),
                (int) $subscription['user_id'],
                [
                    'subscriber_name' => $this->resolve_user_name( (int) $subscription['user_id'] ),
                    'plan_name'       => (string) ( $plan['name'] ?? '' ),
                    'amount'          => number_format( (float) $payment_data['amount'], 2, '.', '' ),
                    'currency'        => (string) $payment_data['currency'],
                ]
            );
        }

        return $result;
    }

    public function reject_payment( int $subscription_id, string $reason ): bool {
        $subscription = $this->subscriptions->find( $subscription_id );

        if ( ! $subscription ) {
            return false;
        }

        $result = $this->billing_engine->cancel_subscription( $subscription_id, true );

        if ( $result ) {
            do_action(
                'subscriptionpro/mail/send',
                'manual_payment_rejected',
                (int) $subscription['user_id'],
                [
                    'subscriber_name' => $this->resolve_user_name( (int) $subscription['user_id'] ),
                    'cancellation_date' => gmdate( 'Y-m-d H:i:s' ),
                    'reason'            => $reason,
                ]
            );
        }

        return $result;
    }

    private function resolve_user_name( int $user_id ): string {
        $user = get_userdata( $user_id );

        if ( ! $user ) {
            return '';
        }

        return (string) ( $user->display_name ?: $user->user_login );
    }
}
