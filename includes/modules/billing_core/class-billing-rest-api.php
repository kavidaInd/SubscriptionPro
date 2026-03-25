<?php
/**
 * Billing REST API routes.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BillingRestApi {

    private Plugin $plugin;

    private BillingEngine $engine;

    private SubscriptionsTable $subscriptions;

    private InvoicesTable $invoices;

    public function __construct( Plugin $plugin, BillingEngine $engine ) {
        $this->plugin        = $plugin;
        $this->engine        = $engine;
        $this->subscriptions = new SubscriptionsTable();
        $this->invoices      = new InvoicesTable();
    }

    public function register_routes(): void {
        register_rest_route(
            'subscriptionpro/v1',
            '/billing/plans',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_plans' ],
                'permission_callback' => '__return_true',
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/billing/plans/(?P<id>\d+)',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_plan' ],
                'permission_callback' => '__return_true',
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/billing/subscriptions',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_subscriptions' ],
                'permission_callback' => [ $this, 'can_access_account_data' ],
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/billing/subscriptions/(?P<id>\d+)',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_subscription' ],
                'permission_callback' => [ $this, 'can_access_account_data' ],
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/billing/subscriptions/(?P<id>\d+)/cancel',
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'cancel_subscription' ],
                'permission_callback' => [ $this, 'can_access_account_data' ],
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/billing/subscriptions/(?P<id>\d+)/pause',
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'pause_subscription' ],
                'permission_callback' => [ $this, 'can_access_account_data' ],
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/billing/subscriptions/(?P<id>\d+)/resume',
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'resume_subscription' ],
                'permission_callback' => [ $this, 'can_access_account_data' ],
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/billing/subscriptions/(?P<id>\d+)/change-plan',
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'change_plan' ],
                'permission_callback' => [ $this, 'can_access_account_data' ],
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/billing/invoices',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_invoices' ],
                'permission_callback' => [ $this, 'can_access_account_data' ],
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/billing/invoices/(?P<id>\d+)',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_invoice' ],
                'permission_callback' => [ $this, 'can_access_account_data' ],
            ]
        );
    }

    public function can_access_account_data( \WP_REST_Request $request ) {
        if ( current_user_can( $this->plugin->get_capability() ) ) {
            return true;
        }

        if ( ! is_user_logged_in() ) {
            return new \WP_Error(
                'subscriptionpro_rest_auth_required',
                __( 'You must be logged in to access billing data.', 'subscriptionpro' ),
                [ 'status' => 401 ]
            );
        }

        $target_user_id = $this->resolve_target_user_id( $request );

        if ( $target_user_id !== get_current_user_id() ) {
            return new \WP_Error(
                'subscriptionpro_rest_forbidden',
                __( 'You do not have permission to access this billing resource.', 'subscriptionpro' ),
                [ 'status' => 403 ]
            );
        }

        return true;
    }

    public function get_plans( \WP_REST_Request $request ): \WP_REST_Response {
        $active_only = ! in_array( strtolower( (string) $request->get_param( 'active_only' ) ), [ '0', 'false', 'no' ], true );
        $plans       = array_map( [ $this, 'normalize_plan' ], $this->engine->get_all_plans( $active_only ) );

        return new \WP_REST_Response(
            [
                'success' => true,
                'plans'   => $plans,
            ]
        );
    }

    public function get_plan( \WP_REST_Request $request ): \WP_REST_Response {
        $plan = $this->engine->get_plan( (int) $request['id'] );

        if ( ! $plan ) {
            return new \WP_REST_Response(
                [
                    'success' => false,
                    'message' => __( 'Plan not found.', 'subscriptionpro' ),
                ],
                404
            );
        }

        return new \WP_REST_Response(
            [
                'success' => true,
                'plan'    => $this->normalize_plan( $plan ),
            ]
        );
    }

    public function get_subscriptions( \WP_REST_Request $request ): \WP_REST_Response {
        $user_id       = $this->resolve_target_user_id( $request );
        $status        = sanitize_key( (string) $request->get_param( 'status' ) ?: 'all' );
        $subscriptions = array_map( [ $this, 'normalize_subscription' ], $this->engine->get_user_subscriptions( $user_id, $status ) );

        return new \WP_REST_Response(
            [
                'success'       => true,
                'user_id'       => $user_id,
                'subscriptions' => $subscriptions,
            ]
        );
    }

    public function get_subscription( \WP_REST_Request $request ): \WP_REST_Response {
        $subscription = $this->subscriptions->find( (int) $request['id'] );

        if ( ! $subscription ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => __( 'Subscription not found.', 'subscriptionpro' ) ], 404 );
        }

        $this->assert_resource_owner( $subscription, $request );

        return new \WP_REST_Response(
            [
                'success'      => true,
                'subscription' => $this->normalize_subscription( $subscription ),
            ]
        );
    }

    public function cancel_subscription( \WP_REST_Request $request ): \WP_REST_Response {
        $subscription = $this->subscriptions->find( (int) $request['id'] );

        if ( ! $subscription ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => __( 'Subscription not found.', 'subscriptionpro' ) ], 404 );
        }

        $this->assert_resource_owner( $subscription, $request );

        $immediate = rest_sanitize_boolean( $request->get_param( 'immediate' ) );
        $result    = $this->engine->cancel_subscription( (int) $subscription['id'], $immediate );

        return new \WP_REST_Response(
            [
                'success'      => (bool) $result,
                'message'      => $result ? __( 'Subscription updated successfully.', 'subscriptionpro' ) : __( 'Unable to cancel the subscription.', 'subscriptionpro' ),
                'subscription' => $result ? $this->normalize_subscription( (array) $this->engine->get_subscription( (int) $subscription['id'] ) ) : null,
            ],
            $result ? 200 : 500
        );
    }

    public function pause_subscription( \WP_REST_Request $request ): \WP_REST_Response {
        $subscription = $this->subscriptions->find( (int) $request['id'] );

        if ( ! $subscription ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => __( 'Subscription not found.', 'subscriptionpro' ) ], 404 );
        }

        $this->assert_resource_owner( $subscription, $request );

        $resume_date = $request->get_param( 'resume_date' );
        $result      = $this->engine->pause_subscription( (int) $subscription['id'], is_string( $resume_date ) && '' !== trim( $resume_date ) ? sanitize_text_field( $resume_date ) : null );

        return new \WP_REST_Response(
            [
                'success'      => (bool) $result,
                'message'      => $result ? __( 'Subscription paused successfully.', 'subscriptionpro' ) : __( 'Unable to pause the subscription.', 'subscriptionpro' ),
                'subscription' => $result ? $this->normalize_subscription( (array) $this->engine->get_subscription( (int) $subscription['id'] ) ) : null,
            ],
            $result ? 200 : 500
        );
    }

    public function resume_subscription( \WP_REST_Request $request ): \WP_REST_Response {
        $subscription = $this->subscriptions->find( (int) $request['id'] );

        if ( ! $subscription ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => __( 'Subscription not found.', 'subscriptionpro' ) ], 404 );
        }

        $this->assert_resource_owner( $subscription, $request );

        $result = $this->engine->resume_subscription( (int) $subscription['id'] );

        return new \WP_REST_Response(
            [
                'success'      => (bool) $result,
                'message'      => $result ? __( 'Subscription resumed successfully.', 'subscriptionpro' ) : __( 'Unable to resume the subscription.', 'subscriptionpro' ),
                'subscription' => $result ? $this->normalize_subscription( (array) $this->engine->get_subscription( (int) $subscription['id'] ) ) : null,
            ],
            $result ? 200 : 500
        );
    }

    public function change_plan( \WP_REST_Request $request ): \WP_REST_Response {
        $subscription = $this->subscriptions->find( (int) $request['id'] );

        if ( ! $subscription ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => __( 'Subscription not found.', 'subscriptionpro' ) ], 404 );
        }

        $this->assert_resource_owner( $subscription, $request );

        $plan_id         = absint( (string) $request->get_param( 'plan_id' ) );
        $proration_mode  = sanitize_key( (string) $request->get_param( 'proration_mode' ) ?: 'next_period' );
        $updated         = $this->engine->change_plan( (int) $subscription['id'], $plan_id, $proration_mode );

        if ( empty( $updated ) ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => __( 'Unable to change the subscription plan.', 'subscriptionpro' ) ], 400 );
        }

        return new \WP_REST_Response(
            [
                'success'      => true,
                'message'      => __( 'Subscription plan updated.', 'subscriptionpro' ),
                'subscription' => $this->normalize_subscription( $updated ),
            ]
        );
    }

    public function get_invoices( \WP_REST_Request $request ): \WP_REST_Response {
        $user_id   = $this->resolve_target_user_id( $request );
        $status    = sanitize_key( (string) $request->get_param( 'status' ) );
        $conditions = [ 'user_id' => $user_id ];

        if ( '' !== $status && 'all' !== $status ) {
            $conditions['status'] = $status;
        }

        $invoices = array_map( [ $this, 'normalize_invoice' ], $this->invoices->find_where( $conditions, 200, 0 ) );

        return new \WP_REST_Response(
            [
                'success' => true,
                'user_id' => $user_id,
                'invoices'=> $invoices,
            ]
        );
    }

    public function get_invoice( \WP_REST_Request $request ): \WP_REST_Response {
        $invoice = $this->invoices->find( (int) $request['id'] );

        if ( ! $invoice ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => __( 'Invoice not found.', 'subscriptionpro' ) ], 404 );
        }

        $this->assert_resource_owner( $invoice, $request );

        return new \WP_REST_Response(
            [
                'success' => true,
                'invoice' => $this->normalize_invoice( $invoice ),
            ]
        );
    }

    private function resolve_target_user_id( \WP_REST_Request $request ): int {
        $requested_user_id = absint( (string) $request->get_param( 'user_id' ) );

        if ( $requested_user_id > 0 && current_user_can( $this->plugin->get_capability() ) ) {
            return $requested_user_id;
        }

        return get_current_user_id();
    }

    private function assert_resource_owner( array $resource, \WP_REST_Request $request ): void {
        if ( current_user_can( $this->plugin->get_capability() ) ) {
            return;
        }

        if ( (int) ( $resource['user_id'] ?? 0 ) !== $this->resolve_target_user_id( $request ) ) {
            wp_die(
                esc_html__( 'You do not have permission to access this resource.', 'subscriptionpro' ),
                403
            );
        }
    }

    private function normalize_plan( array $plan ): array {
        return [
            'id'                     => (int) ( $plan['id'] ?? 0 ),
            'name'                   => (string) ( $plan['name'] ?? '' ),
            'slug'                   => (string) ( $plan['slug'] ?? '' ),
            'description'            => (string) ( $plan['description'] ?? '' ),
            'price'                  => (float) ( $plan['price'] ?? 0 ),
            'currency'               => (string) ( $plan['currency'] ?? 'USD' ),
            'billing_interval'       => (string) ( $plan['billing_interval'] ?? 'month' ),
            'billing_interval_count' => (int) ( $plan['billing_interval_count'] ?? 1 ),
            'trial_days'             => (int) ( $plan['trial_days'] ?? 0 ),
            'setup_fee'              => (float) ( $plan['setup_fee'] ?? 0 ),
            'is_active'              => ! empty( $plan['is_active'] ),
            'metadata'               => is_array( $plan['metadata'] ?? null ) ? $plan['metadata'] : [],
        ];
    }

    private function normalize_subscription( array $subscription ): array {
        $plan = $this->engine->get_plan( (int) ( $subscription['plan_id'] ?? 0 ) );

        return [
            'id'                    => (int) ( $subscription['id'] ?? 0 ),
            'user_id'               => (int) ( $subscription['user_id'] ?? 0 ),
            'plan_id'               => (int) ( $subscription['plan_id'] ?? 0 ),
            'status'                => (string) ( $subscription['status'] ?? 'inactive' ),
            'gateway'               => (string) ( $subscription['gateway'] ?? 'manual' ),
            'amount'                => (float) ( $subscription['amount'] ?? 0 ),
            'currency'              => (string) ( $subscription['currency'] ?? 'USD' ),
            'current_period_start'  => (string) ( $subscription['current_period_start'] ?? '' ),
            'current_period_end'    => (string) ( $subscription['current_period_end'] ?? '' ),
            'trial_start'           => (string) ( $subscription['trial_start'] ?? '' ),
            'trial_end'             => (string) ( $subscription['trial_end'] ?? '' ),
            'cancel_at_period_end'  => ! empty( $subscription['cancel_at_period_end'] ),
            'cancelled_at'          => (string) ( $subscription['cancelled_at'] ?? '' ),
            'created_at'            => (string) ( $subscription['created_at'] ?? '' ),
            'updated_at'            => (string) ( $subscription['updated_at'] ?? '' ),
            'metadata'              => is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [],
            'plan'                  => $plan ? $this->normalize_plan( $plan ) : null,
        ];
    }

    private function normalize_invoice( array $invoice ): array {
        return [
            'id'                        => (int) ( $invoice['id'] ?? 0 ),
            'subscription_id'           => (int) ( $invoice['subscription_id'] ?? 0 ),
            'user_id'                   => (int) ( $invoice['user_id'] ?? 0 ),
            'invoice_number'            => (string) ( $invoice['invoice_number'] ?? '' ),
            'status'                    => (string) ( $invoice['status'] ?? 'draft' ),
            'type'                      => (string) ( $invoice['type'] ?? 'invoice' ),
            'gateway'                   => (string) ( $invoice['gateway'] ?? 'manual' ),
            'gateway_invoice_id'        => (string) ( $invoice['gateway_invoice_id'] ?? '' ),
            'gateway_payment_intent_id' => (string) ( $invoice['gateway_payment_intent_id'] ?? '' ),
            'subtotal'                  => (float) ( $invoice['subtotal'] ?? 0 ),
            'tax_amount'                => (float) ( $invoice['tax_amount'] ?? 0 ),
            'discount_amount'           => (float) ( $invoice['discount_amount'] ?? 0 ),
            'total'                     => (float) ( $invoice['total'] ?? 0 ),
            'currency'                  => (string) ( $invoice['currency'] ?? 'USD' ),
            'paid_at'                   => (string) ( $invoice['paid_at'] ?? '' ),
            'due_at'                    => (string) ( $invoice['due_at'] ?? '' ),
            'pdf_path'                  => (string) ( $invoice['pdf_path'] ?? '' ),
            'notes'                     => (string) ( $invoice['notes'] ?? '' ),
            'metadata'                  => is_array( $invoice['metadata'] ?? null ) ? $invoice['metadata'] : [],
        ];
    }
}
