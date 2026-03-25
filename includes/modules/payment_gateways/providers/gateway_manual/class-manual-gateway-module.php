<?php
/**
 * Manual gateway module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_manual;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\gateway_manual\ajax\ManualGatewayAjax;
use SubscriptionPro\modules\gateway_manual\pages\ManualPaymentsPage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ManualGatewayModule extends AbstractModule {

    private ?BillingEngine $billing_engine = null;

    private ?ManualPaymentApproval $approval_service = null;

    private ?ManualPaymentsPage $payments_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'manual_', 'manual' );
    }

    public function get_id(): string {
        return 'gateway_manual';
    }

    public function boot(): void {
        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'manual', 'manual_', $this->get_settings_schema() );
        }

        add_filter( 'subscriptionpro/gateways/registered', [ $this, 'register_gateway_slug' ] );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 45, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'admin_init', [ $this, 'register_wp_settings_api' ] );
        add_action( 'subscriptionpro/billing/manual_payment_pending', [ $this, 'handle_manual_payment_pending' ], 10, 3 );
        add_action( 'subscriptionpro/billing/record_payment', [ $this, 'handle_record_payment' ], 10, 2 );

        ( new ManualGatewayAjax( $this->plugin ) )->register();
    }

    public function register_gateway_slug( $gateways ): array {
        $gateways = is_array( $gateways ) ? $gateways : [];

        if ( ! in_array( 'bank_transfer', $gateways, true ) ) {
            $gateways[] = 'bank_transfer';
        }

        return $gateways;
    }

    public function register_admin_pages( $admin ): void {
        $admin->register_page(
            [
                'id'              => 'manual-payments',
                'page_title'      => __( 'Manual Payments', 'subscriptionpro' ),
                'menu_title'      => __( 'Manual Payments', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->get_payments_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 40,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-building-columns',
            ]
        );
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || 'manual-payments' !== $ug ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_script(
            'subscriptionpro-manual-admin',
            $module_url . 'assets/js/manual-admin-page.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
        wp_localize_script(
            'subscriptionpro-manual-admin',
            'subscriptionproManualAdmin',
            [
                'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
                'messages' => [
                    'rejectPrompt' => __( 'Please enter a rejection reason.', 'subscriptionpro' ),
                ],
            ]
        );
    }

    public function register_wp_settings_api(): void {
        register_setting(
            'subscriptionpro_manual',
            'subscriptionpro_manual',
            [
                'type'              => 'array',
                'sanitize_callback' => [ $this, 'sanitize_settings_payload' ],
                'default'           => $this->plugin->settings->get_module_settings( 'manual' ),
            ]
        );

        add_settings_section(
            'subscriptionpro_manual_settings',
            __( 'Manual Payment Settings', 'subscriptionpro' ),
            '__return_false',
            'subscriptionpro_manual'
        );

        foreach ( [ 'payment_instructions_html', 'payment_confirmation_template_key' ] as $field ) {
            add_settings_field(
                'manual_' . $field,
                ucwords( str_replace( '_', ' ', $field ) ),
                '__return_false',
                'subscriptionpro_manual',
                'subscriptionpro_manual_settings'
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

            $this->plugin->settings->save_module_settings( 'manual', [ $key => $value[ $key ] ] );
            $sanitized[ $key ] = $this->plugin->settings->get_option( $key );
        }

        return $sanitized;
    }

    public function create_manual_subscription( int $user_id, int $plan_id, array $gateway_data = [] ): array {
        $gateway_data['status'] = 'incomplete';

        $subscription = $this->get_billing_engine()->create_subscription(
            $user_id,
            $plan_id,
            'bank_transfer',
            $gateway_data
        );

        if ( ! empty( $subscription['id'] ) ) {
            do_action( 'subscriptionpro/billing/manual_payment_pending', (int) $subscription['id'], $user_id, $subscription );
        }

        return $subscription;
    }

    public function handle_manual_payment_pending( int $subscription_id, int $user_id, array $subscription ): void {
        $template_key = (string) $this->plugin->settings->get_option( 'manual_payment_confirmation_template_key', 'manual_payment_pending' );
        $plan_name    = '';

        if ( ! empty( $subscription['plan_id'] ) ) {
            $plan = $this->get_billing_engine()->get_plan( (int) $subscription['plan_id'] );
            $plan_name = (string) ( $plan['name'] ?? '' );
        }

        do_action(
            'subscriptionpro/mail/send',
            $template_key,
            $user_id,
            [
                'subscriber_name' => $this->resolve_user_name( $user_id ),
                'plan_name'       => $plan_name,
                'dashboard_url'   => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=manual-payments' ),
            ]
        );
    }

    public function handle_record_payment( int $subscription_id, array $payment_data ): void {
        $this->get_billing_engine()->record_payment( $subscription_id, $payment_data );
    }

    public function get_billing_engine(): BillingEngine {
        if ( null === $this->billing_engine ) {
            $this->billing_engine = new BillingEngine( $this->plugin );
        }

        return $this->billing_engine;
    }

    public function get_approval_service(): ManualPaymentApproval {
        if ( null === $this->approval_service ) {
            $this->approval_service = new ManualPaymentApproval( $this->plugin, $this->get_billing_engine() );
        }

        return $this->approval_service;
    }

    public function get_payments_page(): ManualPaymentsPage {
        if ( null === $this->payments_page ) {
            $this->payments_page = new ManualPaymentsPage( $this->plugin, $this->get_approval_service() );
        }

        return $this->payments_page;
    }

    public static function get_settings_schema(): array {
        return [
            'manual_payment_instructions_html'       => [ 'type' => 'html', 'default' => '' ],
            'manual_payment_confirmation_template_key' => [ 'type' => 'text', 'default' => 'manual_payment_pending' ],
        ];
    }

    private function resolve_user_name( int $user_id ): string {
        $user = get_userdata( $user_id );

        if ( ! $user ) {
            return '';
        }

        return (string) ( $user->display_name ?: $user->user_login );
    }
}
