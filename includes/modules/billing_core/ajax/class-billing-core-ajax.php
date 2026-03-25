<?php
/**
 * Billing core AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\ajax;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\RefundDispatcher;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\AbstractAjaxHandler;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BillingCoreAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    private ?BillingEngine $engine = null;

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_reorder_plans' => [
                    'handler' => [ $this, 'handle_reorder_plans' ],
                    'nonce'   => 'subscriptionpro_billing_admin',
                    'cap'     => 'manage_options',
                ],
                'subscriptionpro_save_billing_settings' => [ $this, 'handle_save_settings' ],
                'subscriptionpro_save_billing_plan'     => [ $this, 'handle_save_plan' ],
                'subscriptionpro_billing_plan_action'   => [ $this, 'handle_plan_action' ],
                'subscriptionpro_billing_subscription_action' => [ $this, 'handle_subscription_action' ],
                'subscriptionpro_billing_invoice_action' => [ $this, 'handle_invoice_action' ],
            ]
        );
    }

    public function handle_reorder_plans(): void {
        $order = isset( $_POST['order'] ) ? (array) wp_unslash( $_POST['order'] ) : [];
        $table = new PlansTable();

        foreach ( array_values( $order ) as $index => $plan_id ) {
            $table->update( (int) $plan_id, [ 'sort_order' => $index + 1 ] );
        }

        $this->send_success(
            [
                'message' => __( 'Plan order updated.', 'subscriptionpro' ),
                'reload'  => 150,
            ]
        );
    }

    public function handle_save_settings(): void {
        $data = $this->sanitize_fields(
            (array) wp_unslash( $_POST ),
            [
                'billing_gateway_manual_enabled'   => [ 'type' => 'bool', 'default' => true ],
                'billing_gateway_stripe_enabled'   => [ 'type' => 'bool', 'default' => false ],
                'billing_gateway_paypal_enabled'   => [ 'type' => 'bool', 'default' => false ],
                'billing_gateway_paddle_enabled'   => [ 'type' => 'bool', 'default' => false ],
                'billing_gateway_razorpay_enabled' => [ 'type' => 'bool', 'default' => false ],
                'billing_gateway_mollie_enabled'   => [ 'type' => 'bool', 'default' => false ],
                'billing_currency'                 => [ 'type' => 'select', 'default' => 'USD', 'options' => [ 'USD', 'EUR', 'GBP', 'INR', 'AUD', 'CAD' ] ],
                'billing_invoice_prefix'           => [ 'type' => 'text', 'default' => 'INV' ],
                'billing_pdf_enabled'              => [ 'type' => 'bool', 'default' => true ],
                'billing_tax_enabled'              => [ 'type' => 'bool', 'default' => false ],
                'billing_dunning_schedule'         => [ 'type' => 'text', 'default' => '3,7,14,21' ],
                'stripe_secret_key'               => [ 'type' => 'text', 'default' => '' ],
                'stripe_publishable_key'          => [ 'type' => 'text', 'default' => '' ],
                'stripe_webhook_secret'           => [ 'type' => 'text', 'default' => '' ],
                'stripe_mode'                     => [ 'type' => 'select', 'default' => 'test', 'options' => [ 'test', 'live' ] ],
                'stripe_tax_enabled'              => [ 'type' => 'bool', 'default' => false ],
                'stripe_express_checkout_enabled' => [ 'type' => 'bool', 'default' => false ],
                'paypal_client_id'                => [ 'type' => 'text', 'default' => '' ],
                'paypal_client_secret'            => [ 'type' => 'text', 'default' => '' ],
                'paypal_sandbox_mode'             => [ 'type' => 'bool', 'default' => true ],
                'paypal_webhook_id'               => [ 'type' => 'text', 'default' => '' ],
                'paypal_smart_buttons_enabled'    => [ 'type' => 'bool', 'default' => true ],
                'paddle_seller_id'                => [ 'type' => 'text', 'default' => '' ],
                'paddle_api_key'                  => [ 'type' => 'text', 'default' => '' ],
                'paddle_client_token'             => [ 'type' => 'text', 'default' => '' ],
                'paddle_webhook_secret'           => [ 'type' => 'text', 'default' => '' ],
                'paddle_sandbox_mode'             => [ 'type' => 'bool', 'default' => true ],
                'razorpay_key_id'                 => [ 'type' => 'text', 'default' => '' ],
                'razorpay_key_secret'             => [ 'type' => 'text', 'default' => '' ],
                'razorpay_webhook_secret'         => [ 'type' => 'text', 'default' => '' ],
                'mollie_api_key'                  => [ 'type' => 'text', 'default' => '' ],
                'manual_payment_instructions_html'=> [ 'type' => 'textarea', 'default' => '' ],
                'manual_payment_confirmation_template_key' => [ 'type' => 'text', 'default' => 'manual_payment_pending' ],
            ]
        );

        $data['billing_dunning_schedule'] = $this->normalize_dunning_schedule( (string) ( $data['billing_dunning_schedule'] ?? '3,7,14,21' ) );

        $billing_settings = [
            'billing_gateway_manual_enabled'   => (bool) ( $data['billing_gateway_manual_enabled'] ?? false ),
            'billing_gateway_stripe_enabled'   => (bool) ( $data['billing_gateway_stripe_enabled'] ?? false ),
            'billing_gateway_paypal_enabled'   => (bool) ( $data['billing_gateway_paypal_enabled'] ?? false ),
            'billing_gateway_paddle_enabled'   => (bool) ( $data['billing_gateway_paddle_enabled'] ?? false ),
            'billing_gateway_razorpay_enabled' => (bool) ( $data['billing_gateway_razorpay_enabled'] ?? false ),
            'billing_gateway_mollie_enabled'   => (bool) ( $data['billing_gateway_mollie_enabled'] ?? false ),
            'billing_currency'                 => (string) ( $data['billing_currency'] ?? 'USD' ),
            'billing_invoice_prefix'           => (string) ( $data['billing_invoice_prefix'] ?? 'INV' ),
            'billing_pdf_enabled'              => (bool) ( $data['billing_pdf_enabled'] ?? true ),
            'billing_tax_enabled'              => (bool) ( $data['billing_tax_enabled'] ?? false ),
            'billing_dunning_schedule'         => (string) ( $data['billing_dunning_schedule'] ?? '3,7,14,21' ),
        ];

        $module_payloads = [
            'stripe'    => [
                'stripe_secret_key'               => (string) ( $data['stripe_secret_key'] ?? '' ),
                'stripe_publishable_key'          => (string) ( $data['stripe_publishable_key'] ?? '' ),
                'stripe_webhook_secret'           => (string) ( $data['stripe_webhook_secret'] ?? '' ),
                'stripe_mode'                     => (string) ( $data['stripe_mode'] ?? 'test' ),
                'stripe_tax_enabled'              => (bool) ( $data['stripe_tax_enabled'] ?? false ),
                'stripe_express_checkout_enabled' => (bool) ( $data['stripe_express_checkout_enabled'] ?? false ),
            ],
            'paypal'    => [
                'paypal_client_id'             => (string) ( $data['paypal_client_id'] ?? '' ),
                'paypal_client_secret'         => (string) ( $data['paypal_client_secret'] ?? '' ),
                'paypal_sandbox_mode'          => (bool) ( $data['paypal_sandbox_mode'] ?? true ),
                'paypal_webhook_id'            => (string) ( $data['paypal_webhook_id'] ?? '' ),
                'paypal_smart_buttons_enabled' => (bool) ( $data['paypal_smart_buttons_enabled'] ?? true ),
            ],
            'paddle'    => [
                'paddle_seller_id'      => (string) ( $data['paddle_seller_id'] ?? '' ),
                'paddle_api_key'        => (string) ( $data['paddle_api_key'] ?? '' ),
                'paddle_client_token'   => (string) ( $data['paddle_client_token'] ?? '' ),
                'paddle_webhook_secret' => (string) ( $data['paddle_webhook_secret'] ?? '' ),
                'paddle_sandbox_mode'   => (bool) ( $data['paddle_sandbox_mode'] ?? true ),
            ],
            'razorpay' => [
                'razorpay_key_id'         => (string) ( $data['razorpay_key_id'] ?? '' ),
                'razorpay_key_secret'     => (string) ( $data['razorpay_key_secret'] ?? '' ),
                'razorpay_webhook_secret' => (string) ( $data['razorpay_webhook_secret'] ?? '' ),
            ],
            'mollie'    => [
                'mollie_api_key' => (string) ( $data['mollie_api_key'] ?? '' ),
            ],
            'manual'    => [
                'manual_payment_instructions_html'         => wp_kses_post( (string) ( $data['manual_payment_instructions_html'] ?? '' ) ),
                'manual_payment_confirmation_template_key' => sanitize_key( (string) ( $data['manual_payment_confirmation_template_key'] ?? 'manual_payment_pending' ) ),
            ],
        ];

        $ok = $this->plugin->settings->save_module_settings( 'billing', $billing_settings );
        if ( ! $ok ) {
            $this->send_error( __( 'Failed to save billing settings.', 'subscriptionpro' ), 500, 'save_failed' );
        }

        foreach ( $module_payloads as $module_id => $payload ) {
            $this->plugin->settings->save_module_settings( $module_id, $payload );
        }

        $this->send_success(
            [
                'message'       => __( 'Billing and gateway settings saved.', 'subscriptionpro' ),
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:billing-settings-saved',
                        'detail' => [ 'module' => 'billing_core' ],
                    ],
                ],
            ]
        );
    }

    public function handle_save_plan(): void {
        $plan_id  = isset( $_POST['billing_plan_id'] ) ? absint( wp_unslash( (string) $_POST['billing_plan_id'] ) ) : 0;
        $features = isset( $_POST['features'] )
            ? array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'trim', explode( "\n", (string) wp_unslash( $_POST['features'] ) ) ) ) ) )
            : [];
        $data     = [
            'name'                   => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '',
            'slug'                   => isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( (string) $_POST['slug'] ) ) : '',
            'description'            => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['description'] ) ) : '',
            'price'                  => isset( $_POST['price'] ) ? (float) wp_unslash( (string) $_POST['price'] ) : 0,
            'currency'               => isset( $_POST['currency'] ) ? sanitize_key( wp_unslash( (string) $_POST['currency'] ) ) : 'USD',
            'billing_interval'       => isset( $_POST['billing_interval'] ) ? sanitize_key( wp_unslash( (string) $_POST['billing_interval'] ) ) : 'month',
            'billing_interval_count' => isset( $_POST['billing_interval_count'] ) ? (int) wp_unslash( (string) $_POST['billing_interval_count'] ) : 1,
            'trial_days'             => isset( $_POST['trial_days'] ) ? (int) wp_unslash( (string) $_POST['trial_days'] ) : 0,
            'setup_fee'              => isset( $_POST['setup_fee'] ) ? (float) wp_unslash( (string) $_POST['setup_fee'] ) : 0,
            'is_active'              => ! empty( $_POST['is_active'] ) ? 1 : 0,
            'metadata'               => [ 'features' => $features ],
        ];

        $table = new PlansTable();
        $data['slug'] = $this->generate_plan_slug( $table, (string) $data['name'], (string) $data['slug'], $plan_id );

        if ( $plan_id > 0 ) {
            $table->update( $plan_id, $data );
            $message = __( 'Plan updated.', 'subscriptionpro' );
        } else {
            $data['sort_order'] = max( 1, $table->count( [] ) + 1 );
            $plan_id            = (int) $table->insert( $data );
            $message            = __( 'Plan created.', 'subscriptionpro' );
        }

        $this->send_success(
            [
                'message'  => $message,
                'redirect' => $this->get_admin_page_url( 'plans', [ 'plan_id' => $plan_id ] ),
            ]
        );
    }

    public function handle_plan_action(): void {
        $action  = isset( $_POST['billing_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['billing_action'] ) ) : '';
        $plan_id = isset( $_POST['plan_id'] ) ? absint( wp_unslash( (string) $_POST['plan_id'] ) ) : 0;
        $table   = new PlansTable();
        $plan    = $table->find( $plan_id );

        if ( ! $plan ) {
            $this->send_error( __( 'Plan not found.', 'subscriptionpro' ), 404, 'plan_not_found' );
        }

        if ( 'toggle_active' === $action ) {
            $table->update( $plan_id, [ 'is_active' => empty( $plan['is_active'] ) ? 1 : 0 ] );
            $this->send_success(
                [
                    'message' => __( 'Plan status updated.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        if ( 'duplicate' === $action ) {
            $copy = $plan;
            unset( $copy['id'] );
            $copy['slug']       = sanitize_title( (string) $plan['slug'] . '-copy-' . wp_rand( 10, 99 ) );
            $copy['name']       = (string) $plan['name'] . ' Copy';
            $copy['sort_order'] = max( 1, $table->count( [] ) + 1 );
            $table->insert( $copy );
            $this->send_success(
                [
                    'message' => __( 'Plan duplicated.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        $this->send_error( __( 'Unsupported plan action.', 'subscriptionpro' ), 400, 'unsupported_plan_action' );
    }

    public function handle_subscription_action(): void {
        $action          = isset( $_POST['billing_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['billing_action'] ) ) : '';
        $subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_id'] ) ) : 0;
        $table           = new SubscriptionsTable();

        if ( 'cancel' === $action ) {
            $this->engine()->cancel_subscription( $subscription_id, false );
            $this->send_success(
                [
                    'message' => __( 'Subscription set to cancel at period end.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        if ( 'pause' === $action ) {
            $this->engine()->pause_subscription( $subscription_id, null );
            $this->send_success(
                [
                    'message' => __( 'Subscription paused.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        if ( 'resume' === $action ) {
            $this->engine()->resume_subscription( $subscription_id );
            $this->send_success(
                [
                    'message' => __( 'Subscription resumed.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        if ( 'activate' === $action ) {
            $table->update( $subscription_id, [ 'status' => 'active', 'pause_start' => null, 'pause_end' => null ] );
            $this->send_success(
                [
                    'message' => __( 'Subscription marked active.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        $this->send_error( __( 'Unsupported subscription action.', 'subscriptionpro' ), 400, 'unsupported_subscription_action' );
    }

    public function handle_invoice_action(): void {
        $action     = isset( $_POST['billing_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['billing_action'] ) ) : '';
        $invoice_id = isset( $_POST['invoice_id'] ) ? absint( wp_unslash( (string) $_POST['invoice_id'] ) ) : 0;
        $table      = new InvoicesTable();
        $invoice    = $table->find( $invoice_id );

        if ( ! $invoice ) {
            $this->send_error( __( 'Invoice not found.', 'subscriptionpro' ), 404, 'invoice_not_found' );
        }

        if ( 'void' === $action ) {
            $table->update( $invoice_id, [ 'status' => 'void', 'voided_at' => gmdate( 'Y-m-d H:i:s' ) ] );
            $this->send_success(
                [
                    'message' => __( 'Invoice voided.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        if ( 'refund' === $action ) {
            if ( 'paid' !== (string) ( $invoice['status'] ?? '' ) ) {
                $this->send_error( __( 'Only paid invoices can be refunded.', 'subscriptionpro' ), 400, 'invoice_not_paid' );
            }

            $already_refunded = (float) ( $invoice['refunded_amount'] ?? 0 );
            $invoice_total    = max( 0, (float) ( $invoice['total'] ?? 0 ) );
            $refund_amount    = round( $invoice_total - $already_refunded, 6 );

            if ( $refund_amount <= 0 ) {
                $this->send_error( __( 'This invoice has already been refunded.', 'subscriptionpro' ), 400, 'invoice_already_refunded' );
            }

            try {
                $refund_response = ( new RefundDispatcher( $this->plugin ) )->refund_invoice( $invoice, $refund_amount );
            } catch ( \Throwable $throwable ) {
                $this->send_error( $throwable->getMessage(), 400, 'refund_failed' );
            }

            $metadata                   = is_array( $invoice['metadata'] ?? null ) ? $invoice['metadata'] : [];
            $metadata['refund_response']= $refund_response;
            $metadata['refund_amount']  = $refund_amount;

            $table->update(
                $invoice_id,
                [
                    'status'          => 'refunded',
                    'refunded_amount' => $already_refunded + $refund_amount,
                    'refunded_at'     => gmdate( 'Y-m-d H:i:s' ),
                    'metadata'        => $metadata,
                    'notes'           => trim( (string) ( $invoice['notes'] ?? '' ) . "\n" . __( 'Refund processed from billing admin.', 'subscriptionpro' ) ),
                ]
            );

            do_action(
                'subscriptionpro/billing/refund_processed',
                [
                    'invoice_id'      => $invoice_id,
                    'invoice_number'  => (string) ( $invoice['invoice_number'] ?? '' ),
                    'subscription_id' => (int) ( $invoice['subscription_id'] ?? 0 ),
                    'user_id'         => (int) ( $invoice['user_id'] ?? 0 ),
                    'amount'          => $refund_amount,
                    'currency'        => (string) ( $invoice['currency'] ?? 'USD' ),
                    'gateway'         => (string) ( $invoice['gateway'] ?? '' ),
                    'gateway_result'  => $refund_response,
                ]
            );

            $this->send_success(
                [
                    'message' => __( 'Refund processed successfully.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        $this->send_error( __( 'Unsupported invoice action.', 'subscriptionpro' ), 400, 'unsupported_invoice_action' );
    }

    private function engine(): BillingEngine {
        if ( null === $this->engine ) {
            $this->engine = new BillingEngine( $this->plugin );
        }

        return $this->engine;
    }

    private function get_admin_page_url( string $page, array $params = [] ): string {
        return add_query_arg(
            array_merge( [ 'page' => 'subscriptionpro-dashboard', 'ug_page' => $page ], $params ),
            admin_url( 'admin.php' )
        );
    }

    private function normalize_dunning_schedule( string $value ): string {
        $days = array_values(
            array_filter(
                array_map(
                    'absint',
                    preg_split( '/\s*,\s*/', $value ) ?: []
                ),
                static fn( int $day ): bool => $day > 0
            )
        );

        return empty( $days ) ? '3,7,14,21' : implode( ',', $days );
    }

    private function generate_plan_slug( PlansTable $table, string $name, string $requested_slug, int $plan_id ): string {
        $base_slug = sanitize_title( '' !== trim( $requested_slug ) ? $requested_slug : $name );
        $base_slug = '' !== $base_slug ? $base_slug : 'plan';
        $slug      = $base_slug;
        $suffix    = 2;

        while ( $this->plan_slug_exists_for_other_plan( $table, $slug, $plan_id ) ) {
            $slug = $base_slug . '-' . $suffix;
            ++$suffix;
        }

        return $slug;
    }

    private function plan_slug_exists_for_other_plan( PlansTable $table, string $slug, int $plan_id ): bool {
        $plan = $table->find_by_slug( $slug );

        return $plan && (int) ( $plan['id'] ?? 0 ) !== $plan_id;
    }
}
