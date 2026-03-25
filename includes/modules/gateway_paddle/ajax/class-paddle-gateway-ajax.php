<?php
/**
 * Paddle gateway AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paddle\ajax;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\gateway_paddle\PaddleGatewayClient;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaddleGatewayAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    private ?PaddleGatewayClient $client = null;

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_paddle_save_settings'   => [ $this, 'handle_save_settings' ],
                'subscriptionpro_paddle_test_connection' => [ $this, 'handle_test_connection' ],
                'subscriptionpro_paddle_create_checkout' => [
                    'handler' => [ $this, 'handle_create_checkout' ],
                    'nonce'   => 'subscriptionpro_paddle_checkout',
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
                'paddle_seller_id'      => [ 'type' => 'text', 'default' => '' ],
                'paddle_api_key'        => [ 'type' => 'text', 'default' => '' ],
                'paddle_client_token'   => [ 'type' => 'text', 'default' => '' ],
                'paddle_webhook_secret' => [ 'type' => 'text', 'default' => '' ],
                'paddle_sandbox_mode'   => [ 'type' => 'bool', 'default' => true ],
            ]
        );

        if ( ! $this->plugin->settings->save_module_settings( 'paddle', $data ) ) {
            $this->send_error( __( 'Paddle settings could not be saved.', 'subscriptionpro' ), 500, 'save_failed' );
        }

        $this->send_success(
            [
                'message'       => __( 'Paddle settings saved.', 'subscriptionpro' ),
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:gateway-settings-saved',
                        'detail' => [ 'gateway' => 'paddle' ],
                    ],
                ],
            ]
        );
    }

    public function handle_test_connection(): void {
        try {
            $probe = $this->client()->generate_checkout_url(
                [
                    'items' => [],
                ]
            );

            $this->send_success(
                [
                    'message'       => __( 'Paddle API connection succeeded.', 'subscriptionpro' ),
                    'mode'          => $this->plugin->settings->get_option( 'paddle_sandbox_mode', true ) ? 'sandbox' : 'production',
                    'data'          => $probe,
                    'trigger_event' => [
                        [
                            'name'   => 'subscriptionpro:gateway-connection-tested',
                            'detail' => [ 'gateway' => 'paddle', 'status' => 'success' ],
                        ],
                    ],
                ]
            );
        } catch ( \Throwable $throwable ) {
            $this->send_error( $throwable->getMessage(), 400, 'paddle_connection_failed' );
        }
    }

    public function handle_create_checkout(): void {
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
                $this->send_error( __( 'A valid email address is required to continue with Paddle.', 'subscriptionpro' ), 400, 'missing_email' );
            }

            $user_id = $this->resolve_or_create_checkout_user( $email, $name );

            if ( $user_id <= 0 ) {
                $this->send_error( __( 'Unable to prepare a subscriber account for Paddle checkout.', 'subscriptionpro' ), 500, 'user_create_failed' );
            }
        } else {
            $user  = get_userdata( $user_id );
            $email = $user ? (string) $user->user_email : $email;
            $name  = $user ? (string) $user->display_name : $name;
        }

        try {
            $customer_id = $this->resolve_customer_id( $user_id, $email, $name );
            $price_id    = $this->resolve_price_id( $plan );
            $checkout    = $this->client()->generate_checkout_url( $this->build_checkout_payload( $plan, $user_id, $customer_id, $price_id ) );
            $txn         = is_array( $checkout['data'] ?? null ) ? $checkout['data'] : [];
            $url         = (string) ( $txn['checkout']['url'] ?? '' );

            if ( '' === $url ) {
                throw new \RuntimeException( __( 'Paddle did not return a checkout URL.', 'subscriptionpro' ) );
            }

            $subscription = ( new BillingEngine( $this->plugin ) )->create_subscription(
                $user_id,
                (int) $plan['id'],
                'paddle',
                [
                    'status'                  => 'approval_pending',
                    'currency'                => (string) ( $plan['currency'] ?? 'USD' ),
                    'gateway_customer_id'     => $customer_id,
                    'gateway_subscription_id' => (string) ( $txn['subscription_id'] ?? '' ),
                    'metadata'                => [
                        'paddle_price_id'        => $price_id,
                        'paddle_transaction_id'  => (string) ( $txn['id'] ?? '' ),
                        'paddle_checkout_url'    => $url,
                    ],
                ]
            );

            $this->send_success(
                [
                    'message'         => __( 'Paddle checkout has been created.', 'subscriptionpro' ),
                    'subscriptionId'  => (int) ( $subscription['id'] ?? 0 ),
                    'checkoutUrl'     => $url,
                    'transactionId'   => (string) ( $txn['id'] ?? '' ),
                ]
            );
        } catch ( \Throwable $throwable ) {
            $this->send_error( $throwable->getMessage(), 400, 'paddle_checkout_failed' );
        }
    }

    private function client(): PaddleGatewayClient {
        if ( null === $this->client ) {
            $this->client = new PaddleGatewayClient( $this->plugin );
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

    private function resolve_customer_id( int $user_id, string $email, string $name ): string {
        $customer_id = (string) get_user_meta( $user_id, 'subscriptionpro_paddle_customer_id', true );

        if ( '' !== $customer_id ) {
            return $customer_id;
        }

        $customer = $this->client()->create_customer(
            array_filter(
                [
                    'email' => $email,
                    'name'  => $name,
                    'custom_data' => [
                        'subscriptionpro_user_id' => (string) $user_id,
                    ],
                ],
                static fn( $value ) => '' !== $value && null !== $value
            )
        );

        $customer_id = (string) ( $customer['data']['id'] ?? '' );

        if ( '' === $customer_id ) {
            throw new \RuntimeException( __( 'Paddle customer could not be created.', 'subscriptionpro' ) );
        }

        update_user_meta( $user_id, 'subscriptionpro_paddle_customer_id', $customer_id );

        return $customer_id;
    }

    private function resolve_price_id( array $plan ): string {
        $metadata = is_array( $plan['metadata'] ?? null ) ? $plan['metadata'] : [];
        $price_id = (string) ( $metadata['paddle_price_id'] ?? '' );

        if ( '' !== $price_id ) {
            return $price_id;
        }

        $price = $this->client()->create_price(
            [
                'name'         => (string) ( $plan['name'] ?? __( 'Subscription plan', 'subscriptionpro' ) ),
                'description'  => wp_strip_all_tags( (string) ( $plan['description'] ?? '' ) ),
                'unit_price'   => [
                    'amount'        => number_format( (float) ( $plan['price'] ?? 0 ), 2, '.', '' ),
                    'currency_code' => strtoupper( (string) ( $plan['currency'] ?? 'USD' ) ),
                ],
                'billing_cycle' => [
                    'interval'       => $this->map_interval( (string) ( $plan['billing_interval'] ?? 'month' ) ),
                    'frequency'      => max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) ),
                ],
                'trial_period'  => ! empty( $plan['trial_days'] )
                    ? [
                        'interval'  => 'day',
                        'frequency' => max( 1, (int) $plan['trial_days'] ),
                    ]
                    : null,
            ]
        );

        $price_id = (string) ( $price['data']['id'] ?? '' );

        if ( '' === $price_id ) {
            throw new \RuntimeException( __( 'Paddle price could not be created.', 'subscriptionpro' ) );
        }

        $metadata['paddle_price_id'] = $price_id;
        ( new PlansTable() )->update( (int) $plan['id'], [ 'metadata' => $metadata ] );

        return $price_id;
    }

    private function build_checkout_payload( array $plan, int $user_id, string $customer_id, string $price_id ): array {
        return [
            'items'        => [
                [
                    'price_id'  => $price_id,
                    'quantity'  => 1,
                ],
            ],
            'customer_id'  => $customer_id,
            'custom_data'  => [
                'subscriptionpro_user_id' => $user_id,
                'subscriptionpro_plan_id' => (int) $plan['id'],
                'subscriptionpro_plan'    => (string) ( $plan['slug'] ?? '' ),
            ],
            'collection_mode' => 'automatic',
        ];
    }

    private function map_interval( string $interval ): string {
        switch ( strtolower( $interval ) ) {
            case 'day':
            case 'daily':
                return 'day';

            case 'week':
            case 'weekly':
                return 'week';

            case 'year':
            case 'yearly':
            case 'annual':
                return 'year';

            default:
                return 'month';
        }
    }
}
