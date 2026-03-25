<?php
/**
 * Mollie gateway module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_mollie;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\gateway_mollie\ajax\MollieGatewayAjax;
use SubscriptionPro\modules\gateway_mollie\pages\MollieSettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MollieGatewayModule extends AbstractModule {

    private ?MollieGatewayClient $client = null;

    private ?MollieWebhookHandler $webhook_handler = null;

    private ?MollieSettingsPage $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'mollie_', 'mollie' );
    }

    public function get_id(): string {
        return 'gateway_mollie';
    }

    public function boot(): void {
        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'mollie', 'mollie_', $this->get_settings_schema() );
        }

        add_filter( 'subscriptionpro/gateways/registered', [ $this, 'register_gateway_slug' ] );
        add_filter( 'subscriptionpro/gateways/webhook_handler/mollie', [ $this, 'register_webhook_handler' ], 10, 4 );
        add_action( 'subscriptionpro/billing/retry_payment', [ $this, 'retry_payment' ], 10, 3 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 44, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'admin_init', [ $this, 'register_wp_settings_api' ] );

        ( new MollieGatewayAjax( $this->plugin ) )->register();
    }

    public function register_gateway_slug( $gateways ): array {
        $gateways = is_array( $gateways ) ? $gateways : [];

        if ( ! in_array( 'mollie', $gateways, true ) ) {
            $gateways[] = 'mollie';
        }

        return $gateways;
    }

    public function register_webhook_handler( $handler, string $gateway, array $payload, $plugin ) {
        unset( $payload, $plugin );

        if ( 'mollie' !== $gateway ) {
            return $handler;
        }

        return $this->get_webhook_handler();
    }

    public function retry_payment( int $subscription_id, array $subscription, array $metadata ): void {
        unset( $metadata );

        if ( 'mollie' !== (string) ( $subscription['gateway'] ?? '' ) ) {
            return;
        }

        $gateway_subscription_id = (string) ( $subscription['gateway_subscription_id'] ?? '' );

        if ( '' === $gateway_subscription_id ) {
            return;
        }

        try {
            $details = $this->get_client()->get_payment( $gateway_subscription_id );
            $status  = strtolower( (string) ( $details['status'] ?? '' ) );

            if ( 'paid' === $status ) {
                ( new SubscriptionsTable() )->update(
                    $subscription_id,
                    [
                        'status' => 'active',
                    ]
                );
            }
        } catch ( \Throwable $throwable ) {
            $current_meta                           = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
            $current_meta['mollie_retry_error']    = $throwable->getMessage();
            $current_meta['mollie_retry_checked']  = gmdate( 'Y-m-d H:i:s' );

            ( new SubscriptionsTable() )->update(
                $subscription_id,
                [ 'metadata' => $current_meta ]
            );
        }
    }

    public function register_admin_pages( $admin ): void {
        $admin->register_page(
            [
                'id'              => 'mollie-settings',
                'page_title'      => __( 'Mollie Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'Mollie', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->get_settings_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 39,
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

        if ( 'subscriptionpro-dashboard' !== $page || 'mollie-settings' !== $ug ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-mollie-admin',
            $module_url . 'assets/css/mollie-admin-page.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );
        wp_enqueue_script(
            'subscriptionpro-mollie-admin',
            $module_url . 'assets/js/mollie-admin-page.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-mollie-admin',
            'subscriptionproMollieAdmin',
            [
                'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
                'nonce'      => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
                'copied'     => __( 'Copied to clipboard.', 'subscriptionpro' ),
                'copyFailed' => __( 'Unable to copy the webhook URL.', 'subscriptionpro' ),
            ]
        );
    }

    public function register_wp_settings_api(): void {
        register_setting(
            'subscriptionpro_mollie',
            'subscriptionpro_mollie',
            [
                'type'              => 'array',
                'sanitize_callback' => [ $this, 'sanitize_settings_payload' ],
                'default'           => $this->plugin->settings->get_module_settings( 'mollie' ),
            ]
        );

        add_settings_section(
            'subscriptionpro_mollie_keys',
            __( 'Mollie Credentials', 'subscriptionpro' ),
            '__return_false',
            'subscriptionpro_mollie'
        );

        add_settings_field(
            'mollie_api_key',
            __( 'API Key', 'subscriptionpro' ),
            '__return_false',
            'subscriptionpro_mollie',
            'subscriptionpro_mollie_keys'
        );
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

            $this->plugin->settings->save_module_settings( 'mollie', [ $key => $value[ $key ] ] );
            $sanitized[ $key ] = $this->plugin->settings->get_option( $key );
        }

        return $sanitized;
    }

    public function get_client(): MollieGatewayClient {
        if ( null === $this->client ) {
            $this->client = new MollieGatewayClient( $this->plugin );
        }

        return $this->client;
    }

    public function get_webhook_handler(): MollieWebhookHandler {
        if ( null === $this->webhook_handler ) {
            $this->webhook_handler = new MollieWebhookHandler( $this->plugin, $this->get_client(), new BillingEngine( $this->plugin ) );
        }

        return $this->webhook_handler;
    }

    public function get_settings_page(): MollieSettingsPage {
        if ( null === $this->settings_page ) {
            $this->settings_page = new MollieSettingsPage( $this->plugin );
        }

        return $this->settings_page;
    }

    public static function get_settings_schema(): array {
        return [
            'mollie_api_key' => [ 'type' => 'text', 'default' => '' ],
        ];
    }
}
