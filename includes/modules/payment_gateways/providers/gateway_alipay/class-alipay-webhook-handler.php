<?php
/**
 * Alipay webhook handler.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_alipay;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AlipayWebhookHandler {

    private Plugin $plugin;

    private AlipayGatewayClient $client;

    private ?BillingEngine $billing_engine = null;

    public function __construct( Plugin $plugin, AlipayGatewayClient $client ) {
        $this->plugin = $plugin;
        $this->client = $client;
    }

    public function handle( array $event ): void {
        if ( ! $this->client->verify_notification( $event ) ) {
            status_header( 400 );
            echo 'invalid_signature';
            return;
        }

        $trade_status = (string) ( $event['trade_status'] ?? '' );
        $trade_no     = (string) ( $event['trade_no'] ?? '' );
        $out_trade_no = (string) ( $event['out_trade_no'] ?? '' );

        $subscription = $this->find_subscription( $out_trade_no, $trade_no );

        if ( ! $subscription ) {
            status_header( 404 );
            echo 'subscription_not_found';
            return;
        }

        if ( in_array( $trade_status, [ 'TRADE_SUCCESS', 'TRADE_FINISHED' ], true ) ) {
            $this->billing()->record_payment(
                (int) $subscription['id'],
                [
                    'gateway'                    => 'alipay',
                    'gateway_invoice_id'         => $trade_no,
                    'gateway_payment_intent_id'  => $trade_no,
                    'amount'                     => (float) ( $event['buyer_pay_amount'] ?? $event['total_amount'] ?? $subscription['price'] ?? 0 ),
                    'currency'                   => (string) ( $subscription['currency'] ?? 'USD' ),
                    'paid_at'                    => current_time( 'mysql', true ),
                    'items'                      => [
                        [
                            'description' => sprintf(
                                /* translators: %s: plan name */
                                __( '%s Alipay payment', 'subscriptionpro' ),
                                (string) ( $subscription['plan_name'] ?? __( 'Subscription', 'subscriptionpro' ) )
                            ),
                            'quantity'    => 1,
                            'unit_amount' => (float) ( $event['buyer_pay_amount'] ?? $event['total_amount'] ?? 0 ),
                            'total'       => (float) ( $event['buyer_pay_amount'] ?? $event['total_amount'] ?? 0 ),
                        ],
                    ],
                ]
            );

            status_header( 200 );
            echo 'success';
            return;
        }

        if ( in_array( $trade_status, [ 'TRADE_CLOSED', 'WAIT_BUYER_PAY' ], true ) ) {
            ( new SubscriptionsTable() )->update(
                (int) $subscription['id'],
                [
                    'status' => 'past_due',
                ]
            );

            do_action(
                BillingCoreModule::HOOK_INVOICE_FAILED,
                (int) $subscription['id'],
                [
                    'gateway'      => 'alipay',
                    'trade_status' => $trade_status,
                    'trade_no'     => $trade_no,
                ]
            );
        }

        status_header( 200 );
        echo 'success';
    }

    private function find_subscription( string $out_trade_no, string $trade_no ): ?array {
        $table = new SubscriptionsTable();

        if ( preg_match( '/SPAL-(\d+)-/i', $out_trade_no, $matches ) ) {
            $subscription = $table->find( (int) $matches[1] );
            if ( $subscription ) {
                return $subscription;
            }
        }

        $subscriptions = $table->find_where(
            [
                'gateway'                 => 'alipay',
                'gateway_subscription_id' => $out_trade_no,
            ],
            1,
            0
        );

        if ( ! empty( $subscriptions[0] ) ) {
            return $subscriptions[0];
        }

        if ( '' !== $trade_no ) {
            $subscriptions = $table->find_where(
                [
                    'gateway'                 => 'alipay',
                    'gateway_subscription_id' => $trade_no,
                ],
                1,
                0
            );

            if ( ! empty( $subscriptions[0] ) ) {
                return $subscriptions[0];
            }
        }

        return null;
    }

    private function billing(): BillingEngine {
        if ( null === $this->billing_engine ) {
            $this->billing_engine = new BillingEngine();
        }

        return $this->billing_engine;
    }
}
