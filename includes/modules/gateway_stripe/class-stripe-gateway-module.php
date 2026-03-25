<?php
/**
 * Stripe gateway module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_stripe;

use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\gateway_stripe\ajax\StripeGatewayAjax;
use SubscriptionPro\modules\gateway_stripe\pages\StripeSettingsPage;
use SubscriptionPro\modules\core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StripeGatewayModule extends AbstractModule {

    private ?StripeGatewayClient $client = null;

    private ?StripeWebhookHandler $webhook_handler = null;

    private ?StripeCheckoutShortcode $checkout_shortcode = null;

    private ?StripeSettingsPage $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'stripe_', 'stripe' );
    }

    public function get_id(): string {
        return 'gateway_stripe';
    }

    public function boot(): void {
        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'stripe', 'stripe_', $this->get_settings_schema() );
        }

        add_filter( 'subscriptionpro/gateways/registered', [ $this, 'register_gateway_slug' ] );
        add_filter( 'subscriptionpro/gateways/webhook_handler/stripe', [ $this, 'register_webhook_handler' ], 10, 4 );
        add_action( 'subscriptionpro/billing/retry_payment', [ $this, 'retry_payment' ], 10, 3 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 40, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_checkout_assets' ] );
        add_action( 'admin_init', [ $this, 'register_wp_settings_api' ] );

        add_shortcode( 'subscriptionpro_checkout', [ $this->get_checkout_shortcode(), 'render' ] );

        ( new StripeGatewayAjax( $this->plugin ) )->register();
    }

    public function register_gateway_slug( $gateways ): array {
        $gateways = is_array( $gateways ) ? $gateways : [];

        if ( ! in_array( 'stripe', $gateways, true ) ) {
            $gateways[] = 'stripe';
        }

        return $gateways;
    }

    public function register_webhook_handler( $handler, string $gateway, array $payload, $plugin ) {
        unset( $payload, $plugin );

        if ( 'stripe' !== $gateway ) {
            return $handler;
        }

        return $this->get_webhook_handler();
    }

    public function retry_payment( int $subscription_id, array $subscription, array $metadata ): void {
        if ( 'stripe' !== (string) ( $subscription['gateway'] ?? '' ) ) {
            return;
        }

        $customer_id = (string) ( $subscription['gateway_customer_id'] ?? '' );
        $payment_method_id = (string) ( $metadata['stripe_default_payment_method'] ?? '' );

        if ( '' === $payment_method_id ) {
            $payment_method_id = $this->resolve_default_payment_method_id( (int) ( $subscription['user_id'] ?? 0 ), $customer_id );
        }

        if ( '' === $customer_id || '' === $payment_method_id ) {
            return;
        }

        try {
            $intent = $this->get_client()->create_payment_intent(
                [
                    'amount'         => $this->to_stripe_amount( (float) ( $subscription['amount'] ?? 0 ), (string) ( $subscription['currency'] ?? 'USD' ) ),
                    'currency'       => strtolower( (string) ( $subscription['currency'] ?? 'usd' ) ),
                    'customer'       => $customer_id,
                    'payment_method' => $payment_method_id,
                    'confirm'        => 'true',
                    'off_session'    => 'true',
                    'description'    => sprintf(
                        /* translators: %d: subscription ID */
                        __( 'Subscription renewal retry for #%d', 'subscriptionpro' ),
                        $subscription_id
                    ),
                    'metadata'       => [
                        'subscriptionpro_subscription_id' => (string) $subscription_id,
                    ],
                ]
            );

            if ( 'succeeded' !== (string) ( $intent['status'] ?? '' ) ) {
                return;
            }

            /**
             * Record a successful retry using the billing engine's shared payment path.
             */
            do_action(
                'subscriptionpro/billing/record_payment',
                $subscription_id,
                [
                    'gateway'                   => 'stripe',
                    'gateway_invoice_id'        => (string) ( $intent['latest_charge'] ?? $intent['id'] ?? '' ),
                    'gateway_payment_intent_id' => (string) ( $intent['id'] ?? '' ),
                    'amount'                    => (float) ( $subscription['amount'] ?? 0 ),
                    'currency'                  => (string) ( $subscription['currency'] ?? 'USD' ),
                    'paid_at'                   => gmdate( 'Y-m-d H:i:s' ),
                    'items'                     => [
                        [
                            'description' => __( 'Stripe retry payment', 'subscriptionpro' ),
                            'quantity'    => 1,
                            'amount'      => (float) ( $subscription['amount'] ?? 0 ),
                            'item_type'   => 'renewal',
                        ],
                    ],
                ]
            );
        } catch ( \Throwable $throwable ) {
            $metadata['stripe_retry_error'] = $throwable->getMessage();

            if ( ! empty( $subscription['id'] ) ) {
                ( new \SubscriptionPro\modules\billing_core\db\SubscriptionsTable() )->update(
                    (int) $subscription['id'],
                    [ 'metadata' => $metadata ]
                );
            }
        }
    }

    public function register_admin_pages( $admin ): void {
        $admin->register_page(
            [
                'id'              => 'stripe-settings',
                'page_title'      => __( 'Stripe Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'Stripe', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->get_settings_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 35,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-credit-card',
            ]
        );
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || 'stripe-settings' !== $ug ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-stripe-admin',
            $module_url . 'assets/css/stripe-admin-page.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );
        wp_enqueue_script(
            'subscriptionpro-stripe-admin',
            $module_url . 'assets/js/stripe-admin-page.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-stripe-admin',
            'subscriptionproStripeAdmin',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
                'copied'  => __( 'Copied to clipboard.', 'subscriptionpro' ),
                'copyFailed' => __( 'Unable to copy the webhook URL.', 'subscriptionpro' ),
            ]
        );
    }

    public function enqueue_checkout_assets(): void {
        if ( is_admin() || ! is_singular() ) {
            return;
        }

        $post = get_post();

        if ( ! $post || ! has_shortcode( (string) $post->post_content, 'subscriptionpro_checkout' ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_script( 'subscriptionpro-stripe-sdk', 'https://js.stripe.com/v3/', [], null, true );
        wp_enqueue_style(
            'subscriptionpro-stripe-checkout',
            $module_url . 'assets/css/stripe-admin-page.css',
            [],
            SUBSCRIPTIONPRO_VERSION
        );
        wp_enqueue_script(
            'subscriptionpro-stripe-checkout',
            $module_url . 'assets/js/stripe-checkout.js',
            [ 'jquery', 'subscriptionpro-stripe-sdk' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-stripe-checkout',
            'subscriptionproStripeCheckout',
            [
                'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
                'nonce'          => wp_create_nonce( 'subscriptionpro_stripe_checkout' ),
                'publishableKey' => $this->get_publishable_key(),
                'messages'       => [
                    'missingEmail'   => __( 'Please enter your email address to continue.', 'subscriptionpro' ),
                    'missingPlan'    => __( 'The selected plan could not be found.', 'subscriptionpro' ),
                    'requestFailed'  => __( 'Unable to start Stripe checkout right now.', 'subscriptionpro' ),
                    'redirectFailed' => __( 'Stripe checkout could not be launched.', 'subscriptionpro' ),
                ],
            ]
        );
    }

    public function register_wp_settings_api(): void {
        register_setting(
            'subscriptionpro_stripe',
            'subscriptionpro_stripe',
            [
                'type'              => 'array',
                'sanitize_callback' => [ $this, 'sanitize_settings_payload' ],
                'default'           => $this->plugin->settings->get_module_settings( 'stripe' ),
            ]
        );

        add_settings_section(
            'subscriptionpro_stripe_keys',
            __( 'Stripe API Credentials', 'subscriptionpro' ),
            '__return_false',
            'subscriptionpro_stripe'
        );

        foreach ( [ 'secret_key', 'publishable_key', 'webhook_secret', 'mode', 'tax_enabled' ] as $field ) {
            add_settings_field(
                'stripe_' . $field,
                ucfirst( str_replace( '_', ' ', $field ) ),
                '__return_false',
                'subscriptionpro_stripe',
                'subscriptionpro_stripe_keys'
            );
        }
    }

    public function sanitize_settings_payload( $value ): array {
        $value = is_array( $value ) ? $value : [];
        $sanitized = [];

        foreach ( $this->get_settings_schema() as $key => $definition ) {
            $sanitized[ $key ] = $this->plugin->settings->get_schema_default( $key );

            if ( ! array_key_exists( $key, $value ) ) {
                continue;
            }

            $this->plugin->settings->save_module_settings( 'stripe', [ $key => $value[ $key ] ] );
            $sanitized[ $key ] = $this->plugin->settings->get_option( $key );
        }

        return $sanitized;
    }

    public function get_client(): StripeGatewayClient {
        if ( null === $this->client ) {
            $this->client = new StripeGatewayClient( $this->plugin );
        }

        return $this->client;
    }

    public function get_webhook_handler(): StripeWebhookHandler {
        if ( null === $this->webhook_handler ) {
            $this->webhook_handler = new StripeWebhookHandler( $this->plugin, $this->get_client() );
        }

        return $this->webhook_handler;
    }

    public function get_checkout_shortcode(): StripeCheckoutShortcode {
        if ( null === $this->checkout_shortcode ) {
            $this->checkout_shortcode = new StripeCheckoutShortcode( $this->plugin, $this->get_client() );
        }

        return $this->checkout_shortcode;
    }

    public function get_settings_page(): StripeSettingsPage {
        if ( null === $this->settings_page ) {
            $this->settings_page = new StripeSettingsPage( $this->plugin );
        }

        return $this->settings_page;
    }

    public static function get_settings_schema(): array {
        return [
            'stripe_secret_key'      => [ 'type' => 'text', 'default' => '' ],
            'stripe_publishable_key' => [ 'type' => 'text', 'default' => '' ],
            'stripe_webhook_secret'  => [ 'type' => 'text', 'default' => '' ],
            'stripe_mode'            => [ 'type' => 'select', 'default' => 'test', 'options' => [ 'test', 'live' ] ],
            'stripe_tax_enabled'     => [ 'type' => 'bool', 'default' => false ],
        ];
    }

    private function get_publishable_key(): string {
        return (string) $this->plugin->settings->get_option( 'stripe_publishable_key', '' );
    }

    private function resolve_default_payment_method_id( int $user_id, string $customer_id ): string {
        $table = new \SubscriptionPro\modules\billing_core\db\PaymentMethodsTable();
        $rows  = $table->find_where(
            array_filter(
                [
                    'user_id'             => $user_id,
                    'gateway'             => 'stripe',
                    'gateway_customer_id' => $customer_id,
                    'is_default'          => 1,
                ],
                static fn( $value ) => null !== $value && '' !== $value
            ),
            1,
            0
        );

        return (string) ( $rows[0]['gateway_payment_method_id'] ?? '' );
    }

    private function to_stripe_amount( float $amount, string $currency ): int {
        $zero_decimal = [ 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' ];

        if ( in_array( strtolower( $currency ), $zero_decimal, true ) ) {
            return max( 0, (int) round( $amount ) );
        }

        return max( 0, (int) round( $amount * 100 ) );
    }
}
