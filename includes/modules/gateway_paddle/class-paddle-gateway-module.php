<?php
/**
 * Paddle gateway module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paddle;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\gateway_paddle\ajax\PaddleGatewayAjax;
use SubscriptionPro\modules\gateway_paddle\pages\PaddleSettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaddleGatewayModule extends AbstractModule {

    private ?PaddleGatewayClient $client = null;

    private ?PaddleWebhookHandler $webhook_handler = null;

    private ?PaddleCheckoutShortcode $checkout_shortcode = null;

    private ?PaddleSettingsPage $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'paddle_', 'paddle' );
    }

    public function get_id(): string {
        return 'gateway_paddle';
    }

    public function boot(): void {
        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'paddle', 'paddle_', $this->get_settings_schema() );
        }

        add_filter( 'subscriptionpro/gateways/registered', [ $this, 'register_gateway_slug' ] );
        add_filter( 'subscriptionpro/gateways/webhook_handler/paddle', [ $this, 'register_webhook_handler' ], 10, 4 );
        add_action( 'subscriptionpro/billing/retry_payment', [ $this, 'retry_payment' ], 10, 3 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 42, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_checkout_assets' ] );
        add_action( 'admin_init', [ $this, 'register_wp_settings_api' ] );

        add_shortcode( 'subscriptionpro_paddle_checkout', [ $this->get_checkout_shortcode(), 'render' ] );

        ( new PaddleGatewayAjax( $this->plugin ) )->register();
    }

    public function register_gateway_slug( $gateways ): array {
        $gateways = is_array( $gateways ) ? $gateways : [];

        if ( ! in_array( 'paddle', $gateways, true ) ) {
            $gateways[] = 'paddle';
        }

        return $gateways;
    }

    public function register_webhook_handler( $handler, string $gateway, array $payload, $plugin ) {
        unset( $payload, $plugin );

        if ( 'paddle' !== $gateway ) {
            return $handler;
        }

        return $this->get_webhook_handler();
    }

    public function retry_payment( int $subscription_id, array $subscription, array $metadata ): void {
        unset( $metadata );

        if ( 'paddle' !== (string) ( $subscription['gateway'] ?? '' ) ) {
            return;
        }

        $gateway_subscription_id = (string) ( $subscription['gateway_subscription_id'] ?? '' );

        if ( '' === $gateway_subscription_id ) {
            return;
        }

        try {
            $details = $this->get_client()->update_subscription(
                $gateway_subscription_id,
                [
                    'on_payment_failure' => 'continue',
                ]
            );
            $status  = strtolower( (string) ( $details['data']['status'] ?? '' ) );

            if ( in_array( $status, [ 'active', 'trialing' ], true ) ) {
                ( new SubscriptionsTable() )->update(
                    $subscription_id,
                    [
                        'status' => 'trialing' === $status ? 'trialing' : 'active',
                    ]
                );
            }
        } catch ( \Throwable $throwable ) {
            $current_meta                          = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
            $current_meta['paddle_retry_error']   = $throwable->getMessage();
            $current_meta['paddle_retry_checked'] = gmdate( 'Y-m-d H:i:s' );

            ( new SubscriptionsTable() )->update(
                $subscription_id,
                [ 'metadata' => $current_meta ]
            );
        }
    }

    public function register_admin_pages( $admin ): void {
        $admin->register_page(
            [
                'id'              => 'paddle-settings',
                'page_title'      => __( 'Paddle Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'Paddle', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->get_settings_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 37,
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

        if ( 'subscriptionpro-dashboard' !== $page || 'paddle-settings' !== $ug ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-paddle-admin',
            $module_url . 'assets/css/paddle-admin-page.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );
        wp_enqueue_script(
            'subscriptionpro-paddle-admin',
            $module_url . 'assets/js/paddle-admin-page.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-paddle-admin',
            'subscriptionproPaddleAdmin',
            [
                'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
                'nonce'      => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
                'copied'     => __( 'Copied to clipboard.', 'subscriptionpro' ),
                'copyFailed' => __( 'Unable to copy the webhook URL.', 'subscriptionpro' ),
            ]
        );
    }

    public function enqueue_checkout_assets(): void {
        if ( is_admin() || ! is_singular() ) {
            return;
        }

        $post = get_post();

        if ( ! $post || ! has_shortcode( (string) $post->post_content, 'subscriptionpro_paddle_checkout' ) ) {
            return;
        }

        $client_token = (string) $this->plugin->settings->get_option( 'paddle_client_token', '' );

        if ( '' === $client_token ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );
        $sdk_url    = $this->get_client()->get_js_sdk_url();

        wp_enqueue_style(
            'subscriptionpro-paddle-checkout',
            $module_url . 'assets/css/paddle-admin-page.css',
            [],
            SUBSCRIPTIONPRO_VERSION
        );
        wp_enqueue_script( 'subscriptionpro-paddle-sdk', $sdk_url, [], null, true );
        wp_enqueue_script(
            'subscriptionpro-paddle-checkout',
            $module_url . 'assets/js/paddle-checkout.js',
            [ 'jquery', 'subscriptionpro-paddle-sdk' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-paddle-checkout',
            'subscriptionproPaddleCheckout',
            [
                'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
                'nonce'       => wp_create_nonce( 'subscriptionpro_paddle_checkout' ),
                'clientToken' => $client_token,
                'environment' => $this->plugin->settings->get_option( 'paddle_sandbox_mode', true ) ? 'sandbox' : 'production',
                'messages'    => [
                    'missingPlan'   => __( 'The selected plan could not be loaded.', 'subscriptionpro' ),
                    'requestFailed' => __( 'Paddle checkout could not be prepared.', 'subscriptionpro' ),
                ],
            ]
        );
    }

    public function register_wp_settings_api(): void {
        register_setting(
            'subscriptionpro_paddle',
            'subscriptionpro_paddle',
            [
                'type'              => 'array',
                'sanitize_callback' => [ $this, 'sanitize_settings_payload' ],
                'default'           => $this->plugin->settings->get_module_settings( 'paddle' ),
            ]
        );

        add_settings_section(
            'subscriptionpro_paddle_keys',
            __( 'Paddle Credentials', 'subscriptionpro' ),
            '__return_false',
            'subscriptionpro_paddle'
        );

        foreach ( [ 'seller_id', 'api_key', 'client_token', 'webhook_secret', 'sandbox_mode' ] as $field ) {
            add_settings_field(
                'paddle_' . $field,
                ucfirst( str_replace( '_', ' ', $field ) ),
                '__return_false',
                'subscriptionpro_paddle',
                'subscriptionpro_paddle_keys'
            );
        }
    }

    public function sanitize_settings_payload( $value ): array {
        $value     = is_array( $value ) ? $value : [];
        $sanitized = [];

        foreach ( $this->get_settings_schema() as $key => $definition ) {
            unset( $definition );
            $sanitized[ $key ] = $this->plugin->settings->get_schema_default( $key );

            if ( ! array_key_exists( $key, $value ) ) {
                continue;
            }

            $this->plugin->settings->save_module_settings( 'paddle', [ $key => $value[ $key ] ] );
            $sanitized[ $key ] = $this->plugin->settings->get_option( $key );
        }

        return $sanitized;
    }

    public function get_client(): PaddleGatewayClient {
        if ( null === $this->client ) {
            $this->client = new PaddleGatewayClient( $this->plugin );
        }

        return $this->client;
    }

    public function get_webhook_handler(): PaddleWebhookHandler {
        if ( null === $this->webhook_handler ) {
            $this->webhook_handler = new PaddleWebhookHandler( $this->plugin, $this->get_client(), new BillingEngine( $this->plugin ) );
        }

        return $this->webhook_handler;
    }

    public function get_checkout_shortcode(): PaddleCheckoutShortcode {
        if ( null === $this->checkout_shortcode ) {
            $this->checkout_shortcode = new PaddleCheckoutShortcode( $this->plugin, $this->get_client() );
        }

        return $this->checkout_shortcode;
    }

    public function get_settings_page(): PaddleSettingsPage {
        if ( null === $this->settings_page ) {
            $this->settings_page = new PaddleSettingsPage( $this->plugin );
        }

        return $this->settings_page;
    }

    public static function get_settings_schema(): array {
        return [
            'paddle_seller_id'      => [ 'type' => 'text', 'default' => '' ],
            'paddle_api_key'        => [ 'type' => 'text', 'default' => '' ],
            'paddle_client_token'   => [ 'type' => 'text', 'default' => '' ],
            'paddle_webhook_secret' => [ 'type' => 'text', 'default' => '' ],
            'paddle_sandbox_mode'   => [ 'type' => 'bool', 'default' => true ],
        ];
    }
}
