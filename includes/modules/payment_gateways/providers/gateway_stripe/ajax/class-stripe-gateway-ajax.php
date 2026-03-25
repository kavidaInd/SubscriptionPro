<?php
/**
 * Stripe gateway AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_stripe\ajax;

use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\gateway_stripe\StripeGatewayClient;
use SubscriptionPro\modules\gateway_stripe\StripeGatewayModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StripeGatewayAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    private ?StripeGatewayClient $client = null;

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_stripe_save_settings' => [ $this, 'handle_save_settings' ],
                'subscriptionpro_stripe_test_connection' => [ $this, 'handle_test_connection' ],
                'subscriptionpro_stripe_create_session' => [
                    'handler' => [ $this, 'handle_create_session' ],
                    'nonce'   => 'subscriptionpro_stripe_checkout',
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
                'stripe_secret_key'      => [ 'type' => 'text', 'default' => '' ],
                'stripe_publishable_key' => [ 'type' => 'text', 'default' => '' ],
                'stripe_webhook_secret'  => [ 'type' => 'text', 'default' => '' ],
                'stripe_mode'            => [ 'type' => 'select', 'default' => 'test', 'options' => [ 'test', 'live' ] ],
                'stripe_tax_enabled'     => [ 'type' => 'bool', 'default' => false ],
                'stripe_express_checkout_enabled' => [ 'type' => 'bool', 'default' => true ],
            ]
        );

        if ( ! $this->plugin->settings->save_module_settings( 'stripe', $data ) ) {
            $this->send_error( __( 'Stripe settings could not be saved.', 'subscriptionpro' ), 500, 'save_failed' );
        }

        $this->send_success(
            [
                'message'       => __( 'Stripe settings saved.', 'subscriptionpro' ),
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:gateway-settings-saved',
                        'detail' => [ 'gateway' => 'stripe' ],
                    ],
                ],
            ]
        );
    }

    public function handle_test_connection(): void {
        try {
            $response = $this->client()->test_connection();

            $this->send_success(
                [
                    'message'       => __( 'Stripe API connection succeeded.', 'subscriptionpro' ),
                    'mode'          => (string) $this->plugin->settings->get_option( 'stripe_mode', 'test' ),
                    'data'          => $response,
                    'trigger_event' => [
                        [
                            'name'   => 'subscriptionpro:gateway-connection-tested',
                            'detail' => [ 'gateway' => 'stripe', 'status' => 'success' ],
                        ],
                    ],
                ]
            );
        } catch ( \Throwable $throwable ) {
            $this->send_error( $throwable->getMessage(), 400, 'stripe_connection_failed' );
        }
    }

    public function handle_create_session(): void {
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
                $this->send_error( __( 'A valid email address is required to start checkout.', 'subscriptionpro' ), 400, 'missing_email' );
            }

            $user_id = $this->resolve_or_create_checkout_user( $email, $name );

            if ( $user_id <= 0 ) {
                $this->send_error( __( 'Unable to prepare a customer account for checkout.', 'subscriptionpro' ), 500, 'user_create_failed' );
            }
        } else {
            $user = get_userdata( $user_id );
            $email = $user ? (string) $user->user_email : $email;
            $name  = $user ? (string) $user->display_name : $name;
        }

        try {
            $customer_id = $this->resolve_customer_id( $user_id, $email, $name );
            $session     = $this->client()->create_checkout_session(
                $this->build_checkout_payload( $plan, $user_id, $customer_id, $email, $name )
            );

            $this->send_success(
                [
                    'message'   => __( 'Stripe checkout session created.', 'subscriptionpro' ),
                    'sessionId' => (string) ( $session['id'] ?? '' ),
                    'url'       => (string) ( $session['url'] ?? '' ),
                ]
            );
        } catch ( \Throwable $throwable ) {
            $this->send_error( $throwable->getMessage(), 400, 'stripe_checkout_failed' );
        }
    }

    private function client(): StripeGatewayClient {
        if ( null === $this->client ) {
            $this->client = new StripeGatewayClient( $this->plugin );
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

        $base_username = sanitize_user( current( explode( '@', $email ) ), true );
        $username      = $base_username ?: 'subscriber';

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
        $customer_id = (string) get_user_meta( $user_id, 'subscriptionpro_stripe_customer_id', true );

        if ( '' !== $customer_id ) {
            return $customer_id;
        }

        $customer = $this->client()->create_customer(
            array_filter(
                [
                    'email'    => $email,
                    'name'     => $name,
                    'metadata' => [
                        'subscriptionpro_user_id' => (string) $user_id,
                    ],
                ],
                static fn( $value ) => '' !== $value && null !== $value
            )
        );

        $customer_id = (string) ( $customer['id'] ?? '' );

        if ( '' === $customer_id ) {
            throw new \RuntimeException( __( 'Stripe customer could not be created.', 'subscriptionpro' ) );
        }

        update_user_meta( $user_id, 'subscriptionpro_stripe_customer_id', $customer_id );

        return $customer_id;
    }

    private function build_checkout_payload( array $plan, int $user_id, string $customer_id, string $email, string $name ): array {
        $currency   = strtolower( (string) ( $plan['currency'] ?? 'usd' ) );
        $success_url = add_query_arg(
            [
                'subscriptionpro_checkout' => 'success',
                'session_id'               => '{CHECKOUT_SESSION_ID}',
            ],
            $this->current_request_url()
        );
        $cancel_url = add_query_arg(
            [
                'subscriptionpro_checkout' => 'cancelled',
            ],
            $this->current_request_url()
        );

        $payload = [
            'mode'                   => 'subscription',
            'customer'               => $customer_id,
            'customer_email'         => $email,
            'client_reference_id'    => (string) $user_id,
            'success_url'            => $success_url,
            'cancel_url'             => $cancel_url,
            'allow_promotion_codes'  => 'true',
            'metadata'               => [
                'subscriptionpro_user_id' => (string) $user_id,
                'subscriptionpro_plan_id' => (string) ( $plan['id'] ?? 0 ),
                'subscriptionpro_plan'    => (string) ( $plan['slug'] ?? '' ),
                'subscriptionpro_name'    => $name,
            ],
            'subscription_data'      => [
                'metadata' => [
                    'subscriptionpro_user_id' => (string) $user_id,
                    'subscriptionpro_plan_id' => (string) ( $plan['id'] ?? 0 ),
                    'subscriptionpro_plan'    => (string) ( $plan['slug'] ?? '' ),
                ],
            ],
            'line_items'             => [
                '0' => [
                    'quantity'   => 1,
                    'price_data' => [
                        'currency'     => $currency,
                        'unit_amount'  => $this->to_stripe_amount( (float) ( $plan['price'] ?? 0 ), $currency ),
                        'recurring'    => [
                            'interval'       => $this->stripe_interval( (string) ( $plan['billing_interval'] ?? 'month' ) ),
                            'interval_count' => max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) ),
                        ],
                        'product_data' => [
                            'name'        => (string) ( $plan['name'] ?? __( 'Subscription plan', 'subscriptionpro' ) ),
                            'description' => wp_strip_all_tags( (string) ( $plan['description'] ?? '' ) ),
                        ],
                    ],
                ],
            ],
        ];

        if ( ! $this->plugin->settings->get_option( 'stripe_express_checkout_enabled', true ) ) {
            $payload['payment_method_types'] = [ '0' => 'card' ];
        } else {
            $payload['saved_payment_method_options'] = [
                'payment_method_save' => 'enabled',
            ];
        }

        if ( ! empty( $plan['trial_days'] ) ) {
            $payload['subscription_data']['trial_period_days'] = max( 1, (int) $plan['trial_days'] );
        }

        if ( (float) ( $plan['setup_fee'] ?? 0 ) > 0 ) {
            $payload['line_items']['1'] = [
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => $currency,
                    'unit_amount'  => $this->to_stripe_amount( (float) $plan['setup_fee'], $currency ),
                    'product_data' => [
                        'name' => sprintf(
                            /* translators: %s: plan name */
                            __( '%s setup fee', 'subscriptionpro' ),
                            (string) ( $plan['name'] ?? __( 'Subscription', 'subscriptionpro' ) )
                        ),
                    ],
                ],
            ];
        }

        if ( $this->plugin->settings->get_option( 'stripe_tax_enabled', false ) ) {
            $payload['automatic_tax'] = [ 'enabled' => 'true' ];
        }

        return $payload;
    }

    private function current_request_url(): string {
        $scheme = is_ssl() ? 'https://' : 'http://';
        $host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_HOST'] ) ) : wp_parse_url( home_url(), PHP_URL_HOST );
        $uri    = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/';

        return $scheme . $host . $uri;
    }

    private function stripe_interval( string $interval ): string {
        switch ( $interval ) {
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

    private function to_stripe_amount( float $amount, string $currency ): int {
        $zero_decimal = [ 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' ];

        if ( in_array( strtolower( $currency ), $zero_decimal, true ) ) {
            return max( 0, (int) round( $amount ) );
        }

        return max( 0, (int) round( $amount * 100 ) );
    }
}
