<?php
/**
 * Webhook manager module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\webhook_manager;

use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\dashboard\DashboardRegistry;
use SubscriptionPro\modules\webhook_manager\ajax\WebhookManagerAjax;
use SubscriptionPro\modules\webhook_manager\db\OutboundWebhooksTable;
use SubscriptionPro\modules\webhook_manager\db\WebhookDeliveriesTable;
use SubscriptionPro\modules\webhook_manager\pages\DeliveryLogPage;
use SubscriptionPro\modules\webhook_manager\pages\WebhooksPage;
use SubscriptionPro\modules\webhook_manager\schema\WebhookManagerSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WebhookManagerModule extends AbstractModule {

    public const DELIVERY_HOOK = 'subscriptionpro_deliver_webhook';

    private ?WebhookDispatcher $dispatcher = null;

    private ?AutomationCatalogController $automation_catalog = null;

    private ?WebhooksPage $webhooks_page = null;

    private ?DeliveryLogPage $delivery_log_page = null;

    public function get_id(): string {
        return 'webhook_manager';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new WebhookManagerSchema() );
        }

        add_action( BillingCoreModule::HOOK_SUBSCRIPTION_CREATED, [ $this, 'dispatch_subscription_created' ], 10, 2 );
        add_action( BillingCoreModule::HOOK_SUBSCRIPTION_CANCELLED, [ $this, 'dispatch_subscription_cancelled' ], 10, 3 );
        add_action( BillingCoreModule::HOOK_SUBSCRIPTION_RENEWED, [ $this, 'dispatch_subscription_renewed' ], 10, 4 );
        add_action( BillingCoreModule::HOOK_INVOICE_PAID, [ $this, 'dispatch_invoice_paid' ], 10, 3 );
        add_action( BillingCoreModule::HOOK_INVOICE_FAILED, [ $this, 'dispatch_invoice_failed' ], 10, 3 );
        add_action( 'subscriptionpro/billing/subscription_plan_changed', [ $this, 'dispatch_plan_changed' ], 10, 4 );
        add_action( 'subscriptionpro/license/key_issued', [ $this, 'dispatch_license_issued' ], 10, 2 );
        add_action( 'subscriptionpro/affiliate/payout_processed', [ $this, 'dispatch_affiliate_payout_processed' ], 10, 3 );
        add_action( self::DELIVERY_HOOK, [ $this, 'handle_scheduled_delivery' ], 10, 3 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 240, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'subscriptionpro_dashboard_module_contribute_webhook_manager', [ $this, 'contribute_to_dashboard' ], 10, 3 );
        add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );

        ( new WebhookManagerAjax( $this->plugin ) )->register();
    }

    public function register_rest_routes(): void {
        $this->automation_catalog()->register_routes();
    }

    public function handle_scheduled_delivery( int $webhook_id, string $event_type, array $payload ): void {
        $this->dispatcher()->deliver( $webhook_id, $event_type, $payload );
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'webhooks',
                'page_title'      => __( 'Webhooks', 'subscriptionpro' ),
                'menu_title'      => __( 'Webhooks', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->webhooks_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 245,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-plug-circle-bolt',
            ],
            [
                'id'              => 'webhook-delivery-log',
                'page_title'      => __( 'Delivery Log', 'subscriptionpro' ),
                'menu_title'      => __( 'Delivery Log', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->delivery_log_page(), 'get_scheme' ],
                'parent_id'       => 'webhooks',
                'priority'        => 246,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-clock-rotate-left',
            ],
        ];

        foreach ( $pages as $page ) {
            $admin->register_page( $page );
        }
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'webhooks', 'webhook-delivery-log' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-webhook-manager-admin',
            $module_url . 'assets/css/webhook-manager-admin.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-webhook-manager-admin',
            $module_url . 'assets/js/webhook-manager-admin.js',
            [ 'jquery' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-webhook-manager-admin',
            'subscriptionproWebhookManager',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
            ]
        );
    }

    public function dispatcher(): WebhookDispatcher {
        if ( null === $this->dispatcher ) {
            $this->dispatcher = new WebhookDispatcher();
        }

        return $this->dispatcher;
    }

    public function automation_catalog(): AutomationCatalogController {
        if ( null === $this->automation_catalog ) {
            $this->automation_catalog = new AutomationCatalogController( $this->plugin, $this );
        }

        return $this->automation_catalog;
    }

    public function get_supported_events(): array {
        return [
            'subscription.created',
            'subscription.cancelled',
            'subscription.renewed',
            'invoice.paid',
            'invoice.failed',
            'subscription.plan_changed',
            'license.issued',
            'affiliate.payout_processed',
        ];
    }

    public function contribute_to_dashboard( array $module, DashboardRegistry $registry, $plugin ): void {
        unset( $module, $plugin );

        $webhooks_table    = new OutboundWebhooksTable();
        $deliveries_table  = new WebhookDeliveriesTable();

        $active_endpoints  = $webhooks_table->count( [ 'is_active' => 1 ] );
        $failed_deliveries = $deliveries_table->count( [ 'status' => 'failed' ] );
        $pending_deliveries = $deliveries_table->count( [ 'status' => 'pending' ] );
        $successful_deliveries = $deliveries_table->count( [ 'status' => 'success' ] );

        do_action(
            'subscriptionpro_dashboard_register_status',
            [
                'id'       => 'webhook-delivery-health',
                'text'     => __( 'Webhook Delivery Health', 'subscriptionpro' ),
                'detail'   => sprintf(
                    /* translators: 1: active endpoints, 2: failed deliveries */
                    __( '%1$d endpoints are active and %2$d deliveries have failed recently.', 'subscriptionpro' ),
                    $active_endpoints,
                    $failed_deliveries
                ),
                'icon'     => 'fa-solid fa-plug-circle-bolt',
                'badge'    => [
                    'text'       => $failed_deliveries > 0 ? __( 'Investigate', 'subscriptionpro' ) : __( 'Healthy', 'subscriptionpro' ),
                    'badge_type' => $failed_deliveries > 0 ? 'warning' : 'success',
                ],
                'priority' => 42,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_coverage',
            [
                'id'       => 'webhook-success-ratio',
                'title'    => __( 'Webhook Delivery Success', 'subscriptionpro' ),
                'value'    => $successful_deliveries,
                'max'      => max( 1, $successful_deliveries + $failed_deliveries + $pending_deliveries ),
                'status'   => $failed_deliveries > 0 ? 'warning' : 'success',
                'label'    => sprintf(
                    /* translators: 1: successful deliveries, 2: failed deliveries, 3: pending deliveries */
                    __( '%1$d successful, %2$d failed, %3$d pending', 'subscriptionpro' ),
                    $successful_deliveries,
                    $failed_deliveries,
                    $pending_deliveries
                ),
                'priority' => 42,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_tile',
            [
                'title'    => __( 'Webhook Center', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-tower-broadcast',
                'content'  => __( 'Monitor endpoint readiness and recent outbound delivery behavior.', 'subscriptionpro' ),
                'footer'   => [
                    'label' => __( 'Open Webhooks', 'subscriptionpro' ),
                    'url'   => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=webhooks' ),
                ],
                'priority' => 58,
            ]
        );

        $registry->add_extra_card(
            [
                'span'      => 6,
                'priority'  => 60,
                'component' => [
                    'type'  => 'card',
                    'title' => __( 'Delivery Signals', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-satellite-dish',
                    'data'  => [
                        [
                            'type'    => 'list',
                            'items'   => [
                                [
                                    'title'       => __( 'Active Endpoints', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d outbound destinations are enabled and ready to receive events.', 'subscriptionpro' ), $active_endpoints ),
                                    'icon'        => 'fa-solid fa-link',
                                ],
                                [
                                    'title'       => __( 'Failed Deliveries', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d webhook attempts failed and may need retry or endpoint review.', 'subscriptionpro' ), $failed_deliveries ),
                                    'icon'        => 'fa-solid fa-triangle-exclamation',
                                ],
                                [
                                    'title'       => __( 'Queued Deliveries', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d deliveries are still waiting in the async queue.', 'subscriptionpro' ), $pending_deliveries ),
                                    'icon'        => 'fa-solid fa-clock-rotate-left',
                                ],
                            ],
                            'style'   => 'timeline',
                            'compact' => false,
                        ],
                    ],
                ],
            ],
            'row_3'
        );
    }

    public function dispatch_subscription_created( int $subscription_id, array $subscription ): void {
        $this->dispatcher()->dispatch(
            'subscription.created',
            [
                'subscription_id' => $subscription_id,
                'subscription'    => $subscription,
            ]
        );
    }

    public function dispatch_subscription_cancelled( int $subscription_id, array $subscription, bool $immediate ): void {
        $this->dispatcher()->dispatch(
            'subscription.cancelled',
            [
                'subscription_id' => $subscription_id,
                'subscription'    => $subscription,
                'immediate'       => $immediate,
            ]
        );
    }

    public function dispatch_subscription_renewed( int $subscription_id, array $subscription, int $invoice_id, array $invoice ): void {
        $this->dispatcher()->dispatch(
            'subscription.renewed',
            [
                'subscription_id' => $subscription_id,
                'subscription'    => $subscription,
                'invoice_id'      => $invoice_id,
                'invoice'         => $invoice,
            ]
        );
    }

    public function dispatch_invoice_paid( int $invoice_id, array $invoice, array $subscription ): void {
        $this->dispatcher()->dispatch(
            'invoice.paid',
            [
                'invoice_id'    => $invoice_id,
                'invoice'       => $invoice,
                'subscription'  => $subscription,
                'subscription_id' => (int) ( $subscription['id'] ?? 0 ),
            ]
        );
    }

    public function dispatch_invoice_failed( int $subscription_id, array $subscription, array $context ): void {
        $this->dispatcher()->dispatch(
            'invoice.failed',
            [
                'subscription_id' => $subscription_id,
                'subscription'    => $subscription,
                'context'         => $context,
            ]
        );
    }

    public function dispatch_plan_changed( int $subscription_id, array $subscription, int $new_plan_id, string $proration_mode ): void {
        $this->dispatcher()->dispatch(
            'subscription.plan_changed',
            [
                'subscription_id' => $subscription_id,
                'subscription'    => $subscription,
                'new_plan_id'     => $new_plan_id,
                'proration_mode'  => $proration_mode,
            ]
        );
    }

    public function dispatch_license_issued( int $subscription_id, array $subscription ): void {
        $this->dispatcher()->dispatch(
            'license.issued',
            [
                'subscription_id' => $subscription_id,
                'subscription'    => $subscription,
            ]
        );
    }

    public function dispatch_affiliate_payout_processed( int $batch_id, array $affiliate_ids, array $summary ): void {
        $this->dispatcher()->dispatch(
            'affiliate.payout_processed',
            [
                'batch_id'      => $batch_id,
                'affiliate_ids' => $affiliate_ids,
                'summary'       => $summary,
            ]
        );
    }

    private function webhooks_page(): WebhooksPage {
        if ( null === $this->webhooks_page ) {
            $this->webhooks_page = new WebhooksPage( $this->plugin, $this );
        }

        return $this->webhooks_page;
    }

    private function delivery_log_page(): DeliveryLogPage {
        if ( null === $this->delivery_log_page ) {
            $this->delivery_log_page = new DeliveryLogPage( $this->plugin, $this );
        }

        return $this->delivery_log_page;
    }
}
