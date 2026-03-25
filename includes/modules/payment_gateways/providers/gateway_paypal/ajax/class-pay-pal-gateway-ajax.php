<?php
/**
 * PayPal gateway AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paypal\ajax;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\gateway_paypal\PayPalGatewayClient;
use SubscriptionPro\modules\gateway_paypal\PayPalGatewayModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PayPalGatewayAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    private ?PayPalGatewayClient $client = null;

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_paypal_save_settings'   => [ $this, 'handle_save_settings' ],
                'subscriptionpro_paypal_test_connection' => [ $this, 'handle_test_connection' ],
                'subscriptionpro_paypal_create_subscription' => [
                    'handler' => [ $this, 'handle_create_subscription' ],
                    'nonce'   => 'subscriptionpro_paypal_checkout',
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
                'paypal_client_id'             => [ 'type' => 'text', 'default' => '' ],
                'paypal_client_secret'         => [ 'type' => 'text', 'default' => '' ],
                'paypal_sandbox_mode'          => [ 'type' => 'bool', 'default' => true ],
                'paypal_webhook_id'            => [ 'type' => 'text', 'default' => '' ],
                'paypal_smart_buttons_enabled' => [ 'type' => 'bool', 'default' => true ],
            ]
        );

        if ( ! $this->plugin->settings->save_module_settings( 'paypal', $data ) ) {
            $this->send_error( __( 'PayPal settings could not be saved.', 'subscriptionpro' ), 500, 'save_failed' );
        }

        $this->send_success(
            [
                'message'       => __( 'PayPal settings saved.', 'subscriptionpro' ),
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:gateway-settings-saved',
                        'detail' => [ 'gateway' => 'paypal' ],
                    ],
                ],
            ]
        );
    }

    public function handle_test_connection(): void {
        try {
            $response = $this->client()->get_access_token();

            $this->send_success(
                [
                    'message'       => __( 'PayPal API connection succeeded.', 'subscriptionpro' ),
                    'mode'          => $this->plugin->settings->get_option( 'paypal_sandbox_mode', true ) ? 'sandbox' : 'live',
                    'token'         => '' !== $response ? substr( $response, 0, 12 ) . '...' : '',
                    'trigger_event' => [
                        [
                            'name'   => 'subscriptionpro:gateway-connection-tested',
                            'detail' => [ 'gateway' => 'paypal', 'status' => 'success' ],
                        ],
                    ],
                ]
            );
        } catch ( \Throwable $throwable ) {
            $this->send_error( $throwable->getMessage(), 400, 'paypal_connection_failed' );
        }
    }

    public function handle_create_subscription(): void {
        $plan_id = isset( $_POST['plan_id'] ) ? absint( wp_unslash( (string) $_POST['plan_id'] ) ) : 0;
        $plan    = $plan_id > 0 ? ( new PlansTable() )->find( $plan_id ) : null;

        if ( ! $plan || empty( $plan['is_active'] ) ) {
            $this->send_error( __( 'The selected plan is not available.', 'subscriptionpro' ), 404, 'plan_not_found' );
        }

        if ( ! $this->plugin->settings->get_option( 'billing_gateway_paypal_enabled', false ) ) {
            $this->send_error( __( 'PayPal is currently disabled in billing settings.', 'subscriptionpro' ), 400, 'gateway_disabled' );
        }

        $user_id = get_current_user_id();
        $email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
        $name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '';

        if ( $user_id <= 0 ) {
            if ( '' === $email || ! is_email( $email ) ) {
                $this->send_error( __( 'A valid email address is required to continue with PayPal.', 'subscriptionpro' ), 400, 'missing_email' );
            }

            $user_id = $this->resolve_or_create_checkout_user( $email, $name );

            if ( $user_id <= 0 ) {
                $this->send_error( __( 'Unable to prepare a subscriber account for PayPal checkout.', 'subscriptionpro' ), 500, 'user_create_failed' );
            }
        } else {
            $user  = get_userdata( $user_id );
            $email = $user ? (string) $user->user_email : $email;
            $name  = $user ? (string) $user->display_name : $name;
        }

        try {
            $paypal_plan_id = $this->resolve_paypal_plan_id( $plan );
            $response       = $this->client()->create_subscription( $this->build_subscription_payload( $plan, $user_id, $email, $name, $paypal_plan_id ) );
            $gateway_id     = (string) ( $response['id'] ?? '' );

            if ( '' === $gateway_id ) {
                throw new \RuntimeException( __( 'PayPal did not return a subscription identifier.', 'subscriptionpro' ) );
            }

            $billing_engine = new BillingEngine( $this->plugin );
            $subscription   = $billing_engine->create_subscription(
                $user_id,
                (int) $plan['id'],
                'paypal',
                [
                    'status'                  => 'approval_pending',
                    'currency'                => (string) ( $plan['currency'] ?? 'USD' ),
                    'gateway_subscription_id' => $gateway_id,
                    'gateway_customer_id'     => (string) ( $response['subscriber']['payer_id'] ?? '' ),
                    'metadata'                => [
                        'paypal_status'         => (string) ( $response['status'] ?? '' ),
                        'paypal_plan_id'        => $paypal_plan_id,
                        'paypal_approve_link'   => $this->extract_link( $response, 'approve' ),
                        'paypal_checkout_token' => (string) ( $response['id'] ?? '' ),
                    ],
                ]
            );

            if ( empty( $subscription['id'] ) ) {
                throw new \RuntimeException( __( 'The local subscription record could not be created.', 'subscriptionpro' ) );
            }

            $approve_url = $this->extract_link( $response, 'approve' );

            if ( '' === $approve_url ) {
                throw new \RuntimeException( __( 'PayPal did not return an approval URL.', 'subscriptionpro' ) );
            }

            $this->send_success(
                [
                    'message'         => __( 'PayPal subscription has been created.', 'subscriptionpro' ),
                    'subscriptionId'  => (int) $subscription['id'],
                    'gatewayId'       => $gateway_id,
                    'approveUrl'      => $approve_url,
                    'paypalPlanId'    => $paypal_plan_id,
                ]
            );
        } catch ( \Throwable $throwable ) {
            $this->send_error( $throwable->getMessage(), 400, 'paypal_checkout_failed' );
        }
    }

    private function client(): PayPalGatewayClient {
        if ( null === $this->client ) {
            $this->client = new PayPalGatewayClient( $this->plugin );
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

    private function resolve_paypal_plan_id( array $plan ): string {
        $metadata       = is_array( $plan['metadata'] ?? null ) ? $plan['metadata'] : [];
        $paypal_plan_id = (string) ( $metadata['paypal_plan_id'] ?? '' );

        if ( '' !== $paypal_plan_id ) {
            return $paypal_plan_id;
        }

        $product = $this->client()->create_product(
            [
                'name'        => (string) ( $plan['name'] ?? __( 'Subscription plan', 'subscriptionpro' ) ),
                'description' => wp_strip_all_tags( (string) ( $plan['description'] ?? '' ) ),
                'type'        => 'SERVICE',
                'category'    => 'SOFTWARE',
            ]
        );

        $product_id = (string) ( $product['id'] ?? '' );

        if ( '' === $product_id ) {
            throw new \RuntimeException( __( 'PayPal product creation failed.', 'subscriptionpro' ) );
        }

        $paypal_plan = $this->client()->create_plan(
            [
                'product_id'          => $product_id,
                'name'                => (string) ( $plan['name'] ?? __( 'Subscription plan', 'subscriptionpro' ) ),
                'description'         => wp_strip_all_tags( (string) ( $plan['description'] ?? '' ) ),
                'billing_cycles'      => [
                    [
                        'frequency'      => [
                            'interval_unit'  => strtoupper( $this->map_interval( (string) ( $plan['billing_interval'] ?? 'month' ) ) ),
                            'interval_count' => max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) ),
                        ],
                        'tenure_type'    => 'REGULAR',
                        'sequence'       => 1,
                        'total_cycles'   => 0,
                        'pricing_scheme' => [
                            'fixed_price' => [
                                'currency_code' => strtoupper( (string) ( $plan['currency'] ?? 'USD' ) ),
                                'value'         => number_format( (float) ( $plan['price'] ?? 0 ), 2, '.', '' ),
                            ],
                        ],
                    ],
                ],
                'payment_preferences' => [
                    'auto_bill_outstanding'     => true,
                    'setup_fee_failure_action'  => 'CONTINUE',
                    'payment_failure_threshold' => 1,
                ],
                'taxes'               => [
                    'percentage' => '0',
                    'inclusive'  => false,
                ],
            ]
        );

        $paypal_plan_id = (string) ( $paypal_plan['id'] ?? '' );

        if ( '' === $paypal_plan_id ) {
            throw new \RuntimeException( __( 'PayPal billing plan creation failed.', 'subscriptionpro' ) );
        }

        $metadata['paypal_product_id'] = $product_id;
        $metadata['paypal_plan_id']    = $paypal_plan_id;

        ( new PlansTable() )->update(
            (int) $plan['id'],
            [
                'metadata' => $metadata,
            ]
        );

        return $paypal_plan_id;
    }

    private function build_subscription_payload( array $plan, int $user_id, string $email, string $name, string $paypal_plan_id ): array {
        $payload = [
            'plan_id'             => $paypal_plan_id,
            'application_context' => [
                'brand_name'          => get_bloginfo( 'name' ),
                'locale'              => str_replace( '_', '-', get_locale() ),
                'shipping_preference' => 'NO_SHIPPING',
                'user_action'         => 'SUBSCRIBE_NOW',
                'return_url'          => add_query_arg(
                    [
                        'subscriptionpro_checkout' => 'paypal-success',
                        'plan'                     => (string) ( $plan['slug'] ?? '' ),
                    ],
                    home_url( '/' )
                ),
                'cancel_url'          => add_query_arg(
                    [
                        'subscriptionpro_checkout' => 'paypal-cancel',
                        'plan'                     => (string) ( $plan['slug'] ?? '' ),
                    ],
                    home_url( '/' )
                ),
            ],
            'custom_id'           => wp_json_encode(
                [
                    'subscriptionpro_user_id' => $user_id,
                    'subscriptionpro_plan_id' => (int) $plan['id'],
                    'subscriptionpro_plan'    => (string) ( $plan['slug'] ?? '' ),
                ]
            ),
            'subscriber'          => [
                'name'          => [
                    'given_name' => $this->extract_given_name( $name ),
                    'surname'    => $this->extract_surname( $name ),
                ],
                'email_address' => $email,
            ],
        ];

        if ( ! empty( $plan['trial_days'] ) ) {
            $payload['start_time'] = gmdate( 'Y-m-d\TH:i:s\Z', strtotime( '+' . max( 1, (int) $plan['trial_days'] ) . ' days' ) );
        }

        return $payload;
    }

    private function extract_link( array $response, string $rel ): string {
        foreach ( (array) ( $response['links'] ?? [] ) as $link ) {
            if ( ! is_array( $link ) ) {
                continue;
            }

            if ( $rel === (string) ( $link['rel'] ?? '' ) ) {
                return esc_url_raw( (string) ( $link['href'] ?? '' ) );
            }
        }

        return '';
    }

    private function extract_given_name( string $name ): string {
        $parts = preg_split( '/\s+/', trim( $name ) );
        $first = is_array( $parts ) ? (string) ( $parts[0] ?? '' ) : '';

        return '' !== $first ? $first : __( 'Subscriber', 'subscriptionpro' );
    }

    private function extract_surname( string $name ): string {
        $parts = preg_split( '/\s+/', trim( $name ) );

        if ( ! is_array( $parts ) || count( $parts ) < 2 ) {
            return __( 'Customer', 'subscriptionpro' );
        }

        array_shift( $parts );

        return implode( ' ', array_map( 'sanitize_text_field', $parts ) );
    }

    private function map_interval( string $interval ): string {
        switch ( strtolower( $interval ) ) {
            case 'day':
            case 'daily':
                return 'DAY';

            case 'week':
            case 'weekly':
                return 'WEEK';

            case 'year':
            case 'yearly':
            case 'annual':
                return 'YEAR';

            default:
                return 'MONTH';
        }
    }
}
