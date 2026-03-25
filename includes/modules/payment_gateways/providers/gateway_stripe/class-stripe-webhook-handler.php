<?php
/**
 * Stripe webhook handler.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_stripe;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\PaymentMethodsTable;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\tax_engine\db\CustomerTaxInfoTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StripeWebhookHandler {

    private Plugin $plugin;

    private StripeGatewayClient $client;

    private BillingEngine $engine;

    private SubscriptionsTable $subscriptions;

    private InvoicesTable $invoices;

    private PaymentMethodsTable $payment_methods;

    private PlansTable $plans;

    private ?CustomerTaxInfoTable $customer_tax_info = null;

    public function __construct( Plugin $plugin, StripeGatewayClient $client ) {
        $this->plugin          = $plugin;
        $this->client          = $client;
        $this->engine          = new BillingEngine( $plugin );
        $this->subscriptions   = new SubscriptionsTable();
        $this->invoices        = new InvoicesTable();
        $this->payment_methods = new PaymentMethodsTable();
        $this->plans           = new PlansTable();
    }

    public function verify_signature( string $payload, string $sig_header, string $secret ): bool {
        if ( '' === $payload || '' === $sig_header || '' === $secret ) {
            return false;
        }

        $parts = [];

        foreach ( explode( ',', $sig_header ) as $segment ) {
            [ $key, $value ] = array_pad( array_map( 'trim', explode( '=', $segment, 2 ) ), 2, '' );

            if ( '' !== $key && '' !== $value ) {
                $parts[ $key ][] = $value;
            }
        }

        $timestamp = isset( $parts['t'][0] ) ? (int) $parts['t'][0] : 0;
        $signatures = $parts['v1'] ?? [];

        if ( $timestamp <= 0 || empty( $signatures ) ) {
            return false;
        }

        if ( abs( time() - $timestamp ) > 300 ) {
            return false;
        }

        $expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );

        foreach ( $signatures as $signature ) {
            if ( hash_equals( $expected, $signature ) ) {
                return true;
            }
        }

        return false;
    }

    public function handle( array $event ): void {
        $payload       = file_get_contents( 'php://input' );
        $sig_header    = isset( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ) : '';
        $secret        = (string) $this->plugin->settings->get_option( 'stripe_webhook_secret', '' );

        if ( '' !== $secret && ! $this->verify_signature( (string) $payload, $sig_header, $secret ) ) {
            throw new \RuntimeException( __( 'Stripe webhook signature verification failed.', 'subscriptionpro' ) );
        }

        $type   = (string) ( $event['type'] ?? '' );
        $object = is_array( $event['data']['object'] ?? null ) ? $event['data']['object'] : [];

        switch ( $type ) {
            case 'invoice.paid':
                $this->handle_invoice_paid( $object );
                break;

            case 'invoice.payment_failed':
                $this->handle_invoice_failed( $object );
                break;

            case 'customer.subscription.updated':
                $this->handle_subscription_updated( $object );
                break;

            case 'customer.subscription.deleted':
                $this->handle_subscription_deleted( $object );
                break;

            case 'checkout.session.completed':
                $this->handle_checkout_completed( $object );
                break;

            case 'payment_method.attached':
                $this->handle_payment_method_attached( $object );
                break;

            case 'customer.updated':
                $this->handle_customer_updated( $object );
                break;
        }
    }

    private function handle_invoice_paid( array $invoice ): void {
        $subscription = $this->find_subscription_for_invoice( $invoice );

        if ( ! $subscription ) {
            return;
        }

        $gateway_invoice_id = (string) ( $invoice['id'] ?? '' );
        $existing = $gateway_invoice_id
            ? $this->invoices->find_where(
                [
                    'gateway'            => 'stripe',
                    'gateway_invoice_id' => $gateway_invoice_id,
                ],
                1,
                0
            )
            : [];

        if ( ! empty( $existing ) ) {
            return;
        }

        $currency = strtoupper( (string) ( $invoice['currency'] ?? $subscription['currency'] ?? 'USD' ) );
        $items    = [];
        $lines    = is_array( $invoice['lines']['data'] ?? null ) ? $invoice['lines']['data'] : [];

        foreach ( $lines as $line ) {
            $amount    = $this->from_stripe_amount( (int) ( $line['amount'] ?? 0 ), $currency );
            $quantity  = max( 1, (int) ( $line['quantity'] ?? 1 ) );
            $items[]   = [
                'description' => (string) ( $line['description'] ?? __( 'Stripe invoice item', 'subscriptionpro' ) ),
                'quantity'    => $quantity,
                'amount'      => $quantity > 0 ? $amount / $quantity : $amount,
                'item_type'   => sanitize_key( (string) ( $line['type'] ?? 'line_item' ) ),
                'metadata'    => is_array( $line['metadata'] ?? null ) ? $line['metadata'] : [],
            ];
        }

        if ( empty( $items ) ) {
            $items[] = [
                'description' => __( 'Stripe subscription invoice', 'subscriptionpro' ),
                'quantity'    => 1,
                'amount'      => $this->from_stripe_amount( (int) ( $invoice['amount_paid'] ?? 0 ), $currency ),
                'item_type'   => 'renewal',
            ];
        }

        $this->engine->record_payment(
            (int) $subscription['id'],
            [
                'gateway'                   => 'stripe',
                'gateway_invoice_id'        => $gateway_invoice_id,
                'gateway_payment_intent_id' => (string) ( $invoice['payment_intent'] ?? '' ),
                'amount'                    => $this->from_stripe_amount( (int) ( $invoice['amount_paid'] ?? 0 ), $currency ),
                'currency'                  => $currency,
                'paid_at'                   => ! empty( $invoice['status_transitions']['paid_at'] )
                    ? gmdate( 'Y-m-d H:i:s', (int) $invoice['status_transitions']['paid_at'] )
                    : gmdate( 'Y-m-d H:i:s' ),
                'tax_amount'                => $this->from_stripe_amount( (int) ( $invoice['tax'] ?? 0 ), $currency ),
                'discount_amount'           => $this->extract_discount_amount( $invoice, $currency ),
                'items'                     => $items,
            ]
        );
    }

    private function handle_invoice_failed( array $invoice ): void {
        $subscription = $this->find_subscription_for_invoice( $invoice );

        if ( ! $subscription ) {
            return;
        }

        $metadata = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
        $metadata['dunning_first_failed_at'] = $metadata['dunning_first_failed_at'] ?? gmdate( 'Y-m-d H:i:s' );
        $metadata['stripe_last_invoice_id']  = (string) ( $invoice['id'] ?? '' );

        $this->subscriptions->update(
            (int) $subscription['id'],
            [
                'status'   => 'past_due',
                'metadata' => $metadata,
            ]
        );

        do_action( BillingCoreModule::HOOK_INVOICE_FAILED, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ), $invoice );
    }

    private function handle_subscription_updated( array $stripe_subscription ): void {
        $subscription = $this->find_subscription_by_gateway_id( (string) ( $stripe_subscription['id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $metadata = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];

        if ( ! empty( $stripe_subscription['default_payment_method'] ) ) {
            $metadata['stripe_default_payment_method'] = (string) $stripe_subscription['default_payment_method'];
        }

        $this->subscriptions->update(
            (int) $subscription['id'],
            [
                'status'               => $this->map_subscription_status( $stripe_subscription ),
                'gateway_customer_id'  => (string) ( $stripe_subscription['customer'] ?? $subscription['gateway_customer_id'] ?? '' ),
                'current_period_start' => ! empty( $stripe_subscription['current_period_start'] ) ? gmdate( 'Y-m-d H:i:s', (int) $stripe_subscription['current_period_start'] ) : $subscription['current_period_start'],
                'current_period_end'   => ! empty( $stripe_subscription['current_period_end'] ) ? gmdate( 'Y-m-d H:i:s', (int) $stripe_subscription['current_period_end'] ) : $subscription['current_period_end'],
                'cancel_at_period_end' => ! empty( $stripe_subscription['cancel_at_period_end'] ) ? 1 : 0,
                'cancelled_at'         => ! empty( $stripe_subscription['canceled_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $stripe_subscription['canceled_at'] ) : null,
                'metadata'             => $metadata,
            ]
        );
    }

    private function handle_subscription_deleted( array $stripe_subscription ): void {
        $subscription = $this->find_subscription_by_gateway_id( (string) ( $stripe_subscription['id'] ?? '' ) );

        if ( ! $subscription ) {
            return;
        }

        $this->engine->cancel_subscription( (int) $subscription['id'], true );
    }

    private function handle_checkout_completed( array $session ): void {
        $metadata = is_array( $session['metadata'] ?? null ) ? $session['metadata'] : [];
        $user_id  = isset( $metadata['subscriptionpro_user_id'] ) ? (int) $metadata['subscriptionpro_user_id'] : 0;
        $plan_id  = isset( $metadata['subscriptionpro_plan_id'] ) ? (int) $metadata['subscriptionpro_plan_id'] : 0;

        if ( $user_id <= 0 || $plan_id <= 0 ) {
            return;
        }

        $gateway_subscription_id = (string) ( $session['subscription'] ?? '' );
        $existing = $gateway_subscription_id ? $this->find_subscription_by_gateway_id( $gateway_subscription_id ) : null;

        update_user_meta( $user_id, 'subscriptionpro_stripe_customer_id', (string) ( $session['customer'] ?? '' ) );

        if ( $existing ) {
            return;
        }

        $subscription = $this->engine->create_subscription(
            $user_id,
            $plan_id,
            'stripe',
            [
                'status'                  => 'active',
                'gateway_customer_id'     => (string) ( $session['customer'] ?? '' ),
                'gateway_subscription_id' => $gateway_subscription_id,
                'currency'                => strtoupper( (string) ( $session['currency'] ?? 'USD' ) ),
                'metadata'                => [
                    'stripe_checkout_session_id' => (string) ( $session['id'] ?? '' ),
                    'stripe_payment_status'      => (string) ( $session['payment_status'] ?? '' ),
                ],
            ]
        );

        if ( ! empty( $session['customer_details']['email'] ) ) {
            update_user_meta( $user_id, 'subscriptionpro_billing_email', sanitize_email( (string) $session['customer_details']['email'] ) );
        }

        if ( ! empty( $session['customer_details']['name'] ) ) {
            update_user_meta( $user_id, 'subscriptionpro_billing_name', sanitize_text_field( (string) $session['customer_details']['name'] ) );
        }

        if ( ! empty( $subscription['id'] ) && ! empty( $session['payment_status'] ) && 'paid' === (string) $session['payment_status'] ) {
            do_action( 'subscriptionpro/billing/checkout_completed', (int) $subscription['id'], $subscription, $session );
        }
    }

    private function handle_payment_method_attached( array $payment_method ): void {
        $customer_id = (string) ( $payment_method['customer'] ?? '' );
        $user_id     = $this->find_user_id_by_customer( $customer_id );

        if ( $user_id <= 0 ) {
            return;
        }

        $existing = $this->payment_methods->find_where(
            [
                'gateway'                   => 'stripe',
                'gateway_payment_method_id' => (string) ( $payment_method['id'] ?? '' ),
            ],
            1,
            0
        );

        $card     = is_array( $payment_method['card'] ?? null ) ? $payment_method['card'] : [];
        $metadata = is_array( $payment_method['metadata'] ?? null ) ? $payment_method['metadata'] : [];
        $record   = [
            'user_id'                   => $user_id,
            'gateway'                   => 'stripe',
            'gateway_customer_id'       => $customer_id,
            'gateway_payment_method_id' => (string) ( $payment_method['id'] ?? '' ),
            'label'                     => sprintf(
                /* translators: 1: payment brand, 2: card ending */
                __( '%1$s ending in %2$s', 'subscriptionpro' ),
                ucfirst( (string) ( $card['brand'] ?? 'card' ) ),
                (string) ( $card['last4'] ?? '0000' )
            ),
            'brand'                     => (string) ( $card['brand'] ?? '' ),
            'last4'                     => (string) ( $card['last4'] ?? '' ),
            'expiry_month'              => (int) ( $card['exp_month'] ?? 0 ),
            'expiry_year'               => (int) ( $card['exp_year'] ?? 0 ),
            'is_default'                => empty( $existing ) ? 1 : 0,
            'metadata'                  => $metadata,
        ];

        if ( empty( $existing ) ) {
            $this->payment_methods->insert( $record );
        } else {
            $this->payment_methods->update( (int) $existing[0]['id'], $record );
        }
    }

    private function handle_customer_updated( array $customer ): void {
        $customer_id = (string) ( $customer['id'] ?? '' );
        $user_id     = $this->find_user_id_by_customer( $customer_id );

        if ( $user_id <= 0 ) {
            return;
        }

        $tax_info = [
            'name'     => sanitize_text_field( (string) ( $customer['name'] ?? '' ) ),
            'email'    => sanitize_email( (string) ( $customer['email'] ?? '' ) ),
            'phone'    => sanitize_text_field( (string) ( $customer['phone'] ?? '' ) ),
            'address'  => is_array( $customer['address'] ?? null ) ? $customer['address'] : [],
            'shipping' => is_array( $customer['shipping'] ?? null ) ? $customer['shipping'] : [],
            'tax_ids'  => is_array( $customer['tax_ids'] ?? null ) ? $customer['tax_ids'] : [],
        ];

        update_user_meta( $user_id, 'subscriptionpro_stripe_customer_tax_info', $tax_info );
        update_user_meta( $user_id, 'subscriptionpro_billing_email', $tax_info['email'] );
        update_user_meta( $user_id, 'subscriptionpro_billing_name', $tax_info['name'] );

        $address        = is_array( $tax_info['address'] ) ? $tax_info['address'] : [];
        $tax_ids        = is_array( $tax_info['tax_ids'] ) ? $tax_info['tax_ids'] : [];
        $primary_tax_id = '';

        if ( ! empty( $tax_ids[0] ) && is_array( $tax_ids[0] ) ) {
            $primary_tax_id = strtoupper( sanitize_text_field( (string) ( $tax_ids[0]['value'] ?? '' ) ) );
        }

        $table   = $this->get_customer_tax_info_table();
        $current = $table->find_by_user_id( $user_id );
        $payload = [
            'user_id'         => $user_id,
            'country_code'    => strtoupper( sanitize_text_field( (string) ( $address['country'] ?? '' ) ) ),
            'state_code'      => strtoupper( sanitize_text_field( (string) ( $address['state'] ?? '' ) ) ),
            'city'            => sanitize_text_field( (string) ( $address['city'] ?? '' ) ),
            'postal_code'     => sanitize_text_field( (string) ( $address['postal_code'] ?? '' ) ),
            'company_name'    => sanitize_text_field( (string) ( $customer['shipping']['name'] ?? $tax_info['name'] ) ),
            'tax_id'          => $primary_tax_id,
            'tax_id_verified' => '' !== $primary_tax_id ? 1 : 0,
            'is_business'     => '' !== $primary_tax_id ? 1 : 0,
            'metadata'        => [
                'source'          => 'stripe_customer_updated',
                'stripe_customer' => $customer_id,
                'stripe_tax_info' => $tax_info,
            ],
            'updated_at'      => current_time( 'mysql' ),
        ];

        if ( $current ) {
            $table->update( (int) $current['id'], $payload );
        } else {
            $table->insert( $payload );
        }
    }

    private function get_customer_tax_info_table(): CustomerTaxInfoTable {
        if ( null === $this->customer_tax_info ) {
            $this->customer_tax_info = new CustomerTaxInfoTable();
        }

        return $this->customer_tax_info;
    }

    private function find_subscription_for_invoice( array $invoice ): ?array {
        $subscription_id = (string) ( $invoice['subscription'] ?? '' );

        if ( '' !== $subscription_id ) {
            $subscription = $this->find_subscription_by_gateway_id( $subscription_id );

            if ( $subscription ) {
                return $subscription;
            }
        }

        $customer_id = (string) ( $invoice['customer'] ?? '' );
        if ( '' === $customer_id ) {
            return null;
        }

        $rows = $this->subscriptions->find_where(
            [
                'gateway'             => 'stripe',
                'gateway_customer_id' => $customer_id,
            ],
            1,
            0
        );

        return $rows[0] ?? null;
    }

    private function find_subscription_by_gateway_id( string $gateway_subscription_id ): ?array {
        if ( '' === $gateway_subscription_id ) {
            return null;
        }

        $rows = $this->subscriptions->find_where(
            [
                'gateway'                 => 'stripe',
                'gateway_subscription_id' => $gateway_subscription_id,
            ],
            1,
            0
        );

        return $rows[0] ?? null;
    }

    private function find_user_id_by_customer( string $customer_id ): int {
        if ( '' === $customer_id ) {
            return 0;
        }

        $users = get_users(
            [
                'meta_key'    => 'subscriptionpro_stripe_customer_id',
                'meta_value'  => $customer_id,
                'number'      => 1,
                'count_total' => false,
                'fields'      => 'ids',
            ]
        );

        if ( ! empty( $users[0] ) ) {
            return (int) $users[0];
        }

        $subscription = $this->subscriptions->find_where(
            [
                'gateway'             => 'stripe',
                'gateway_customer_id' => $customer_id,
            ],
            1,
            0
        );

        return (int) ( $subscription[0]['user_id'] ?? 0 );
    }

    private function map_subscription_status( array $stripe_subscription ): string {
        $status = (string) ( $stripe_subscription['status'] ?? 'incomplete' );

        if ( ! empty( $stripe_subscription['pause_collection'] ) ) {
            return 'paused';
        }

        switch ( $status ) {
            case 'active':
                return 'active';

            case 'trialing':
                return 'trialing';

            case 'past_due':
            case 'unpaid':
                return 'past_due';

            case 'canceled':
            case 'cancelled':
            case 'incomplete_expired':
                return 'cancelled';

            default:
                return 'incomplete';
        }
    }

    private function from_stripe_amount( int $amount, string $currency ): float {
        $zero_decimal = [ 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' ];

        if ( in_array( strtoupper( $currency ), $zero_decimal, true ) ) {
            return (float) $amount;
        }

        return round( $amount / 100, 6 );
    }

    private function extract_discount_amount( array $invoice, string $currency ): float {
        $total = 0.0;
        $discounts = is_array( $invoice['total_discount_amounts'] ?? null ) ? $invoice['total_discount_amounts'] : [];

        foreach ( $discounts as $discount ) {
            $total += $this->from_stripe_amount( (int) ( $discount['amount'] ?? 0 ), $currency );
        }

        return round( $total, 6 );
    }
}
