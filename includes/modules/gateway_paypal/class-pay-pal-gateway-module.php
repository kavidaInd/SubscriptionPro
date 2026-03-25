<?php
/**
 * PayPal gateway module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paypal;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\gateway_paypal\ajax\PayPalGatewayAjax;
use SubscriptionPro\modules\gateway_paypal\pages\PayPalSettingsPage;
use SubscriptionPro\modules\core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PayPalGatewayModule extends AbstractModule {

    private ?PayPalGatewayClient $client = null;

    private ?PayPalWebhookHandler $webhook_handler = null;

    private ?PayPalButtonRenderer $button_renderer = null;

    private ?PayPalSettingsPage $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'paypal_', 'paypal' );
    }

    public function get_id(): string {
        return 'gateway_paypal';
    }

    public function boot(): void {
        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'paypal', 'paypal_', $this->get_settings_schema() );
        }

        add_filter( 'subscriptionpro/gateways/registered', [ $this, 'register_gateway_slug' ] );
        add_filter( 'subscriptionpro/gateways/webhook_handler/paypal', [ $this, 'register_webhook_handler' ], 10, 4 );
        add_action( 'subscriptionpro/billing/retry_payment', [ $this, 'retry_payment' ], 10, 3 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 41, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_checkout_assets' ] );
        add_action( 'admin_init', [ $this, 'register_wp_settings_api' ] );

        add_shortcode( 'subscriptionpro_paypal_button', [ $this->get_button_renderer(), 'render' ] );

        ( new PayPalGatewayAjax( $this->plugin ) )->register();
    }

    public function register_gateway_slug( $gateways ): array {
        $gateways = is_array( $gateways ) ? $gateways : [];

        if ( ! in_array( 'paypal', $gateways, true ) ) {
            $gateways[] = 'paypal';
        }

        return $gateways;
    }

    public function register_webhook_handler( $handler, string $gateway, array $payload, $plugin ) {
        unset( $payload, $plugin );

        if ( 'paypal' !== $gateway ) {
            return $handler;
        }

        return $this->get_webhook_handler();
    }

    public function retry_payment( int $subscription_id, array $subscription, array $metadata ): void {
        unset( $metadata );

        if ( 'paypal' !== (string) ( $subscription['gateway'] ?? '' ) ) {
            return;
        }

        $gateway_subscription_id = (string) ( $subscription['gateway_subscription_id'] ?? '' );

        if ( '' === $gateway_subscription_id ) {
            return;
        }

        try {
            $details = $this->get_client()->get_subscription_details( $gateway_subscription_id );
            $status  = strtoupper( (string) ( $details['status'] ?? '' ) );

            if ( 'SUSPENDED' === $status ) {
                $this->get_client()->activate_subscription( $gateway_subscription_id, __( 'Retrying failed payment from SubscriptionPro dunning cycle.', 'subscriptionpro' ) );
                ( new SubscriptionsTable() )->update(
                    $subscription_id,
                    [
                        'status' => 'active',
                    ]
                );
            }
        } catch ( \Throwable $throwable ) {
            $current_meta                         = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
            $current_meta['paypal_retry_error']  = $throwable->getMessage();
            $current_meta['paypal_retry_checked'] = gmdate( 'Y-m-d H:i:s' );

            ( new SubscriptionsTable() )->update(
                $subscription_id,
                [ 'metadata' => $current_meta ]
            );
        }
    }

    public function register_admin_pages( $admin ): void {
        $admin->register_page(
            [
                'id'              => 'paypal-settings',
                'page_title'      => __( 'PayPal Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'PayPal', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->get_settings_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 36,
                'group'           => 'Commerce',
                'icon'            => 'fa-brands fa-paypal',
            ]
        );
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || 'paypal-settings' !== $ug ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-paypal-admin',
            $module_url . 'assets/css/paypal-admin-page.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );
        wp_enqueue_script(
            'subscriptionpro-paypal-admin',
            $module_url . 'assets/js/paypal-admin-page.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-paypal-admin',
            'subscriptionproPayPalAdmin',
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

        if ( ! $post || ! has_shortcode( (string) $post->post_content, 'subscriptionpro_paypal_button' ) ) {
            return;
        }

        $client_id = (string) $this->plugin->settings->get_option( 'paypal_client_id', '' );

        if ( '' === $client_id ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );
        $sdk_url    = add_query_arg(
            [
                'client-id' => rawurlencode( $client_id ),
                'vault'     => 'true',
                'intent'    => 'subscription',
                'currency'  => strtoupper( (string) $this->plugin->settings->get_option( 'billing_currency', 'USD' ) ),
            ],
            $this->get_client()->get_js_sdk_url()
        );

        wp_enqueue_style(
            'subscriptionpro-paypal-checkout',
            $module_url . 'assets/css/paypal-admin-page.css',
            [],
            SUBSCRIPTIONPRO_VERSION
        );
        wp_enqueue_script( 'subscriptionpro-paypal-sdk', $sdk_url, [], null, true );
        wp_enqueue_script(
            'subscriptionpro-paypal-checkout',
            $module_url . 'assets/js/paypal-checkout.js',
            [ 'jquery', 'subscriptionpro-paypal-sdk' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-paypal-checkout',
            'subscriptionproPayPalCheckout',
            [
                'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
                'nonce'      => wp_create_nonce( 'subscriptionpro_paypal_checkout' ),
                'clientId'   => $client_id,
                'messages'   => [
                    'missingPlan'   => __( 'The selected plan could not be loaded.', 'subscriptionpro' ),
                    'requestFailed' => __( 'PayPal checkout could not be prepared.', 'subscriptionpro' ),
                ],
            ]
        );
    }

    public function register_wp_settings_api(): void {
        register_setting(
            'subscriptionpro_paypal',
            'subscriptionpro_paypal',
            [
                'type'              => 'array',
                'sanitize_callback' => [ $this, 'sanitize_settings_payload' ],
                'default'           => $this->plugin->settings->get_module_settings( 'paypal' ),
            ]
        );

        add_settings_section(
            'subscriptionpro_paypal_keys',
            __( 'PayPal Credentials', 'subscriptionpro' ),
            '__return_false',
            'subscriptionpro_paypal'
        );

        foreach ( [ 'client_id', 'client_secret', 'sandbox_mode', 'webhook_id', 'smart_buttons_enabled' ] as $field ) {
            add_settings_field(
                'paypal_' . $field,
                ucfirst( str_replace( '_', ' ', $field ) ),
                '__return_false',
                'subscriptionpro_paypal',
                'subscriptionpro_paypal_keys'
            );
        }
    }

    public function sanitize_settings_payload( $value ): array {
        $value     = is_array( $value ) ? $value : [];
        $sanitized = [];

        foreach ( $this->get_settings_schema() as $key => $definition ) {
            $sanitized[ $key ] = $this->plugin->settings->get_schema_default( $key );

            if ( ! array_key_exists( $key, $value ) ) {
                continue;
            }

            $this->plugin->settings->save_module_settings( 'paypal', [ $key => $value[ $key ] ] );
            $sanitized[ $key ] = $this->plugin->settings->get_option( $key );
        }

        return $sanitized;
    }

    public function get_client(): PayPalGatewayClient {
        if ( null === $this->client ) {
            $this->client = new PayPalGatewayClient( $this->plugin );
        }

        return $this->client;
    }

    public function get_webhook_handler(): PayPalWebhookHandler {
        if ( null === $this->webhook_handler ) {
            $this->webhook_handler = new PayPalWebhookHandler( $this->plugin, $this->get_client(), new BillingEngine( $this->plugin ) );
        }

        return $this->webhook_handler;
    }

    public function get_button_renderer(): PayPalButtonRenderer {
        if ( null === $this->button_renderer ) {
            $this->button_renderer = new PayPalButtonRenderer( $this->plugin, $this->get_client() );
        }

        return $this->button_renderer;
    }

    public function get_settings_page(): PayPalSettingsPage {
        if ( null === $this->settings_page ) {
            $this->settings_page = new PayPalSettingsPage( $this->plugin );
        }

        return $this->settings_page;
    }

    public static function get_settings_schema(): array {
        return [
            'paypal_client_id'            => [ 'type' => 'text', 'default' => '' ],
            'paypal_client_secret'        => [ 'type' => 'text', 'default' => '' ],
            'paypal_sandbox_mode'         => [ 'type' => 'bool', 'default' => true ],
            'paypal_webhook_id'           => [ 'type' => 'text', 'default' => '' ],
            'paypal_smart_buttons_enabled'=> [ 'type' => 'bool', 'default' => true ],
        ];
    }
}
