<?php
/**
 * Razorpay gateway module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_razorpay;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\gateway_razorpay\ajax\RazorpayGatewayAjax;
use SubscriptionPro\modules\gateway_razorpay\pages\RazorpaySettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RazorpayGatewayModule extends AbstractModule {

    private ?RazorpayGatewayClient $client = null;

    private ?RazorpayWebhookHandler $webhook_handler = null;

    private ?RazorpayCheckoutShortcode $checkout_shortcode = null;

    private ?RazorpaySettingsPage $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'razorpay_', 'razorpay' );
    }

    public function get_id(): string {
        return 'gateway_razorpay';
    }

    public function boot(): void {
        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'razorpay', 'razorpay_', $this->get_settings_schema() );
        }

        add_filter( 'subscriptionpro/gateways/registered', [ $this, 'register_gateway_slug' ] );
        add_filter( 'subscriptionpro/gateways/webhook_handler/razorpay', [ $this, 'register_webhook_handler' ], 10, 4 );
        add_action( 'subscriptionpro/billing/retry_payment', [ $this, 'retry_payment' ], 10, 3 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 43, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_checkout_assets' ] );
        add_action( 'admin_init', [ $this, 'register_wp_settings_api' ] );

        add_shortcode( 'subscriptionpro_razorpay_checkout', [ $this->get_checkout_shortcode(), 'render' ] );

        ( new RazorpayGatewayAjax( $this->plugin ) )->register();
    }

    public function register_gateway_slug( $gateways ): array {
        $gateways = is_array( $gateways ) ? $gateways : [];

        if ( ! in_array( 'razorpay', $gateways, true ) ) {
            $gateways[] = 'razorpay';
        }

        return $gateways;
    }

    public function register_webhook_handler( $handler, string $gateway, array $payload, $plugin ) {
        unset( $payload, $plugin );

        if ( 'razorpay' !== $gateway ) {
            return $handler;
        }

        return $this->get_webhook_handler();
    }

    public function retry_payment( int $subscription_id, array $subscription, array $metadata ): void {
        unset( $metadata );

        if ( 'razorpay' !== (string) ( $subscription['gateway'] ?? '' ) ) {
            return;
        }

        $gateway_subscription_id = (string) ( $subscription['gateway_subscription_id'] ?? '' );

        if ( '' === $gateway_subscription_id ) {
            return;
        }

        try {
            $details = $this->get_client()->fetch_subscription( $gateway_subscription_id );
            $status  = strtolower( (string) ( $details['status'] ?? '' ) );

            if ( in_array( $status, [ 'active', 'authenticated' ], true ) ) {
                ( new SubscriptionsTable() )->update(
                    $subscription_id,
                    [
                        'status' => 'active',
                    ]
                );
            }
        } catch ( \Throwable $throwable ) {
            $current_meta                             = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
            $current_meta['razorpay_retry_error']    = $throwable->getMessage();
            $current_meta['razorpay_retry_checked']  = gmdate( 'Y-m-d H:i:s' );

            ( new SubscriptionsTable() )->update(
                $subscription_id,
                [ 'metadata' => $current_meta ]
            );
        }
    }

    public function register_admin_pages( $admin ): void {
        $admin->register_page(
            [
                'id'              => 'razorpay-settings',
                'page_title'      => __( 'Razorpay Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'Razorpay', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->get_settings_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 38,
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

        if ( 'subscriptionpro-dashboard' !== $page || 'razorpay-settings' !== $ug ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-razorpay-admin',
            $module_url . 'assets/css/razorpay-admin-page.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );
        wp_enqueue_script(
            'subscriptionpro-razorpay-admin',
            $module_url . 'assets/js/razorpay-admin-page.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-razorpay-admin',
            'subscriptionproRazorpayAdmin',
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

        if ( ! $post || ! has_shortcode( (string) $post->post_content, 'subscriptionpro_razorpay_checkout' ) ) {
            return;
        }

        $key_id = (string) $this->plugin->settings->get_option( 'razorpay_key_id', '' );

        if ( '' === $key_id ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-razorpay-checkout',
            $module_url . 'assets/css/razorpay-admin-page.css',
            [],
            SUBSCRIPTIONPRO_VERSION
        );
        wp_enqueue_script( 'subscriptionpro-razorpay-sdk', 'https://checkout.razorpay.com/v1/checkout.js', [], null, true );
        wp_enqueue_script(
            'subscriptionpro-razorpay-checkout',
            $module_url . 'assets/js/razorpay-checkout.js',
            [ 'jquery', 'subscriptionpro-razorpay-sdk' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-razorpay-checkout',
            'subscriptionproRazorpayCheckout',
            [
                'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'subscriptionpro_razorpay_checkout' ),
                'keyId'    => $key_id,
                'messages' => [
                    'missingPlan'   => __( 'The selected plan could not be loaded.', 'subscriptionpro' ),
                    'requestFailed' => __( 'Razorpay checkout could not be prepared.', 'subscriptionpro' ),
                ],
            ]
        );
    }

    public function register_wp_settings_api(): void {
        register_setting(
            'subscriptionpro_razorpay',
            'subscriptionpro_razorpay',
            [
                'type'              => 'array',
                'sanitize_callback' => [ $this, 'sanitize_settings_payload' ],
                'default'           => $this->plugin->settings->get_module_settings( 'razorpay' ),
            ]
        );

        add_settings_section(
            'subscriptionpro_razorpay_keys',
            __( 'Razorpay Credentials', 'subscriptionpro' ),
            '__return_false',
            'subscriptionpro_razorpay'
        );

        foreach ( [ 'key_id', 'key_secret', 'webhook_secret' ] as $field ) {
            add_settings_field(
                'razorpay_' . $field,
                ucfirst( str_replace( '_', ' ', $field ) ),
                '__return_false',
                'subscriptionpro_razorpay',
                'subscriptionpro_razorpay_keys'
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

            $this->plugin->settings->save_module_settings( 'razorpay', [ $key => $value[ $key ] ] );
            $sanitized[ $key ] = $this->plugin->settings->get_option( $key );
        }

        return $sanitized;
    }

    public function get_client(): RazorpayGatewayClient {
        if ( null === $this->client ) {
            $this->client = new RazorpayGatewayClient( $this->plugin );
        }

        return $this->client;
    }

    public function get_webhook_handler(): RazorpayWebhookHandler {
        if ( null === $this->webhook_handler ) {
            $this->webhook_handler = new RazorpayWebhookHandler( $this->plugin, $this->get_client(), new BillingEngine( $this->plugin ) );
        }

        return $this->webhook_handler;
    }

    public function get_checkout_shortcode(): RazorpayCheckoutShortcode {
        if ( null === $this->checkout_shortcode ) {
            $this->checkout_shortcode = new RazorpayCheckoutShortcode( $this->plugin, $this->get_client() );
        }

        return $this->checkout_shortcode;
    }

    public function get_settings_page(): RazorpaySettingsPage {
        if ( null === $this->settings_page ) {
            $this->settings_page = new RazorpaySettingsPage( $this->plugin );
        }

        return $this->settings_page;
    }

    public static function get_settings_schema(): array {
        return [
            'razorpay_key_id'         => [ 'type' => 'text', 'default' => '' ],
            'razorpay_key_secret'     => [ 'type' => 'text', 'default' => '' ],
            'razorpay_webhook_secret' => [ 'type' => 'text', 'default' => '' ],
        ];
    }
}
