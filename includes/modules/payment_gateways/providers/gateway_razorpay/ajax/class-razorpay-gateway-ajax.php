<?php
/**
 * Razorpay gateway AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_razorpay\ajax;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\gateway_razorpay\RazorpayGatewayClient;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RazorpayGatewayAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    private ?RazorpayGatewayClient $client = null;

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_razorpay_save_settings'   => [ $this, 'handle_save_settings' ],
                'subscriptionpro_razorpay_test_connection' => [ $this, 'handle_test_connection' ],
                'subscriptionpro_razorpay_create_order'    => [
                    'handler' => [ $this, 'handle_create_order' ],
                    'nonce'   => 'subscriptionpro_razorpay_checkout',
                    'public'  => true,
                    'cap'     => '',
                ],
                'subscriptionpro_razorpay_verify_payment'  => [
                    'handler' => [ $this, 'handle_verify_payment' ],
                    'nonce'   => 'subscriptionpro_razorpay_checkout',
                    'public'  => true,
                    'cap'     => '',
                ],
            ]
        );
    }

    public function handle_save_settings(): void {
        $data = $this->sanitize_fields(
            (array) wp_unslash( $_POST ),
            [
                'razorpay_key_id'         => [ 'type' => 'text', 'default' => '' ],
                'razorpay_key_secret'     => [ 'type' => 'text', 'default' => '' ],
                'razorpay_webhook_secret' => [ 'type' => 'text', 'default' => '' ],
            ]
        );

        if ( ! $this->plugin->settings->save_module_settings( 'razorpay', $data ) ) {
            $this->send_error( __( 'Razorpay settings could not be saved.', 'subscriptionpro' ), 500, 'save_failed' );
        }

        $this->send_success(
            [
                'message'       => __( 'Razorpay settings saved.', 'subscriptionpro' ),
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:gateway-settings-saved',
                        'detail' => [ 'gateway' => 'razorpay' ],
                    ],
                ],
            ]
        );
    }

    public function handle_test_connection(): void {
        try {
            $probe = $this->client()->create_order(
                [
                    'amount'          => 100,
                    'currency'        => 'INR',
                    'receipt'         => 'subscriptionpro-test-' . time(),
                    'payment_capture' => 1,
                ]
            );

            $this->send_success(
                [
                    'message'       => __( 'Razorpay API connection succeeded.', 'subscriptionpro' ),
                    'data'          => $probe,
                    'trigger_event' => [
                        [
                            'name'   => 'subscriptionpro:gateway-connection-tested',
                            'detail' => [ 'gateway' => 'razorpay', 'status' => 'success' ],
                        ],
                    ],
                ]
            );
        } catch ( \Throwable $throwable ) {
            $this->send_error( $throwable->getMessage(), 400, 'razorpay_connection_failed' );
        }
    }

    public function handle_create_order(): void {
        $plan_id = isset( $_POST['plan_id'] ) ? absint( wp_unslash( (string) $_POST['plan_id'] ) ) : 0;
        $plan    = $plan_id > 0 ? ( new PlansTable() )->find( $plan_id ) : null;

        if ( ! $plan || empty( $plan['is_active'] ) ) {
            $this->send_error( __( 'The selected plan is not available.', 'subscriptionpro' ), 404, 'plan_not_found' );
        }

        $user_id = get_current_user_id();
        $email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
        $name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '';

        if ( $user_id <= 0 ) {
            if ( '' === $email || ! is_email( $email ) ) {
                $this->send_error( __( 'A valid email address is required to continue with Razorpay.', 'subscriptionpro' ), 400, 'missing_email' );
            }

            $user_id = $this->resolve_or_create_checkout_user( $email, $name );

            if ( $user_id <= 0 ) {
                $this->send_error( __( 'Unable to prepare a subscriber account for Razorpay checkout.', 'subscriptionpro' ), 500, 'user_create_failed' );
            }
        } else {
            $user  = get_userdata( $user_id );
            $email = $user ? (string) $user->user_email : $email;
            $name  = $user ? (string) $user->display_name : $name;
        }

        try {
            $razorpay_plan_id = $this->resolve_plan_id( $plan );
            $subscription     = $this->client()->create_subscription(
                [
                    'plan_id'         => $razorpay_plan_id,
                    'customer_notify' => 1,
                    'quantity'        => 1,
                    'total_count'     => 0,
                    'notes'           => [
                        'subscriptionpro_user_id' => (string) $user_id,
                        'subscriptionpro_plan_id' => (string) $plan['id'],
                        'subscriptionpro_email'   => $email,
                    ],
                ]
            );

            $gateway_subscription_id = (string) ( $subscription['id'] ?? '' );

            if ( '' === $gateway_subscription_id ) {
                throw new \RuntimeException( __( 'Razorpay did not return a subscription identifier.', 'subscriptionpro' ) );
            }

            $local_subscription = ( new BillingEngine( $this->plugin ) )->create_subscription(
                $user_id,
                (int) $plan['id'],
                'razorpay',
                [
                    'status'                  => 'approval_pending',
                    'currency'                => (string) ( $plan['currency'] ?? 'INR' ),
                    'gateway_subscription_id' => $gateway_subscription_id,
                    'metadata'                => [
                        'razorpay_plan_id'          => $razorpay_plan_id,
                        'razorpay_status'           => (string) ( $subscription['status'] ?? '' ),
                        'razorpay_short_url'        => (string) ( $subscription['short_url'] ?? '' ),
                    ],
                ]
            );

            $this->send_success(
                [
                    'message'          => __( 'Razorpay subscription has been created.', 'subscriptionpro' ),
                    'subscriptionId'   => (int) ( $local_subscription['id'] ?? 0 ),
                    'gatewayId'        => $gateway_subscription_id,
                    'razorpayPlanId'   => $razorpay_plan_id,
                    'shortUrl'         => (string) ( $subscription['short_url'] ?? '' ),
                    'checkoutPayload'  => [
                        'subscription_id' => $gateway_subscription_id,
                        'name'            => get_bloginfo( 'name' ),
                        'description'     => (string) ( $plan['name'] ?? __( 'Subscription Plan', 'subscriptionpro' ) ),
                        'prefill'         => [
                            'name'  => $name,
                            'email' => $email,
                        ],
                        'notes'           => [
                            'subscriptionpro_subscription_id' => (string) ( $local_subscription['id'] ?? 0 ),
                            'subscriptionpro_plan'            => (string) ( $plan['slug'] ?? '' ),
                        ],
                    ],
                ]
            );
        } catch ( \Throwable $throwable ) {
            $this->send_error( $throwable->getMessage(), 400, 'razorpay_checkout_failed' );
        }
    }

    public function handle_verify_payment(): void {
        $order_id        = isset( $_POST['razorpay_order_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['razorpay_order_id'] ) ) : '';
        $payment_id      = isset( $_POST['razorpay_payment_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['razorpay_payment_id'] ) ) : '';
        $signature       = isset( $_POST['razorpay_signature'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['razorpay_signature'] ) ) : '';
        $subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_id'] ) ) : 0;

        if ( '' === $order_id || '' === $payment_id || '' === $signature || $subscription_id <= 0 ) {
            $this->send_error( __( 'Razorpay verification data is incomplete.', 'subscriptionpro' ), 400, 'missing_verification_data' );
        }

        if ( ! $this->client()->verify_payment_signature( $order_id, $payment_id, $signature ) ) {
            $this->send_error( __( 'Razorpay payment signature verification failed.', 'subscriptionpro' ), 400, 'invalid_signature' );
        }

        $this->send_success(
            [
                'message'        => __( 'Razorpay payment verified.', 'subscriptionpro' ),
                'subscriptionId' => $subscription_id,
            ]
        );
    }

    private function client(): RazorpayGatewayClient {
        if ( null === $this->client ) {
            $this->client = new RazorpayGatewayClient( $this->plugin );
        }

        return $this->client;
    }

    private function resolve_or_create_checkout_user( string $email, string $name ): int {
        $user = get_user_by( 'email', $email );

        if ( $user ) {
            if ( '' !== $name ) {
                wp_update_user(
                    [
                        'ID'           => $user->ID,
                        'display_name' => $name,
                    ]
                );
            }

            return (int) $user->ID;
        }

        $base_username = sanitize_user( (string) current( explode( '@', $email ) ), true );
        $base_username = '' !== $base_username ? $base_username : 'subscriber';
        $username      = $base_username;

        while ( username_exists( $username ) ) {
            $username = $base_username . wp_rand( 100, 9999 );
        }

        $user_id = wp_insert_user(
            [
                'user_login'   => $username,
                'user_pass'    => wp_generate_password( 24, true, true ),
                'user_email'   => $email,
                'display_name' => '' !== $name ? $name : $username,
                'role'         => 'subscriber',
            ]
        );

        return is_wp_error( $user_id ) ? 0 : (int) $user_id;
    }

    private function resolve_plan_id( array $plan ): string {
        $metadata          = is_array( $plan['metadata'] ?? null ) ? $plan['metadata'] : [];
        $razorpay_plan_id  = (string) ( $metadata['razorpay_plan_id'] ?? '' );

        if ( '' !== $razorpay_plan_id ) {
            return $razorpay_plan_id;
        }

        $plan_response = $this->client()->create_plan(
            [
                'period'   => $this->map_interval( (string) ( $plan['billing_interval'] ?? 'month' ) ),
                'interval' => max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) ),
                'item'     => [
                    'name'        => (string) ( $plan['name'] ?? __( 'Subscription plan', 'subscriptionpro' ) ),
                    'description' => wp_strip_all_tags( (string) ( $plan['description'] ?? '' ) ),
                    'amount'      => (int) round( (float) ( $plan['price'] ?? 0 ) * 100 ),
                    'currency'    => strtoupper( (string) ( $plan['currency'] ?? 'INR' ) ),
                ],
            ]
        );

        $razorpay_plan_id = (string) ( $plan_response['id'] ?? '' );

        if ( '' === $razorpay_plan_id ) {
            throw new \RuntimeException( __( 'Razorpay plan could not be created.', 'subscriptionpro' ) );
        }

        $metadata['razorpay_plan_id'] = $razorpay_plan_id;
        ( new PlansTable() )->update( (int) $plan['id'], [ 'metadata' => $metadata ] );

        return $razorpay_plan_id;
    }

    private function map_interval( string $interval ): string {
        switch ( strtolower( $interval ) ) {
            case 'day':
            case 'daily':
                return 'daily';

            case 'week':
            case 'weekly':
                return 'weekly';

            case 'year':
            case 'yearly':
            case 'annual':
                return 'yearly';

            default:
                return 'monthly';
        }
    }
}
