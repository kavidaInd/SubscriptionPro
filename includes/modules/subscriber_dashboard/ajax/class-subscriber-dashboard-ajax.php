<?php
/**
 * Subscriber dashboard AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscriber_dashboard\ajax;

use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\PaymentMethodsTable;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\gateway_manual\ManualGatewayModule;
use SubscriptionPro\modules\gateway_stripe\StripeGatewayClient;
use SubscriptionPro\modules\license_manager\db\LicenseActivationsTable;
use SubscriptionPro\modules\license_manager\db\LicenseKeysTable;
use SubscriptionPro\modules\tax_engine\db\CustomerTaxInfoTable;
use SubscriptionPro\modules\usage_metering\db\UsageLimitsTable;
use SubscriptionPro\modules\usage_metering\UsageRecorder;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriberDashboardAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    private ?BillingEngine $billing_engine = null;

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_dash_get_overview'               => [ 'handler' => [ $this, 'handle_get_overview' ], 'cap' => 'read' ],
                'subscriptionpro_dash_get_subscriptions'          => [ 'handler' => [ $this, 'handle_get_subscriptions' ], 'cap' => 'read' ],
                'subscriptionpro_dash_cancel_subscription'        => [ 'handler' => [ $this, 'handle_cancel_subscription' ], 'cap' => 'read' ],
                'subscriptionpro_dash_pause_subscription'         => [ 'handler' => [ $this, 'handle_pause_subscription' ], 'cap' => 'read' ],
                'subscriptionpro_dash_resume_subscription'        => [ 'handler' => [ $this, 'handle_resume_subscription' ], 'cap' => 'read' ],
                'subscriptionpro_dash_change_plan'                => [ 'handler' => [ $this, 'handle_change_plan' ], 'cap' => 'read' ],
                'subscriptionpro_dash_cancel_with_offer'          => [ 'handler' => [ $this, 'handle_cancel_with_offer' ], 'cap' => 'read' ],
                'subscriptionpro_dash_create_manual_subscription' => [ 'handler' => [ $this, 'handle_create_manual_subscription' ], 'cap' => 'read' ],
                'subscriptionpro_dash_get_invoices'               => [ 'handler' => [ $this, 'handle_get_invoices' ], 'cap' => 'read' ],
                'subscriptionpro_dash_get_license_keys'           => [ 'handler' => [ $this, 'handle_get_license_keys' ], 'cap' => 'read' ],
                'subscriptionpro_dash_revoke_activation'          => [ 'handler' => [ $this, 'handle_revoke_activation' ], 'cap' => 'read' ],
                'subscriptionpro_dash_get_payment_methods'        => [ 'handler' => [ $this, 'handle_get_payment_methods' ], 'cap' => 'read' ],
                'subscriptionpro_dash_delete_payment_method'      => [ 'handler' => [ $this, 'handle_delete_payment_method' ], 'cap' => 'read' ],
                'subscriptionpro_dash_set_default_payment_method' => [ 'handler' => [ $this, 'handle_set_default_payment_method' ], 'cap' => 'read' ],
                'subscriptionpro_dash_save_preferences'           => [ 'handler' => [ $this, 'handle_save_preferences' ], 'cap' => 'read' ],
                'subscriptionpro_dash_get_billing_portal'         => [ 'handler' => [ $this, 'handle_get_billing_portal' ], 'cap' => 'read' ],
                'subscriptionpro_dash_save_billing_profile'       => [ 'handler' => [ $this, 'handle_save_billing_profile' ], 'cap' => 'read' ],
                'subscriptionpro_dash_get_profile'                => [ 'handler' => [ $this, 'handle_get_profile' ], 'cap' => 'read' ],
                'subscriptionpro_save_subscriber_dashboard_settings' => [ 'handler' => [ $this, 'handle_save_subscriber_dashboard_settings' ], 'cap' => 'manage_options' ],
            ]
        );
    }

    public function handle_save_subscriber_dashboard_settings(): void {
        $this->verify_cap( 'manage_options' );

        $settings = [
            'subscriber_dashboard_enabled'              => ! empty( $_POST['subscriber_dashboard_enabled'] ),
            'subscriber_dashboard_show_usage_summary'   => ! empty( $_POST['subscriber_dashboard_show_usage_summary'] ),
            'subscriber_dashboard_show_billing_portal'  => ! empty( $_POST['subscriber_dashboard_show_billing_portal'] ),
            'subscriber_dashboard_show_license_keys'    => ! empty( $_POST['subscriber_dashboard_show_license_keys'] ),
            'subscriber_dashboard_allow_pause_requests' => ! empty( $_POST['subscriber_dashboard_allow_pause_requests'] ),
            'subscriber_dashboard_allow_cancel_requests'=> ! empty( $_POST['subscriber_dashboard_allow_cancel_requests'] ),
            'subscriber_dashboard_allow_plan_changes'   => ! empty( $_POST['subscriber_dashboard_allow_plan_changes'] ),
            'subscriber_dashboard_enable_retention_offers' => ! empty( $_POST['subscriber_dashboard_enable_retention_offers'] ),
        ];

        $this->plugin->settings->save_module_settings( 'subscriber_dashboard', $settings );

        $this->send_success(
            [
                'message'      => __( 'Subscriber portal settings saved.', 'subscriptionpro' ),
                'reload_page'  => false,
            ]
        );
    }

    public function handle_get_overview(): void {
        $user_id        = $this->require_dashboard_user();
        $subscriptions  = $this->get_user_subscriptions( $user_id );
        $active         = $this->find_primary_subscription( $subscriptions );
        $licenses       = ( new LicenseKeysTable() )->find_where( [ 'user_id' => $user_id ], 100, 0 );
        $methods        = ( new PaymentMethodsTable() )->find_where( [ 'user_id' => $user_id ], 20, 0 );
        $invoices       = ( new InvoicesTable() )->find_where( [ 'user_id' => $user_id ], 50, 0 );
        $active_invoice = $this->find_latest_paid_invoice( $invoices );
        $gateway_labels = $this->get_enabled_gateway_labels();
        $usage_insights = $active ? $this->build_usage_insights( $active ) : [];

        $overview_cards = [
            [
                'key'   => 'active_plan',
                'title' => __( 'Active Plan', 'subscriptionpro' ),
                'value' => $active ? (string) ( $active['plan']['name'] ?? __( 'Custom subscription', 'subscriptionpro' ) ) : __( 'No active plan', 'subscriptionpro' ),
                'meta'  => $active ? $this->format_status_label( (string) ( $active['status'] ?? 'inactive' ) ) : __( 'You can subscribe anytime.', 'subscriptionpro' ),
                'class' => $active ? 'is-success' : 'is-neutral',
            ],
            [
                'key'   => 'next_billing',
                'title' => __( 'Next Billing', 'subscriptionpro' ),
                'value' => $active && ! empty( $active['current_period_end'] ) ? $this->format_datetime_label( (string) $active['current_period_end'] ) : __( 'Not scheduled', 'subscriptionpro' ),
                'meta'  => $active ? __( 'Based on your active subscription period.', 'subscriptionpro' ) : __( 'No renewal is currently scheduled.', 'subscriptionpro' ),
                'class' => $active ? 'is-info' : 'is-neutral',
            ],
            [
                'key'   => 'license_status',
                'title' => __( 'License Keys', 'subscriptionpro' ),
                'value' => count( $licenses ),
                'meta'  => sprintf( __( '%d active key(s)', 'subscriptionpro' ), count( array_filter( $licenses, static fn( array $row ): bool => 'active' === (string) ( $row['status'] ?? '' ) ) ) ),
                'class' => ! empty( $licenses ) ? 'is-success' : 'is-neutral',
            ],
            [
                'key'   => 'payment_method',
                'title' => __( 'Default Payment Method', 'subscriptionpro' ),
                'value' => $this->format_default_payment_method( $methods, $gateway_labels ),
                'meta'  => ! empty( $methods )
                    ? ( $active_invoice ? sprintf( __( 'Latest successful payment: %s', 'subscriptionpro' ), $this->format_datetime_label( (string) ( $active_invoice['paid_at'] ?? $active_invoice['created_at'] ?? '' ) ) ) : __( 'No recent payment history yet.', 'subscriptionpro' ) )
                    : $this->format_enabled_gateway_meta( $gateway_labels ),
                'class' => ! empty( $methods ) || ! empty( $gateway_labels ) ? 'is-info' : 'is-neutral',
            ],
        ];

        $usage_summary = [
            [ 'label' => __( 'Total subscriptions', 'subscriptionpro' ), 'value' => count( $subscriptions ) ],
            [ 'label' => __( 'Paid invoices', 'subscriptionpro' ), 'value' => count( array_filter( $invoices, static fn( array $invoice ): bool => 'paid' === (string) ( $invoice['status'] ?? '' ) ) ) ],
            [ 'label' => __( 'Saved payment methods', 'subscriptionpro' ), 'value' => count( $methods ) ],
            [ 'label' => __( 'Available gateways', 'subscriptionpro' ), 'value' => count( $gateway_labels ) ],
            [ 'label' => __( 'Active activations', 'subscriptionpro' ), 'value' => $this->count_active_activations( $licenses ) ],
        ];

        if ( ! empty( $usage_insights ) ) {
            $warning_count = count(
                array_filter(
                    $usage_insights,
                    static fn( array $insight ): bool => in_array( (string) ( $insight['state'] ?? 'ok' ), [ 'soft_limit', 'hard_limit' ], true )
                )
            );

            $usage_summary[] = [
                'label' => __( 'Metered Metrics', 'subscriptionpro' ),
                'value' => count( $usage_insights ),
            ];
            $usage_summary[] = [
                'label' => __( 'Usage Warnings', 'subscriptionpro' ),
                'value' => $warning_count,
            ];
        }

        $this->send_success(
            [
                'message' => __( 'Overview loaded.', 'subscriptionpro' ),
                'html'    => $this->render_overview_panel( $overview_cards, $usage_summary, $usage_insights ),
                'cards'   => $overview_cards,
            ]
        );
    }

    public function handle_get_subscriptions(): void {
        $user_id       = $this->require_dashboard_user();
        $subscriptions = $this->get_user_subscriptions( $user_id );

        $this->send_success(
            [
                'message' => __( 'Subscriptions loaded.', 'subscriptionpro' ),
                'html'    => $this->render_subscriptions_panel( $subscriptions ),
            ]
        );
    }

    public function handle_cancel_subscription(): void {
        if ( ! $this->plugin->settings->get_option( 'subscriber_dashboard_allow_cancel_requests', true ) ) {
            $this->send_error( __( 'Subscription cancellation is currently disabled in the customer portal.', 'subscriptionpro' ), 403, 'cancel_disabled' );
        }

        $user_id         = $this->require_dashboard_user();
        $subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_id'] ) ) : 0;
        $subscription    = ( new SubscriptionsTable() )->find( $subscription_id );

        if ( ! $subscription || (int) $subscription['user_id'] !== $user_id ) {
            $this->send_error( __( 'Subscription not found.', 'subscriptionpro' ), 404, 'subscription_not_found' );
        }

        if ( ! $this->billing()->cancel_subscription( $subscription_id, false ) ) {
            $this->send_error( __( 'We could not cancel that subscription right now.', 'subscriptionpro' ), 500, 'cancel_failed' );
        }

        $this->send_success( [ 'message' => __( 'Subscription will cancel at the end of the billing period.', 'subscriptionpro' ) ] );
    }

    public function handle_pause_subscription(): void {
        if ( ! $this->plugin->settings->get_option( 'subscriber_dashboard_allow_pause_requests', true ) ) {
            $this->send_error( __( 'Subscription pause requests are currently disabled in the customer portal.', 'subscriptionpro' ), 403, 'pause_disabled' );
        }

        $user_id         = $this->require_dashboard_user();
        $subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_id'] ) ) : 0;
        $resume_date     = isset( $_POST['resume_date'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['resume_date'] ) ) : null;
        $subscription    = ( new SubscriptionsTable() )->find( $subscription_id );

        if ( ! $subscription || (int) $subscription['user_id'] !== $user_id ) {
            $this->send_error( __( 'Subscription not found.', 'subscriptionpro' ), 404, 'subscription_not_found' );
        }

        if ( ! $this->billing()->pause_subscription( $subscription_id, $resume_date ?: null ) ) {
            $this->send_error( __( 'We could not pause that subscription right now.', 'subscriptionpro' ), 500, 'pause_failed' );
        }

        $this->send_success( [ 'message' => __( 'Subscription paused.', 'subscriptionpro' ) ] );
    }

    public function handle_resume_subscription(): void {
        $user_id         = $this->require_dashboard_user();
        $subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_id'] ) ) : 0;
        $subscription    = ( new SubscriptionsTable() )->find( $subscription_id );

        if ( ! $subscription || (int) $subscription['user_id'] !== $user_id ) {
            $this->send_error( __( 'Subscription not found.', 'subscriptionpro' ), 404, 'subscription_not_found' );
        }

        if ( 'paused' !== (string) ( $subscription['status'] ?? '' ) ) {
            $this->send_error( __( 'Only paused subscriptions can be resumed from the customer portal.', 'subscriptionpro' ), 400, 'subscription_not_paused' );
        }

        if ( ! $this->billing()->resume_subscription( $subscription_id ) ) {
            $this->send_error( __( 'We could not resume that subscription right now.', 'subscriptionpro' ), 500, 'resume_failed' );
        }

        $this->send_success( [ 'message' => __( 'Subscription resumed.', 'subscriptionpro' ) ] );
    }

    public function handle_change_plan(): void {
        if ( ! $this->plugin->settings->get_option( 'subscriber_dashboard_allow_plan_changes', true ) ) {
            $this->send_error( __( 'Plan changes are currently disabled in the customer portal.', 'subscriptionpro' ), 403, 'plan_change_disabled' );
        }

        $user_id         = $this->require_dashboard_user();
        $subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_id'] ) ) : 0;
        $new_plan_id     = isset( $_POST['plan_id'] ) ? absint( wp_unslash( (string) $_POST['plan_id'] ) ) : 0;
        $proration_mode  = isset( $_POST['proration_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['proration_mode'] ) ) : 'next_period';
        $subscription    = ( new SubscriptionsTable() )->find( $subscription_id );
        $new_plan        = ( new PlansTable() )->find( $new_plan_id );

        if ( ! $subscription || (int) $subscription['user_id'] !== $user_id ) {
            $this->send_error( __( 'Subscription not found.', 'subscriptionpro' ), 404, 'subscription_not_found' );
        }

        if ( ! $new_plan || empty( $new_plan['is_active'] ) ) {
            $this->send_error( __( 'Please choose a valid active plan.', 'subscriptionpro' ), 400, 'invalid_plan' );
        }

        if ( (int) ( $subscription['plan_id'] ?? 0 ) === $new_plan_id ) {
            $this->send_error( __( 'This subscription is already on the selected plan.', 'subscriptionpro' ), 400, 'plan_unchanged' );
        }

        if ( ! in_array( $proration_mode, [ 'immediate', 'next_period', 'none' ], true ) ) {
            $proration_mode = 'next_period';
        }

        $updated = $this->billing()->change_plan( $subscription_id, $new_plan_id, $proration_mode );

        if ( empty( $updated ) ) {
            $this->send_error( __( 'We could not change this subscription plan right now.', 'subscriptionpro' ), 500, 'plan_change_failed' );
        }

        $this->send_success(
            [
                'message' => sprintf(
                    /* translators: %s: new plan name */
                    __( 'Subscription updated to %s.', 'subscriptionpro' ),
                    (string) ( $new_plan['name'] ?? __( 'the selected plan', 'subscriptionpro' ) )
                ),
            ]
        );
    }

    public function handle_cancel_with_offer(): void {
        if ( ! $this->plugin->settings->get_option( 'subscriber_dashboard_enable_retention_offers', true ) ) {
            $this->send_error( __( 'Save offers are currently disabled in the customer portal.', 'subscriptionpro' ), 403, 'retention_offers_disabled' );
        }

        $user_id         = $this->require_dashboard_user();
        $subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_id'] ) ) : 0;
        $offer           = isset( $_POST['offer'] ) ? sanitize_key( wp_unslash( (string) $_POST['offer'] ) ) : 'cancel';
        $target_plan_id  = isset( $_POST['target_plan_id'] ) ? absint( wp_unslash( (string) $_POST['target_plan_id'] ) ) : 0;
        $subscription    = ( new SubscriptionsTable() )->find( $subscription_id );

        if ( ! $subscription || (int) $subscription['user_id'] !== $user_id ) {
            $this->send_error( __( 'Subscription not found.', 'subscriptionpro' ), 404, 'subscription_not_found' );
        }

        if ( 'pause' === $offer ) {
            if ( ! $this->plugin->settings->get_option( 'subscriber_dashboard_allow_pause_requests', true ) ) {
                $this->send_error( __( 'Pause requests are disabled for this portal.', 'subscriptionpro' ), 403, 'pause_disabled' );
            }

            if ( ! $this->billing()->pause_subscription( $subscription_id, null ) ) {
                $this->send_error( __( 'We could not pause this subscription right now.', 'subscriptionpro' ), 500, 'pause_failed' );
            }

            $this->send_success( [ 'message' => __( 'Subscription paused as a save option.', 'subscriptionpro' ) ] );
        }

        if ( 'downgrade' === $offer ) {
            if ( ! $this->plugin->settings->get_option( 'subscriber_dashboard_allow_plan_changes', true ) ) {
                $this->send_error( __( 'Plan changes are disabled for this portal.', 'subscriptionpro' ), 403, 'plan_change_disabled' );
            }

            $target_plan = ( new PlansTable() )->find( $target_plan_id );

            if ( ! $target_plan || empty( $target_plan['is_active'] ) ) {
                $this->send_error( __( 'Please choose a valid plan for the downgrade offer.', 'subscriptionpro' ), 400, 'invalid_offer_plan' );
            }

            $updated = $this->billing()->change_plan( $subscription_id, $target_plan_id, 'next_period' );

            if ( empty( $updated ) ) {
                $this->send_error( __( 'We could not schedule this downgrade right now.', 'subscriptionpro' ), 500, 'downgrade_failed' );
            }

            $this->send_success(
                [
                    'message' => sprintf(
                        /* translators: %s: plan name */
                        __( 'Your subscription will switch to %s at the next renewal.', 'subscriptionpro' ),
                        (string) ( $target_plan['name'] ?? __( 'the selected plan', 'subscriptionpro' ) )
                    ),
                ]
            );
        }

        if ( ! $this->plugin->settings->get_option( 'subscriber_dashboard_allow_cancel_requests', true ) ) {
            $this->send_error( __( 'Cancellation is disabled for this portal.', 'subscriptionpro' ), 403, 'cancel_disabled' );
        }

        if ( ! $this->billing()->cancel_subscription( $subscription_id, false ) ) {
            $this->send_error( __( 'We could not cancel this subscription right now.', 'subscriptionpro' ), 500, 'cancel_failed' );
        }

        $this->send_success( [ 'message' => __( 'Subscription will cancel at the end of the billing period.', 'subscriptionpro' ) ] );
    }

    public function handle_create_manual_subscription(): void {
        $user_id   = $this->require_dashboard_user();
        $plan_id   = isset( $_POST['plan_id'] ) ? absint( wp_unslash( (string) $_POST['plan_id'] ) ) : 0;
        $plan      = $plan_id > 0 ? ( new PlansTable() )->find( $plan_id ) : null;
        $reference = isset( $_POST['payment_reference'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['payment_reference'] ) ) : '';
        $payer     = isset( $_POST['account_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['account_name'] ) ) : '';
        $note      = isset( $_POST['payment_note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['payment_note'] ) ) : '';

        if ( ! $this->plugin->settings->get_option( 'billing_gateway_manual_enabled', true ) ) {
            $this->send_error( __( 'Manual payment is currently disabled.', 'subscriptionpro' ), 403, 'manual_gateway_disabled' );
        }

        if ( ! $plan || empty( $plan['is_active'] ) ) {
            $this->send_error( __( 'Please choose a valid active plan.', 'subscriptionpro' ), 400, 'invalid_plan' );
        }

        if ( '' === $reference ) {
            $this->send_error( __( 'Please enter your payment reference so the billing team can match your transfer.', 'subscriptionpro' ), 400, 'missing_payment_reference' );
        }

        $module = $this->plugin->modules->get( 'gateway_manual' );

        if ( ! $module instanceof ManualGatewayModule ) {
            $this->send_error( __( 'Manual payment support is not available right now.', 'subscriptionpro' ), 500, 'manual_gateway_unavailable' );
        }

        $subscription = $module->create_manual_subscription(
            $user_id,
            (int) $plan['id'],
            [
                'currency' => (string) ( $plan['currency'] ?? 'USD' ),
                'metadata' => [
                    'manual_payment_reference'    => $reference,
                    'manual_payment_account_name' => $payer,
                    'manual_payment_note'         => $note,
                    'manual_payment_submitted_at' => current_time( 'mysql' ),
                    'manual_payment_source'       => 'subscriber_dashboard',
                ],
            ]
        );

        if ( empty( $subscription['id'] ) ) {
            $this->send_error( __( 'We could not create the manual payment request right now.', 'subscriptionpro' ), 500, 'manual_subscription_failed' );
        }

        $instructions = (string) $this->plugin->settings->get_option( 'manual_payment_instructions_html', '' );

        $this->send_success(
            [
                'message'             => __( 'Manual payment request created. Use the instructions below to complete your transfer.', 'subscriptionpro' ),
                'subscription_id'     => (int) $subscription['id'],
                'instructions_html'   => '' !== $instructions ? wp_kses_post( $instructions ) : '',
            ]
        );
    }

    public function handle_get_invoices(): void {
        $user_id = $this->require_dashboard_user();
        $this->send_success(
            [
                'message' => __( 'Invoices loaded.', 'subscriptionpro' ),
                'html'    => $this->render_invoices_panel( ( new InvoicesTable() )->find_where( [ 'user_id' => $user_id ], 200, 0 ) ),
            ]
        );
    }

    public function handle_get_license_keys(): void {
        $user_id           = $this->require_dashboard_user();
        $licenses          = ( new LicenseKeysTable() )->find_where( [ 'user_id' => $user_id ], 200, 0 );
        $activations_table = new LicenseActivationsTable();
        $activations_index = [];

        foreach ( $licenses as $license ) {
            $license_id                      = (int) ( $license['id'] ?? 0 );
            $activations_index[ $license_id ] = $activations_table->find_where(
                [
                    'license_id' => $license_id,
                ],
                100,
                0
            );
        }

        $this->send_success(
            [
                'message' => __( 'License keys loaded.', 'subscriptionpro' ),
                'html'    => $this->render_license_keys_panel( $licenses, $activations_index ),
            ]
        );
    }

    public function handle_revoke_activation(): void {
        $user_id       = $this->require_dashboard_user();
        $activation_id = isset( $_POST['activation_id'] ) ? absint( wp_unslash( (string) $_POST['activation_id'] ) ) : 0;
        $activations   = new LicenseActivationsTable();
        $activation    = $activations->find( $activation_id );

        if ( ! $activation ) {
            $this->send_error( __( 'Activation not found.', 'subscriptionpro' ), 404, 'activation_not_found' );
        }

        $license = ( new LicenseKeysTable() )->find( (int) ( $activation['license_id'] ?? 0 ) );
        if ( ! $license || (int) $license['user_id'] !== $user_id ) {
            $this->send_error( __( 'You do not have permission to revoke this activation.', 'subscriptionpro' ), 403, 'activation_forbidden' );
        }

        $activations->update(
            $activation_id,
            [
                'is_active'      => 0,
                'deactivated_at' => current_time( 'mysql' ),
            ]
        );

        ( new LicenseKeysTable() )->update(
            (int) $license['id'],
            [
                'activations_used' => max( 0, (int) ( $license['activations_used'] ?? 0 ) - 1 ),
            ]
        );

        $this->send_success( [ 'message' => __( 'Activation revoked successfully.', 'subscriptionpro' ) ] );
    }

    public function handle_get_payment_methods(): void {
        $user_id = $this->require_dashboard_user();
        $methods = ( new PaymentMethodsTable() )->find_where( [ 'user_id' => $user_id ], 100, 0 );

        $this->send_success(
            [
                'message' => __( 'Payment methods loaded.', 'subscriptionpro' ),
                'html'    => $this->render_payment_methods_panel( $methods, $this->get_enabled_gateway_labels() ),
            ]
        );
    }

    public function handle_delete_payment_method(): void {
        $user_id           = $this->require_dashboard_user();
        $payment_method_id = isset( $_POST['payment_method_id'] ) ? absint( wp_unslash( (string) $_POST['payment_method_id'] ) ) : 0;
        $methods           = new PaymentMethodsTable();
        $method            = $methods->find( $payment_method_id );

        if ( ! $method || (int) $method['user_id'] !== $user_id ) {
            $this->send_error( __( 'Payment method not found.', 'subscriptionpro' ), 404, 'payment_method_not_found' );
        }

        try {
            $this->delete_remote_payment_method( $method );
        } catch ( \Throwable $throwable ) {
            $this->send_error( $throwable->getMessage(), 400, 'payment_method_delete_failed' );
        }

        $methods->delete( $payment_method_id );

        $this->send_success( [ 'message' => __( 'Payment method removed.', 'subscriptionpro' ) ] );
    }

    public function handle_set_default_payment_method(): void {
        $user_id           = $this->require_dashboard_user();
        $payment_method_id = isset( $_POST['payment_method_id'] ) ? absint( wp_unslash( (string) $_POST['payment_method_id'] ) ) : 0;
        $methods           = new PaymentMethodsTable();
        $method            = $methods->find( $payment_method_id );

        if ( ! $method || (int) $method['user_id'] !== $user_id ) {
            $this->send_error( __( 'Payment method not found.', 'subscriptionpro' ), 404, 'payment_method_not_found' );
        }

        foreach ( $methods->find_where( [ 'user_id' => $user_id ], 100, 0 ) as $row ) {
            $methods->update( (int) $row['id'], [ 'is_default' => (int) $row['id'] === $payment_method_id ? 1 : 0 ] );
        }

        $this->send_success( [ 'message' => __( 'Default payment method updated.', 'subscriptionpro' ) ] );
    }

    public function handle_save_preferences(): void {
        $user_id = $this->require_dashboard_user();
        $prefs   = [
            'product_updates' => ! empty( $_POST['product_updates'] ),
            'billing_alerts'  => ! empty( $_POST['billing_alerts'] ),
            'marketing'       => ! empty( $_POST['marketing'] ),
        ];

        update_user_meta( $user_id, 'subscriptionpro_email_preferences', wp_json_encode( $prefs ) );

        $this->send_success( [ 'message' => __( 'Preferences saved.', 'subscriptionpro' ) ] );
    }

    public function handle_get_billing_portal(): void {
        $user_id       = $this->require_dashboard_user();
        $subscriptions = $this->get_user_subscriptions( $user_id );
        $active        = $this->find_primary_subscription( $subscriptions );
        $portal_url    = '';
        $tax_profile   = ( new CustomerTaxInfoTable() )->find_by_user_id( $user_id ) ?? [];

        if ( $active ) {
            $metadata   = is_array( $active['metadata'] ?? null ) ? $active['metadata'] : [];
            $portal_url = (string) ( $metadata['billing_portal_url'] ?? '' );
        }

        $this->send_success(
            [
                'message' => __( 'Billing portal details loaded.', 'subscriptionpro' ),
                'html'    => $this->render_billing_portal_panel( is_array( $active ) ? $active : [], $portal_url, $tax_profile, $user_id ),
            ]
        );
    }

    public function handle_save_billing_profile(): void {
        $user_id = $this->require_dashboard_user();
        $table   = new CustomerTaxInfoTable();
        $current = $table->find_by_user_id( $user_id );

        update_user_meta( $user_id, 'subscriptionpro_billing_name', sanitize_text_field( wp_unslash( (string) ( $_POST['billing_name'] ?? '' ) ) ) );
        update_user_meta( $user_id, 'subscriptionpro_billing_email', sanitize_email( wp_unslash( (string) ( $_POST['billing_email'] ?? '' ) ) ) );
        update_user_meta( $user_id, 'subscriptionpro_billing_phone', sanitize_text_field( wp_unslash( (string) ( $_POST['billing_phone'] ?? '' ) ) ) );

        $payload = [
            'user_id'         => $user_id,
            'country_code'    => sanitize_text_field( wp_unslash( (string) ( $_POST['country_code'] ?? '' ) ) ),
            'state_code'      => sanitize_text_field( wp_unslash( (string) ( $_POST['state_code'] ?? '' ) ) ),
            'city'            => sanitize_text_field( wp_unslash( (string) ( $_POST['city'] ?? '' ) ) ),
            'postal_code'     => sanitize_text_field( wp_unslash( (string) ( $_POST['postal_code'] ?? '' ) ) ),
            'company_name'    => sanitize_text_field( wp_unslash( (string) ( $_POST['company_name'] ?? '' ) ) ),
            'tax_id'          => sanitize_text_field( wp_unslash( (string) ( $_POST['tax_id'] ?? '' ) ) ),
            'tax_id_verified' => ! empty( $_POST['tax_id_verified'] ) ? 1 : 0,
            'is_business'     => ! empty( $_POST['is_business'] ) ? 1 : 0,
            'metadata'        => [
                'source'        => 'subscriber_dashboard',
                'billing_phone' => sanitize_text_field( wp_unslash( (string) ( $_POST['billing_phone'] ?? '' ) ) ),
            ],
            'updated_at'      => current_time( 'mysql' ),
        ];

        if ( $current ) {
            $table->update( (int) $current['id'], $payload );
        } else {
            $table->insert( $payload );
        }

        $this->send_success( [ 'message' => __( 'Billing profile saved.', 'subscriptionpro' ) ] );
    }

    public function handle_get_profile(): void {
        $user_id = $this->require_dashboard_user();
        $user    = get_userdata( $user_id );
        $prefs   = json_decode( (string) get_user_meta( $user_id, 'subscriptionpro_email_preferences', true ), true );
        $prefs   = is_array( $prefs ) ? $prefs : [];

        $this->send_success(
            [
                'message' => __( 'Profile loaded.', 'subscriptionpro' ),
                'html'    => $this->render_profile_panel( $user, $prefs ),
            ]
        );
    }

    private function require_dashboard_user(): int {
        if ( ! $this->plugin->settings->get_option( 'subscriber_dashboard_enabled', true ) ) {
            $this->send_error( __( 'The subscriber portal is currently disabled by the site administrator.', 'subscriptionpro' ), 403, 'portal_disabled' );
        }

        $this->verify_cap( 'read' );

        $user_id = get_current_user_id();
        if ( $user_id <= 0 ) {
            $this->send_error( __( 'Please sign in to access your account dashboard.', 'subscriptionpro' ), 403, 'not_logged_in' );
        }

        return $user_id;
    }

    private function delete_remote_payment_method( array $method ): void {
        $gateway = sanitize_key( (string) ( $method['gateway'] ?? '' ) );

        if ( in_array( $gateway, [ '', 'manual', 'bank_transfer' ], true ) ) {
            return;
        }

        $handled = apply_filters( 'subscriptionpro/billing/delete_payment_method_remote', null, $method, $this->plugin );

        if ( true === $handled ) {
            return;
        }

        if ( is_wp_error( $handled ) ) {
            throw new \RuntimeException( $handled->get_error_message() );
        }

        if ( 'stripe' === $gateway ) {
            $payment_method_id = (string) ( $method['gateway_payment_method_id'] ?? '' );

            if ( '' === $payment_method_id ) {
                throw new \RuntimeException( __( 'Stripe payment method reference is missing.', 'subscriptionpro' ) );
            }

            ( new StripeGatewayClient( $this->plugin ) )->detach_payment_method( $payment_method_id );
        }
    }

    private function billing(): BillingEngine {
        if ( null === $this->billing_engine ) {
            $this->billing_engine = new BillingEngine( $this->plugin );
        }

        return $this->billing_engine;
    }

    private function get_user_subscriptions( int $user_id ): array {
        $subscriptions = $this->billing()->get_user_subscriptions( $user_id, 'all' );
        $plans_table   = new PlansTable();

        foreach ( $subscriptions as &$subscription ) {
            $subscription['plan'] = $plans_table->find( (int) ( $subscription['plan_id'] ?? 0 ) );
        }

        unset( $subscription );

        return $subscriptions;
    }

    private function find_primary_subscription( array $subscriptions ): ?array {
        foreach ( $subscriptions as $subscription ) {
            if ( in_array( (string) ( $subscription['status'] ?? '' ), [ 'active', 'trialing', 'past_due', 'paused' ], true ) ) {
                return $subscription;
            }
        }

        return $subscriptions[0] ?? null;
    }

    private function find_latest_paid_invoice( array $invoices ): ?array {
        foreach ( $invoices as $invoice ) {
            if ( 'paid' === (string) ( $invoice['status'] ?? '' ) ) {
                return $invoice;
            }
        }

        return $invoices[0] ?? null;
    }

    private function count_active_activations( array $licenses ): int {
        $activations = new LicenseActivationsTable();
        $count       = 0;

        foreach ( $licenses as $license ) {
            $count += $activations->count(
                [
                    'license_id' => (int) $license['id'],
                    'is_active'  => 1,
                ]
            );
        }

        return $count;
    }

    private function format_default_payment_method( array $methods, array $gateway_labels = [] ): string {
        foreach ( $methods as $method ) {
            if ( ! empty( $method['is_default'] ) ) {
                return $this->format_payment_method_label( $method );
            }
        }

        if ( ! empty( $methods ) ) {
            return $this->format_payment_method_label( $methods[0] );
        }

        if ( ! empty( $gateway_labels ) ) {
            return __( 'Gateway available', 'subscriptionpro' );
        }

        return __( 'None saved', 'subscriptionpro' );
    }

    private function get_enabled_gateway_labels(): array {
        $billing = (array) $this->plugin->settings->get_module_settings( 'billing' );
        $map     = [
            'billing_gateway_stripe_enabled'     => __( 'Stripe', 'subscriptionpro' ),
            'billing_gateway_paypal_enabled'     => __( 'PayPal', 'subscriptionpro' ),
            'billing_gateway_paddle_enabled'     => __( 'Paddle', 'subscriptionpro' ),
            'billing_gateway_razorpay_enabled'   => __( 'Razorpay', 'subscriptionpro' ),
            'billing_gateway_mollie_enabled'     => __( 'Mollie', 'subscriptionpro' ),
            'billing_gateway_adyen_enabled'      => __( 'Adyen', 'subscriptionpro' ),
            'billing_gateway_alipay_enabled'     => __( 'Alipay', 'subscriptionpro' ),
            'billing_gateway_amazon_pay_enabled' => __( 'Amazon Pay', 'subscriptionpro' ),
            'billing_gateway_square_enabled'     => __( 'Square', 'subscriptionpro' ),
            'billing_gateway_manual_enabled'     => __( 'Manual / Offline', 'subscriptionpro' ),
        ];

        $labels = [];

        foreach ( $map as $key => $label ) {
            if ( ! empty( $billing[ $key ] ) ) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    private function format_enabled_gateway_meta( array $gateway_labels ): string {
        if ( empty( $gateway_labels ) ) {
            return __( 'No payment gateway is currently enabled.', 'subscriptionpro' );
        }

        if ( 1 === count( $gateway_labels ) ) {
            return sprintf( __( 'Available checkout gateway: %s.', 'subscriptionpro' ), $gateway_labels[0] );
        }

        return sprintf( __( 'Available checkout gateways: %s.', 'subscriptionpro' ), implode( ', ', $gateway_labels ) );
    }

    private function format_payment_method_label( array $method ): string {
        $brand = (string) ( $method['brand'] ?: $method['gateway'] ?: __( 'Card', 'subscriptionpro' ) );
        $last4 = (string) ( $method['last4'] ?? '' );

        return '' !== $last4
            ? sprintf( __( '%1$s ending in %2$s', 'subscriptionpro' ), ucfirst( $brand ), $last4 )
            : ucfirst( $brand );
    }

    private function format_status_label( string $status ): string {
        switch ( $status ) {
            case 'active':
                return __( 'Active', 'subscriptionpro' );
            case 'trialing':
                return __( 'Trialing', 'subscriptionpro' );
            case 'past_due':
                return __( 'Past due', 'subscriptionpro' );
            case 'paused':
                return __( 'Paused', 'subscriptionpro' );
            case 'cancelled':
                return __( 'Cancelled', 'subscriptionpro' );
            default:
                return ucfirst( $status );
        }
    }

    private function format_datetime_label( string $date ): string {
        if ( '' === $date ) {
            return __( 'Not available', 'subscriptionpro' );
        }

        $timestamp = strtotime( $date );

        return $timestamp ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) : $date;
    }

    private function mask_license_key( string $license_key ): string {
        $length = strlen( $license_key );

        if ( $length <= 8 ) {
            return str_repeat( '•', $length );
        }

        return substr( $license_key, 0, 4 ) . str_repeat( '•', max( 0, $length - 8 ) ) . substr( $license_key, -4 );
    }

    private function render_overview_panel( array $cards, array $usage_summary, array $usage_insights = [] ): string {
        $show_usage_summary = (bool) $this->plugin->settings->get_option( 'subscriber_dashboard_show_usage_summary', true );

        ob_start();
        ?>
        <div class="subscriptionpro-dashboard-panel-grid subscriptionpro-dashboard-panel-grid--overview">
            <?php foreach ( $cards as $card ) : ?>
                <article class="subscriptionpro-dashboard-panel-card <?php echo esc_attr( (string) ( $card['class'] ?? 'is-neutral' ) ); ?>">
                    <span class="subscriptionpro-dashboard-panel-card__title"><?php echo esc_html( (string) $card['title'] ); ?></span>
                    <strong class="subscriptionpro-dashboard-panel-card__value"><?php echo esc_html( is_scalar( $card['value'] ) ? (string) $card['value'] : '' ); ?></strong>
                    <span class="subscriptionpro-dashboard-panel-card__meta"><?php echo esc_html( (string) ( $card['meta'] ?? '' ) ); ?></span>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ( $show_usage_summary ) : ?>
            <div class="subscriptionpro-dashboard-detail-card">
                <h4><?php esc_html_e( 'Usage Summary', 'subscriptionpro' ); ?></h4>
                <ul class="subscriptionpro-dashboard-kv-list">
                    <?php foreach ( $usage_summary as $item ) : ?>
                        <li><span><?php echo esc_html( (string) $item['label'] ); ?></span><strong><?php echo esc_html( (string) $item['value'] ); ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <?php if ( ! empty( $usage_insights ) ) : ?>
            <div class="subscriptionpro-dashboard-detail-card">
                <h4><?php esc_html_e( 'Metered Usage', 'subscriptionpro' ); ?></h4>
                <ul class="subscriptionpro-dashboard-kv-list">
                    <?php foreach ( $usage_insights as $insight ) : ?>
                        <li>
                            <span><?php echo esc_html( (string) $insight['label'] ); ?></span>
                            <strong class="subscriptionpro-status-badge subscriptionpro-status-badge--<?php echo esc_attr( sanitize_html_class( (string) $insight['badge'] ) ); ?>">
                                <?php echo esc_html( (string) $insight['value'] ); ?>
                            </strong>
                        </li>
                        <li>
                            <span><?php esc_html_e( 'Status', 'subscriptionpro' ); ?></span>
                            <strong><?php echo esc_html( (string) $insight['description'] ); ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <?php
        return (string) ob_get_clean();
    }

    private function build_usage_insights( array $subscription ): array {
        $subscription_id = (int) ( $subscription['id'] ?? 0 );
        $plan_id         = (int) ( $subscription['plan_id'] ?? 0 );

        if ( $subscription_id <= 0 || $plan_id <= 0 ) {
            return [];
        }

        $limits   = ( new UsageLimitsTable() )->find_where( [ 'plan_id' => $plan_id ], 100, 0 );
        $recorder = new UsageRecorder( $this->plugin );
        $insights = [];

        foreach ( $limits as $limit ) {
            $metric_key = sanitize_key( (string) ( $limit['metric_key'] ?? '' ) );

            if ( '' === $metric_key ) {
                continue;
            }

            $current_usage = $recorder->get_current_usage( $subscription_id, $metric_key );
            $included      = max( 0, (int) ( $limit['included_quantity'] ?? 0 ) );
            $soft_limit    = max( 0, (int) ( $limit['soft_limit'] ?? 0 ) );
            $hard_limit    = max( 0, (int) ( $limit['hard_limit'] ?? 0 ) );
            $status        = 'ok';
            $description   = sprintf(
                /* translators: 1: used quantity, 2: included quantity */
                __( '%1$d used of %2$d included', 'subscriptionpro' ),
                $current_usage,
                $included
            );

            if ( $hard_limit > 0 && $current_usage >= $hard_limit ) {
                $status      = 'hard_limit';
                $description = sprintf(
                    /* translators: 1: current usage, 2: hard limit */
                    __( 'Hard limit reached: %1$d of %2$d', 'subscriptionpro' ),
                    $current_usage,
                    $hard_limit
                );
            } elseif ( $soft_limit > 0 && $current_usage >= $soft_limit ) {
                $status      = 'soft_limit';
                $description = sprintf(
                    /* translators: 1: current usage, 2: soft limit */
                    __( 'Approaching limit: %1$d of %2$d', 'subscriptionpro' ),
                    $current_usage,
                    $soft_limit
                );
            }

            $insights[] = [
                'label'       => ucwords( str_replace( '_', ' ', $metric_key ) ),
                'value'       => $description,
                'description' => ucfirst( str_replace( '_', ' ', $status ) ),
                'state'       => $status,
                'badge'       => $this->map_usage_badge_class( $status ),
            ];
        }

        return $insights;
    }

    private function map_usage_badge_class( string $status ): string {
        switch ( $status ) {
            case 'hard_limit':
                return 'danger';

            case 'soft_limit':
                return 'warning';

            default:
                return 'success';
        }
    }

    private function render_subscriptions_panel( array $subscriptions ): string {
        $allow_pause          = (bool) $this->plugin->settings->get_option( 'subscriber_dashboard_allow_pause_requests', true );
        $allow_cancel         = (bool) $this->plugin->settings->get_option( 'subscriber_dashboard_allow_cancel_requests', true );
        $allow_plan_changes   = (bool) $this->plugin->settings->get_option( 'subscriber_dashboard_allow_plan_changes', true );
        $retention_offers     = (bool) $this->plugin->settings->get_option( 'subscriber_dashboard_enable_retention_offers', true );
        $primary_subscription = $this->find_primary_subscription( $subscriptions );
        $show_catalog         = ! $primary_subscription || ! in_array( (string) ( $primary_subscription['status'] ?? '' ), [ 'active', 'trialing', 'past_due', 'paused' ], true );
        $catalog_plans        = $show_catalog ? $this->get_catalog_plans() : [];
        $enabled_gateways     = $show_catalog ? $this->get_enabled_checkout_gateways() : [];
        $manual_instructions  = (string) $this->plugin->settings->get_option( 'manual_payment_instructions_html', '' );

        ob_start();
        ?>
        <div class="subscriptionpro-dashboard-stack">
            <?php if ( $show_catalog ) : ?>
                <?php if ( empty( $catalog_plans ) ) : ?>
                    <div class="subscriptionpro-dashboard-empty">
                        <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
                        <?php esc_html_e( 'No subscription plans are available for self-service signup yet. Please contact the billing team for assistance.', 'subscriptionpro' ); ?>
                    </div>
                <?php else : ?>
                    <article class="subscriptionpro-dashboard-detail-card subscriptionpro-dashboard-detail-card--catalog">
                        <div class="subscriptionpro-dashboard-detail-card__header">
                            <div>
                                <h4><?php esc_html_e( 'Start a Subscription', 'subscriptionpro' ); ?></h4>
                                <p><?php esc_html_e( 'Choose a plan and your preferred payment option to start a new subscription from your account dashboard.', 'subscriptionpro' ); ?></p>
                            </div>
                        </div>
                        <div class="subscriptionpro-dashboard-plan-catalog">
                            <?php foreach ( $catalog_plans as $plan ) : ?>
                                <?php
                                $features = $this->get_plan_features( $plan );
                                $plan_id  = (int) ( $plan['id'] ?? 0 );
                                ?>
                                <article class="subscriptionpro-dashboard-plan-card">
                                    <div class="subscriptionpro-dashboard-plan-card__header">
                                        <div>
                                            <h5><?php echo esc_html( (string) ( $plan['name'] ?? __( 'Plan', 'subscriptionpro' ) ) ); ?></h5>
                                            <p><?php echo esc_html( $this->format_plan_price_line( $plan ) ); ?></p>
                                        </div>
                                        <?php if ( ! empty( $plan['trial_days'] ) ) : ?>
                                            <span class="subscriptionpro-status-badge subscriptionpro-status-badge--trialing">
                                                <?php
                                                echo esc_html(
                                                    sprintf(
                                                        /* translators: %d: number of trial days */
                                                        __( '%d day trial', 'subscriptionpro' ),
                                                        (int) $plan['trial_days']
                                                    )
                                                );
                                                ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ( ! empty( $plan['description'] ) ) : ?>
                                        <p class="subscriptionpro-dashboard-plan-card__description"><?php echo esc_html( wp_strip_all_tags( (string) $plan['description'] ) ); ?></p>
                                    <?php endif; ?>
                                    <?php if ( ! empty( $features ) ) : ?>
                                        <ul class="subscriptionpro-dashboard-plan-card__features">
                                            <?php foreach ( $features as $feature ) : ?>
                                                <li><i class="fa-solid fa-check" aria-hidden="true"></i><span><?php echo esc_html( $feature ); ?></span></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                    <div class="subscriptionpro-dashboard-inline-actions subscriptionpro-dashboard-inline-actions--catalog">
                                        <?php foreach ( $enabled_gateways as $gateway ) : ?>
                                            <?php if ( 'manual' === $gateway['id'] ) : ?>
                                                <button
                                                    type="button"
                                                    class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--secondary"
                                                    data-action="toggle-manual-payment"
                                                    data-plan-id="<?php echo esc_attr( (string) $plan_id ); ?>"
                                                >
                                                    <i class="<?php echo esc_attr( (string) $gateway['icon'] ); ?>" aria-hidden="true"></i>
                                                    <span><?php echo esc_html( (string) $gateway['label'] ); ?></span>
                                                </button>
                                            <?php else : ?>
                                                <button
                                                    type="button"
                                                    class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--primary"
                                                    data-action="start-checkout"
                                                    data-plan-id="<?php echo esc_attr( (string) $plan_id ); ?>"
                                                    data-gateway="<?php echo esc_attr( (string) $gateway['id'] ); ?>"
                                                >
                                                    <i class="<?php echo esc_attr( (string) $gateway['icon'] ); ?>" aria-hidden="true"></i>
                                                    <span><?php echo esc_html( (string) $gateway['label'] ); ?></span>
                                                </button>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if ( isset( $enabled_gateways['manual'] ) ) : ?>
                                        <form class="subscriptionpro-dashboard-manual-payment-form" data-action="manual-payment-form" data-plan-id="<?php echo esc_attr( (string) $plan_id ); ?>" hidden>
                                            <div class="subscriptionpro-dashboard-form-grid subscriptionpro-dashboard-form-grid--compact">
                                                <label>
                                                    <span><?php esc_html_e( 'Account Name', 'subscriptionpro' ); ?></span>
                                                    <input type="text" name="account_name" autocomplete="name" />
                                                </label>
                                                <label>
                                                    <span><?php esc_html_e( 'Payment Reference', 'subscriptionpro' ); ?></span>
                                                    <input type="text" name="payment_reference" required />
                                                    <small><?php esc_html_e( 'Enter the bank transfer reference, UTR, or payment confirmation number.', 'subscriptionpro' ); ?></small>
                                                </label>
                                            </div>
                                            <div class="subscriptionpro-dashboard-form-grid subscriptionpro-dashboard-form-grid--compact">
                                                <label>
                                                    <span><?php esc_html_e( 'Payment Note', 'subscriptionpro' ); ?></span>
                                                    <textarea name="payment_note" rows="3" placeholder="<?php esc_attr_e( 'Optional note for the billing team.', 'subscriptionpro' ); ?>"></textarea>
                                                </label>
                                            </div>
                                            <?php if ( '' !== $manual_instructions ) : ?>
                                                <div class="subscriptionpro-dashboard-note subscriptionpro-dashboard-note--rich"><?php echo wp_kses_post( $manual_instructions ); ?></div>
                                            <?php endif; ?>
                                            <div class="subscriptionpro-dashboard-inline-actions">
                                                <button type="submit" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--primary">
                                                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                                                    <span><?php esc_html_e( 'Submit Manual Payment', 'subscriptionpro' ); ?></span>
                                                </button>
                                            </div>
                                        </form>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </article>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ( empty( $subscriptions ) ) : ?>
                <?php if ( ! $show_catalog ) : ?>
                    <div class="subscriptionpro-dashboard-empty"><?php esc_html_e( 'You do not have any subscriptions yet.', 'subscriptionpro' ); ?></div>
                <?php endif; ?>
            <?php else : ?>
                <?php foreach ( $subscriptions as $subscription ) : ?>
                    <?php
                    $current_plan      = is_array( $subscription['plan'] ?? null ) ? $subscription['plan'] : null;
                    $alternative_plans = $this->get_available_plan_options( (int) ( $subscription['plan_id'] ?? 0 ) );
                    $downgrade_plans   = $this->get_lower_priced_plan_options( $current_plan );
                    $current_status    = (string) ( $subscription['status'] ?? '' );
                    $metadata          = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
                    ?>
                    <article class="subscriptionpro-dashboard-detail-card">
                        <div class="subscriptionpro-dashboard-detail-card__header">
                            <div>
                                <h4><?php echo esc_html( (string) ( $subscription['plan']['name'] ?? __( 'Subscription', 'subscriptionpro' ) ) ); ?></h4>
                                <p><?php echo esc_html( $this->format_subscription_price_line( $subscription, $current_plan ) ); ?></p>
                            </div>
                            <span class="subscriptionpro-status-badge subscriptionpro-status-badge--<?php echo esc_attr( sanitize_html_class( (string) ( $subscription['status'] ?? 'inactive' ) ) ); ?>"><?php echo esc_html( $this->format_status_label( (string) ( $subscription['status'] ?? 'inactive' ) ) ); ?></span>
                        </div>
                        <ul class="subscriptionpro-dashboard-kv-list">
                            <li><span><?php esc_html_e( 'Gateway', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( ucfirst( (string) ( $subscription['gateway'] ?? 'manual' ) ) ); ?></strong></li>
                            <li><span><?php esc_html_e( 'Current period ends', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( $this->format_datetime_label( (string) ( $subscription['current_period_end'] ?? '' ) ) ); ?></strong></li>
                            <li><span><?php esc_html_e( 'Created', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( $this->format_datetime_label( (string) ( $subscription['created_at'] ?? '' ) ) ); ?></strong></li>
                        </ul>
                        <?php if ( 'incomplete' === $current_status && 'bank_transfer' === (string) ( $subscription['gateway'] ?? '' ) ) : ?>
                            <div class="subscriptionpro-dashboard-note subscriptionpro-dashboard-note--rich">
                                <strong><?php esc_html_e( 'Manual payment pending', 'subscriptionpro' ); ?></strong>
                                <?php if ( ! empty( $metadata['manual_payment_reference'] ) ) : ?>
                                    <p>
                                        <?php
                                        echo esc_html(
                                            sprintf(
                                                /* translators: %s: manual payment reference */
                                                __( 'Submitted reference: %s', 'subscriptionpro' ),
                                                (string) $metadata['manual_payment_reference']
                                            )
                                        );
                                        ?>
                                    </p>
                                <?php endif; ?>
                                <?php if ( ! empty( $metadata['manual_payment_submitted_at'] ) ) : ?>
                                    <p>
                                        <?php
                                        echo esc_html(
                                            sprintf(
                                                /* translators: %s: submitted date */
                                                __( 'Submitted on %s', 'subscriptionpro' ),
                                                $this->format_datetime_label( (string) $metadata['manual_payment_submitted_at'] )
                                            )
                                        );
                                        ?>
                                    </p>
                                <?php endif; ?>
                                <?php if ( '' !== $manual_instructions ) : ?>
                                    <div class="subscriptionpro-dashboard-note__body"><?php echo wp_kses_post( $manual_instructions ); ?></div>
                                <?php else : ?>
                                    <p><?php esc_html_e( 'Our billing team will review your manual payment and activate the subscription once the transfer is confirmed.', 'subscriptionpro' ); ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ( $allow_plan_changes && ! empty( $alternative_plans ) && in_array( $current_status, [ 'active', 'trialing', 'past_due' ], true ) ) : ?>
                            <div class="subscriptionpro-dashboard-plan-switcher">
                                <h5><?php esc_html_e( 'Switch Plan', 'subscriptionpro' ); ?></h5>
                                <p><?php esc_html_e( 'Move this subscription to another available plan now or schedule the change for the next renewal.', 'subscriptionpro' ); ?></p>
                                <div class="subscriptionpro-dashboard-form-grid subscriptionpro-dashboard-form-grid--compact">
                                    <label>
                                        <span><?php esc_html_e( 'Choose Plan', 'subscriptionpro' ); ?></span>
                                        <select data-plan-select="<?php echo esc_attr( (string) $subscription['id'] ); ?>">
                                            <option value=""><?php esc_html_e( 'Select a plan', 'subscriptionpro' ); ?></option>
                                            <?php foreach ( $alternative_plans as $plan_option ) : ?>
                                                <option value="<?php echo esc_attr( (string) $plan_option['id'] ); ?>"><?php echo esc_html( $plan_option['label'] ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label>
                                        <span><?php esc_html_e( 'When should it change?', 'subscriptionpro' ); ?></span>
                                        <select data-proration-mode="<?php echo esc_attr( (string) $subscription['id'] ); ?>">
                                            <option value="next_period"><?php esc_html_e( 'At next renewal', 'subscriptionpro' ); ?></option>
                                            <option value="immediate"><?php esc_html_e( 'Immediately with proration', 'subscriptionpro' ); ?></option>
                                            <option value="none"><?php esc_html_e( 'Immediately without proration', 'subscriptionpro' ); ?></option>
                                        </select>
                                    </label>
                                </div>
                                <div class="subscriptionpro-dashboard-inline-actions">
                                    <button type="button" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--secondary" data-action="change-plan" data-subscription-id="<?php echo esc_attr( (string) $subscription['id'] ); ?>">
                                        <i class="fa-solid fa-shuffle" aria-hidden="true"></i>
                                        <span><?php esc_html_e( 'Apply Plan Change', 'subscriptionpro' ); ?></span>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                        <div class="subscriptionpro-dashboard-inline-actions">
                            <?php if ( in_array( $current_status, [ 'active', 'trialing', 'past_due' ], true ) ) : ?>
                                <?php if ( $allow_pause ) : ?>
                                    <button type="button" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--secondary" data-action="pause-subscription" data-subscription-id="<?php echo esc_attr( (string) $subscription['id'] ); ?>"><i class="fa-solid fa-pause" aria-hidden="true"></i><span><?php esc_html_e( 'Pause', 'subscriptionpro' ); ?></span></button>
                                <?php endif; ?>
                                <?php if ( $allow_cancel ) : ?>
                                    <button type="button" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--danger" data-action="cancel-subscription" data-subscription-id="<?php echo esc_attr( (string) $subscription['id'] ); ?>"><i class="fa-solid fa-ban" aria-hidden="true"></i><span><?php esc_html_e( 'Cancel', 'subscriptionpro' ); ?></span></button>
                                <?php endif; ?>
                                <?php if ( ! $allow_pause && ! $allow_cancel ) : ?>
                                    <span class="subscriptionpro-dashboard-note"><?php esc_html_e( 'Customer self-service actions are disabled for this portal.', 'subscriptionpro' ); ?></span>
                                <?php endif; ?>
                            <?php elseif ( 'paused' === $current_status ) : ?>
                                <span class="subscriptionpro-dashboard-note"><?php esc_html_e( 'This subscription is paused. You can resume it whenever you are ready.', 'subscriptionpro' ); ?></span>
                                <button type="button" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--primary" data-action="resume-subscription" data-subscription-id="<?php echo esc_attr( (string) $subscription['id'] ); ?>"><i class="fa-solid fa-play" aria-hidden="true"></i><span><?php esc_html_e( 'Resume', 'subscriptionpro' ); ?></span></button>
                            <?php endif; ?>
                        </div>
                        <?php if ( $retention_offers && $allow_cancel && in_array( $current_status, [ 'active', 'trialing', 'past_due' ], true ) ) : ?>
                            <div class="subscriptionpro-dashboard-save-offers">
                                <h5><?php esc_html_e( 'Before You Cancel', 'subscriptionpro' ); ?></h5>
                                <p><?php esc_html_e( 'You can keep your account active by pausing billing for now or moving to a lower-priced plan instead of cancelling outright.', 'subscriptionpro' ); ?></p>
                                <div class="subscriptionpro-dashboard-inline-actions">
                                    <?php if ( $allow_pause ) : ?>
                                        <button type="button" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--secondary" data-action="cancel-with-offer" data-offer="pause" data-subscription-id="<?php echo esc_attr( (string) $subscription['id'] ); ?>">
                                            <i class="fa-solid fa-circle-pause" aria-hidden="true"></i>
                                            <span><?php esc_html_e( 'Pause Instead', 'subscriptionpro' ); ?></span>
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--danger" data-action="cancel-with-offer" data-offer="cancel" data-subscription-id="<?php echo esc_attr( (string) $subscription['id'] ); ?>">
                                        <i class="fa-solid fa-ban" aria-hidden="true"></i>
                                        <span><?php esc_html_e( 'Continue Cancellation', 'subscriptionpro' ); ?></span>
                                    </button>
                                </div>
                                <?php if ( ! empty( $downgrade_plans ) ) : ?>
                                    <div class="subscriptionpro-dashboard-form-grid subscriptionpro-dashboard-form-grid--compact">
                                        <label>
                                            <span><?php esc_html_e( 'Lower-Cost Plan', 'subscriptionpro' ); ?></span>
                                            <select data-retention-plan="<?php echo esc_attr( (string) $subscription['id'] ); ?>">
                                                <option value=""><?php esc_html_e( 'Choose a lower-priced plan', 'subscriptionpro' ); ?></option>
                                                <?php foreach ( $downgrade_plans as $plan_option ) : ?>
                                                    <option value="<?php echo esc_attr( (string) $plan_option['id'] ); ?>"><?php echo esc_html( $plan_option['label'] ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                    </div>
                                    <div class="subscriptionpro-dashboard-inline-actions">
                                        <button type="button" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--secondary" data-action="cancel-with-offer" data-offer="downgrade" data-subscription-id="<?php echo esc_attr( (string) $subscription['id'] ); ?>">
                                            <i class="fa-solid fa-arrow-down-wide-short" aria-hidden="true"></i>
                                            <span><?php esc_html_e( 'Downgrade At Renewal', 'subscriptionpro' ); ?></span>
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    private function get_catalog_plans(): array {
        return ( new PlansTable() )->find_where( [ 'is_active' => 1 ], 50, 0 );
    }

    private function get_enabled_checkout_gateways(): array {
        $gateways = [];

        if ( $this->plugin->settings->get_option( 'billing_gateway_stripe_enabled', false ) ) {
            $gateways['stripe'] = [
                'id'    => 'stripe',
                'label' => __( 'Pay with Stripe', 'subscriptionpro' ),
                'icon'  => 'fa-brands fa-stripe',
            ];
        }

        if ( $this->plugin->settings->get_option( 'billing_gateway_paypal_enabled', false ) ) {
            $gateways['paypal'] = [
                'id'    => 'paypal',
                'label' => __( 'Pay with PayPal', 'subscriptionpro' ),
                'icon'  => 'fa-brands fa-paypal',
            ];
        }

        if ( $this->plugin->settings->get_option( 'billing_gateway_paddle_enabled', false ) ) {
            $gateways['paddle'] = [
                'id'    => 'paddle',
                'label' => __( 'Checkout with Paddle', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-credit-card',
            ];
        }

        if ( $this->plugin->settings->get_option( 'billing_gateway_razorpay_enabled', false ) ) {
            $gateways['razorpay'] = [
                'id'    => 'razorpay',
                'label' => __( 'Pay with Razorpay', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-bolt',
            ];
        }

        if ( $this->plugin->settings->get_option( 'billing_gateway_manual_enabled', true ) ) {
            $gateways['manual'] = [
                'id'    => 'manual',
                'label' => __( 'Pay Offline / Bank Transfer', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-building-columns',
            ];
        }

        return $gateways;
    }

    private function get_plan_features( array $plan ): array {
        $metadata = is_array( $plan['metadata'] ?? null ) ? $plan['metadata'] : [];
        $features = $metadata['features'] ?? [];

        if ( is_string( $features ) ) {
            $features = preg_split( '/\r\n|\r|\n/', $features ) ?: [];
        }

        if ( ! is_array( $features ) ) {
            return [];
        }

        $features = array_filter(
            array_map(
                static fn( $feature ): string => trim( wp_strip_all_tags( (string) $feature ) ),
                $features
            ),
            static fn( string $feature ): bool => '' !== $feature
        );

        return array_values( $features );
    }

    private function format_plan_price_line( array $plan ): string {
        $amount   = (float) ( $plan['price'] ?? 0 );
        $currency = strtoupper( (string) ( $plan['currency'] ?? 'USD' ) );
        $interval = $this->format_interval_label(
            (string) ( $plan['billing_interval'] ?? 'month' ),
            (int) ( $plan['billing_interval_count'] ?? 1 )
        );

        return sprintf(
            /* translators: 1: currency code, 2: amount, 3: billing interval */
            __( '%1$s %2$s / %3$s', 'subscriptionpro' ),
            $currency,
            number_format_i18n( $amount, 2 ),
            $interval
        );
    }

    private function format_subscription_price_line( array $subscription, ?array $plan ): string {
        $amount = isset( $subscription['amount'] ) ? (float) $subscription['amount'] : (float) ( $plan['price'] ?? 0 );
        $currency = strtoupper( (string) ( $subscription['currency'] ?? $plan['currency'] ?? 'USD' ) );
        $interval = $this->format_interval_label(
            (string) ( $plan['billing_interval'] ?? 'month' ),
            (int) ( $plan['billing_interval_count'] ?? 1 )
        );

        return sprintf(
            /* translators: 1: currency code, 2: amount, 3: billing interval */
            __( '%1$s %2$s / %3$s', 'subscriptionpro' ),
            $currency,
            number_format_i18n( $amount, 2 ),
            $interval
        );
    }

    private function format_interval_label( string $interval, int $count = 1 ): string {
        $count    = max( 1, $count );
        $interval = strtolower( $interval );

        if ( 1 === $count ) {
            switch ( $interval ) {
                case 'day':
                case 'daily':
                    return __( 'day', 'subscriptionpro' );
                case 'week':
                case 'weekly':
                    return __( 'week', 'subscriptionpro' );
                case 'year':
                case 'yearly':
                case 'annual':
                    return __( 'year', 'subscriptionpro' );
                default:
                    return __( 'month', 'subscriptionpro' );
            }
        }

        switch ( $interval ) {
            case 'day':
            case 'daily':
                return sprintf( __( '%d days', 'subscriptionpro' ), $count );
            case 'week':
            case 'weekly':
                return sprintf( __( '%d weeks', 'subscriptionpro' ), $count );
            case 'year':
            case 'yearly':
            case 'annual':
                return sprintf( __( '%d years', 'subscriptionpro' ), $count );
            default:
                return sprintf( __( '%d months', 'subscriptionpro' ), $count );
        }
    }

    private function render_invoices_panel( array $invoices ): string {
        ob_start();
        ?>
        <div class="subscriptionpro-dashboard-table-wrap">
            <?php if ( empty( $invoices ) ) : ?>
                <div class="subscriptionpro-dashboard-empty"><?php esc_html_e( 'No invoices are available for this account yet.', 'subscriptionpro' ); ?></div>
            <?php else : ?>
                <table class="subscriptionpro-dashboard-table">
                    <thead><tr><th><?php esc_html_e( 'Invoice', 'subscriptionpro' ); ?></th><th><?php esc_html_e( 'Status', 'subscriptionpro' ); ?></th><th><?php esc_html_e( 'Total', 'subscriptionpro' ); ?></th><th><?php esc_html_e( 'Date', 'subscriptionpro' ); ?></th><th><?php esc_html_e( 'Download', 'subscriptionpro' ); ?></th></tr></thead>
                    <tbody>
                    <?php foreach ( $invoices as $invoice ) : ?>
                        <tr>
                            <td><?php echo esc_html( (string) ( $invoice['invoice_number'] ?: '#' . $invoice['id'] ) ); ?></td>
                            <td><span class="subscriptionpro-status-badge subscriptionpro-status-badge--<?php echo esc_attr( sanitize_html_class( (string) ( $invoice['status'] ?? 'draft' ) ) ); ?>"><?php echo esc_html( ucfirst( (string) ( $invoice['status'] ?? 'draft' ) ) ); ?></span></td>
                            <td><?php echo esc_html( sprintf( '%s %s', strtoupper( (string) ( $invoice['currency'] ?? 'USD' ) ), number_format_i18n( (float) ( $invoice['total'] ?? 0 ), 2 ) ) ); ?></td>
                            <td><?php echo esc_html( $this->format_datetime_label( (string) ( $invoice['paid_at'] ?: $invoice['created_at'] ?? '' ) ) ); ?></td>
                            <td><a href="<?php echo esc_url( wp_nonce_url( add_query_arg( [ 'page' => 'subscriptionpro-dashboard', 'ug_page' => 'invoices', 'subscriptionpro_billing_download_pdf' => 1, 'invoice_id' => (int) $invoice['id'] ], admin_url( 'admin.php' ) ), 'subscriptionpro_billing_pdf_' . (int) $invoice['id'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'PDF', 'subscriptionpro' ); ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    private function get_available_plan_options( int $current_plan_id ): array {
        $plans    = ( new PlansTable() )->find_where( [ 'is_active' => 1 ], 200, 0 );
        $options  = [];

        foreach ( $plans as $plan ) {
            $plan_id = (int) ( $plan['id'] ?? 0 );

            if ( $plan_id <= 0 || $plan_id === $current_plan_id ) {
                continue;
            }

            $options[] = [
                'id'    => $plan_id,
                'price' => (float) ( $plan['price'] ?? 0 ),
                'label' => sprintf(
                    '%1$s (%2$s %3$s)',
                    (string) ( $plan['name'] ?? __( 'Plan', 'subscriptionpro' ) ),
                    strtoupper( (string) ( $plan['currency'] ?? 'USD' ) ),
                    number_format_i18n( (float) ( $plan['price'] ?? 0 ), 2 )
                ),
            ];
        }

        return $options;
    }

    private function get_lower_priced_plan_options( ?array $current_plan ): array {
        if ( ! is_array( $current_plan ) ) {
            return [];
        }

        $current_price = (float) ( $current_plan['price'] ?? 0 );
        $options       = array_filter(
            $this->get_available_plan_options( (int) ( $current_plan['id'] ?? 0 ) ),
            static fn( array $plan ): bool => (float) ( $plan['price'] ?? 0 ) < $current_price
        );

        usort(
            $options,
            static fn( array $left, array $right ): int => (float) ( $left['price'] ?? 0 ) <=> (float) ( $right['price'] ?? 0 )
        );

        return array_values( $options );
    }

    private function render_license_keys_panel( array $licenses, array $activations_index ): string {
        ob_start();
        ?>
        <div class="subscriptionpro-dashboard-stack">
            <?php if ( empty( $licenses ) ) : ?>
                <div class="subscriptionpro-dashboard-empty"><?php esc_html_e( 'No license keys have been issued for this account yet.', 'subscriptionpro' ); ?></div>
            <?php else : ?>
                <?php foreach ( $licenses as $license ) : ?>
                    <?php
                    $license_id   = (int) ( $license['id'] ?? 0 );
                    $activations  = $activations_index[ $license_id ] ?? [];
                    $product_name = (string) ( $license['product_name'] ?? __( 'Licensed product', 'subscriptionpro' ) );
                    ?>
                    <article class="subscriptionpro-dashboard-detail-card">
                        <div class="subscriptionpro-dashboard-detail-card__header">
                            <div>
                                <h4><?php echo esc_html( $product_name ); ?></h4>
                                <button type="button" class="subscriptionpro-dashboard-license-toggle" data-license-toggle="<?php echo esc_attr( (string) $license_id ); ?>" data-full-key="<?php echo esc_attr( (string) ( $license['license_key'] ?? '' ) ); ?>" data-masked-key="<?php echo esc_attr( $this->mask_license_key( (string) ( $license['license_key'] ?? '' ) ) ); ?>">
                                    <span class="subscriptionpro-dashboard-license-key"><?php echo esc_html( $this->mask_license_key( (string) ( $license['license_key'] ?? '' ) ) ); ?></span>
                                    <span class="subscriptionpro-dashboard-license-toggle__label"><?php esc_html_e( 'Reveal', 'subscriptionpro' ); ?></span>
                                </button>
                            </div>
                            <span class="subscriptionpro-status-badge subscriptionpro-status-badge--<?php echo esc_attr( sanitize_html_class( (string) ( $license['status'] ?? 'inactive' ) ) ); ?>"><?php echo esc_html( ucfirst( (string) ( $license['status'] ?? 'inactive' ) ) ); ?></span>
                        </div>
                        <ul class="subscriptionpro-dashboard-kv-list">
                            <li><span><?php esc_html_e( 'Activation limit', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( (string) ( (int) ( $license['activations_used'] ?? 0 ) . ' / ' . ( (int) ( $license['activations_limit'] ?? 0 ) > 0 ? (int) $license['activations_limit'] : __( 'Unlimited', 'subscriptionpro' ) ) ) ); ?></strong></li>
                            <li><span><?php esc_html_e( 'Expires', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( ! empty( $license['expires_at'] ) ? $this->format_datetime_label( (string) $license['expires_at'] ) : __( 'Never', 'subscriptionpro' ) ); ?></strong></li>
                        </ul>
                        <div class="subscriptionpro-dashboard-table-wrap">
                            <?php if ( empty( $activations ) ) : ?>
                                <div class="subscriptionpro-dashboard-note"><?php esc_html_e( 'No active installations are currently registered for this license.', 'subscriptionpro' ); ?></div>
                            <?php else : ?>
                                <table class="subscriptionpro-dashboard-table subscriptionpro-dashboard-table--compact">
                                    <thead>
                                    <tr>
                                        <th><?php esc_html_e( 'Domain', 'subscriptionpro' ); ?></th>
                                        <th><?php esc_html_e( 'Version', 'subscriptionpro' ); ?></th>
                                        <th><?php esc_html_e( 'Activated', 'subscriptionpro' ); ?></th>
                                        <th><?php esc_html_e( 'Action', 'subscriptionpro' ); ?></th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ( $activations as $activation ) : ?>
                                        <tr>
                                            <td><?php echo esc_html( (string) ( $activation['domain'] ?: $activation['site_name'] ?: __( 'Unknown site', 'subscriptionpro' ) ) ); ?></td>
                                            <td><?php echo esc_html( (string) ( $activation['plugin_version'] ?: $activation['wp_version'] ?: '—' ) ); ?></td>
                                            <td><?php echo esc_html( $this->format_datetime_label( (string) ( $activation['activated_at'] ?? '' ) ) ); ?></td>
                                            <td>
                                                <?php if ( ! empty( $activation['is_active'] ) ) : ?>
                                                    <button type="button" class="subscriptionpro-dashboard-table-action" data-action="revoke-activation" data-activation-id="<?php echo esc_attr( (string) $activation['id'] ); ?>"><?php esc_html_e( 'Revoke', 'subscriptionpro' ); ?></button>
                                                <?php else : ?>
                                                    <span class="subscriptionpro-dashboard-note"><?php esc_html_e( 'Inactive', 'subscriptionpro' ); ?></span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    private function render_payment_methods_panel( array $methods, array $gateway_labels = [] ): string {
        ob_start();
        ?>
        <div class="subscriptionpro-dashboard-stack">
            <?php if ( empty( $methods ) ) : ?>
                <div class="subscriptionpro-dashboard-detail-card">
                    <div class="subscriptionpro-dashboard-detail-card__header">
                        <div>
                            <h4><?php esc_html_e( 'No saved payment method yet', 'subscriptionpro' ); ?></h4>
                            <p>
                                <?php
                                echo esc_html(
                                    ! empty( $gateway_labels )
                                        ? $this->format_enabled_gateway_meta( $gateway_labels )
                                        : __( 'No payment gateway is currently enabled for checkout.', 'subscriptionpro' )
                                );
                                ?>
                            </p>
                        </div>
                    </div>
                    <?php if ( ! empty( $gateway_labels ) ) : ?>
                        <ul class="subscriptionpro-dashboard-kv-list">
                            <?php foreach ( $gateway_labels as $gateway_label ) : ?>
                                <li><span><?php esc_html_e( 'Available Method', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( $gateway_label ); ?></strong></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else : ?>
                        <div class="subscriptionpro-dashboard-empty"><?php esc_html_e( 'No payment methods are saved yet.', 'subscriptionpro' ); ?></div>
                    <?php endif; ?>
                </div>
            <?php else : ?>
                <?php foreach ( $methods as $method ) : ?>
                    <article class="subscriptionpro-dashboard-detail-card">
                        <div class="subscriptionpro-dashboard-detail-card__header">
                            <div>
                                <h4><?php echo esc_html( $this->format_payment_method_label( $method ) ); ?></h4>
                                <p><?php echo esc_html( ucfirst( (string) ( $method['gateway'] ?? 'manual' ) ) ); ?></p>
                            </div>
                            <?php if ( ! empty( $method['is_default'] ) ) : ?>
                                <span class="subscriptionpro-status-badge subscriptionpro-status-badge--active"><?php esc_html_e( 'Default', 'subscriptionpro' ); ?></span>
                            <?php endif; ?>
                        </div>
                        <ul class="subscriptionpro-dashboard-kv-list">
                            <li><span><?php esc_html_e( 'Expiry', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( ! empty( $method['expiry_month'] ) ? sprintf( '%02d/%04d', (int) $method['expiry_month'], (int) $method['expiry_year'] ) : __( 'Not set', 'subscriptionpro' ) ); ?></strong></li>
                            <li><span><?php esc_html_e( 'Reference', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( (string) ( $method['gateway_payment_method_id'] ?? '—' ) ); ?></strong></li>
                        </ul>
                        <div class="subscriptionpro-dashboard-inline-actions">
                            <?php if ( empty( $method['is_default'] ) ) : ?>
                                <button type="button" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--secondary" data-action="set-default-payment-method" data-method-id="<?php echo esc_attr( (string) $method['id'] ); ?>"><i class="fa-solid fa-star" aria-hidden="true"></i><span><?php esc_html_e( 'Set Default', 'subscriptionpro' ); ?></span></button>
                            <?php endif; ?>
                            <button type="button" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--danger" data-action="delete-payment-method" data-method-id="<?php echo esc_attr( (string) $method['id'] ); ?>"><i class="fa-solid fa-trash" aria-hidden="true"></i><span><?php esc_html_e( 'Remove', 'subscriptionpro' ); ?></span></button>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    private function render_billing_portal_panel( array $primary_subscription, string $portal_url, array $tax_profile, int $user_id ): string {
        $billing_name  = (string) get_user_meta( $user_id, 'subscriptionpro_billing_name', true );
        $billing_email = (string) get_user_meta( $user_id, 'subscriptionpro_billing_email', true );
        $billing_phone = (string) get_user_meta( $user_id, 'subscriptionpro_billing_phone', true );
        ob_start();
        ?>
        <div class="subscriptionpro-dashboard-panel-grid subscriptionpro-dashboard-panel-grid--portal">
            <article class="subscriptionpro-dashboard-detail-card">
                <div class="subscriptionpro-dashboard-detail-card__header">
                    <div>
                        <h4><?php esc_html_e( 'Manage Billing', 'subscriptionpro' ); ?></h4>
                        <p><?php esc_html_e( 'Open the hosted billing portal provided by your payment gateway to update card details, invoices, and renewal preferences.', 'subscriptionpro' ); ?></p>
                    </div>
                </div>
                <ul class="subscriptionpro-dashboard-kv-list">
                    <li><span><?php esc_html_e( 'Gateway', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( ucfirst( (string) ( $primary_subscription['gateway'] ?? __( 'Unavailable', 'subscriptionpro' ) ) ) ); ?></strong></li>
                    <li><span><?php esc_html_e( 'Subscription', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( (string) ( $primary_subscription['plan']['name'] ?? __( 'Not available', 'subscriptionpro' ) ) ); ?></strong></li>
                    <li><span><?php esc_html_e( 'Current period end', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( $this->format_datetime_label( (string) ( $primary_subscription['current_period_end'] ?? '' ) ) ); ?></strong></li>
                </ul>
                <div class="subscriptionpro-dashboard-inline-actions">
                    <?php if ( '' !== $portal_url ) : ?>
                        <a class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--primary" href="<?php echo esc_url( $portal_url ); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i><span><?php esc_html_e( 'Open Billing Portal', 'subscriptionpro' ); ?></span></a>
                    <?php else : ?>
                        <span class="subscriptionpro-dashboard-note"><?php esc_html_e( 'A hosted billing portal is not currently available for your active gateway. You can still manage invoice and tax details below.', 'subscriptionpro' ); ?></span>
                    <?php endif; ?>
                </div>
            </article>
            <?php if ( '' === $portal_url ) : ?>
                <article class="subscriptionpro-dashboard-detail-card">
                    <div class="subscriptionpro-dashboard-detail-card__header">
                        <div>
                            <h4><?php esc_html_e( 'Billing Profile & Tax Details', 'subscriptionpro' ); ?></h4>
                            <p><?php esc_html_e( 'Use this in-app billing profile when your gateway does not offer a hosted customer billing portal.', 'subscriptionpro' ); ?></p>
                        </div>
                    </div>
                    <form class="subscriptionpro-dashboard-billing-profile-form">
                        <div class="subscriptionpro-dashboard-form-grid">
                            <label><span><?php esc_html_e( 'Billing Name', 'subscriptionpro' ); ?></span><input type="text" name="billing_name" value="<?php echo esc_attr( $billing_name ); ?>" /></label>
                            <label><span><?php esc_html_e( 'Billing Email', 'subscriptionpro' ); ?></span><input type="email" name="billing_email" value="<?php echo esc_attr( $billing_email ); ?>" /></label>
                            <label><span><?php esc_html_e( 'Phone', 'subscriptionpro' ); ?></span><input type="text" name="billing_phone" value="<?php echo esc_attr( $billing_phone ); ?>" /></label>
                            <label><span><?php esc_html_e( 'Company', 'subscriptionpro' ); ?></span><input type="text" name="company_name" value="<?php echo esc_attr( (string) ( $tax_profile['company_name'] ?? '' ) ); ?>" /></label>
                            <label><span><?php esc_html_e( 'Country', 'subscriptionpro' ); ?></span><input type="text" name="country_code" value="<?php echo esc_attr( (string) ( $tax_profile['country_code'] ?? '' ) ); ?>" /></label>
                            <label><span><?php esc_html_e( 'State / Region', 'subscriptionpro' ); ?></span><input type="text" name="state_code" value="<?php echo esc_attr( (string) ( $tax_profile['state_code'] ?? '' ) ); ?>" /></label>
                            <label><span><?php esc_html_e( 'City', 'subscriptionpro' ); ?></span><input type="text" name="city" value="<?php echo esc_attr( (string) ( $tax_profile['city'] ?? '' ) ); ?>" /></label>
                            <label><span><?php esc_html_e( 'Postal Code', 'subscriptionpro' ); ?></span><input type="text" name="postal_code" value="<?php echo esc_attr( (string) ( $tax_profile['postal_code'] ?? '' ) ); ?>" /></label>
                            <label><span><?php esc_html_e( 'Tax ID', 'subscriptionpro' ); ?></span><input type="text" name="tax_id" value="<?php echo esc_attr( (string) ( $tax_profile['tax_id'] ?? '' ) ); ?>" /></label>
                        </div>
                        <div class="subscriptionpro-dashboard-switch-list">
                            <label class="subscriptionpro-dashboard-switch-row"><span><?php esc_html_e( 'Business customer', 'subscriptionpro' ); ?></span><input type="checkbox" name="is_business" value="1" <?php checked( ! empty( $tax_profile['is_business'] ) ); ?> /></label>
                            <label class="subscriptionpro-dashboard-switch-row"><span><?php esc_html_e( 'Tax ID verified', 'subscriptionpro' ); ?></span><input type="checkbox" name="tax_id_verified" value="1" <?php checked( ! empty( $tax_profile['tax_id_verified'] ) ); ?> /></label>
                        </div>
                        <button type="submit" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span><?php esc_html_e( 'Save Billing Profile', 'subscriptionpro' ); ?></span></button>
                    </form>
                </article>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    private function render_profile_panel( ?\WP_User $user, array $prefs ): string {
        $preferences = [
            'product_updates' => ! empty( $prefs['product_updates'] ),
            'billing_alerts'  => ! empty( $prefs['billing_alerts'] ),
            'marketing'       => ! empty( $prefs['marketing'] ),
        ];

        ob_start();
        ?>
        <div class="subscriptionpro-dashboard-panel-grid subscriptionpro-dashboard-panel-grid--profile">
            <article class="subscriptionpro-dashboard-detail-card">
                <div class="subscriptionpro-dashboard-detail-card__header">
                    <div>
                        <h4><?php esc_html_e( 'Account Profile', 'subscriptionpro' ); ?></h4>
                        <p><?php esc_html_e( 'Review your primary account details and contact information.', 'subscriptionpro' ); ?></p>
                    </div>
                </div>
                <ul class="subscriptionpro-dashboard-kv-list">
                    <li><span><?php esc_html_e( 'Display name', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( $user instanceof \WP_User ? $user->display_name : '' ); ?></strong></li>
                    <li><span><?php esc_html_e( 'Email address', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( $user instanceof \WP_User ? $user->user_email : '' ); ?></strong></li>
                    <li><span><?php esc_html_e( 'Username', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( $user instanceof \WP_User ? $user->user_login : '' ); ?></strong></li>
                </ul>
            </article>
            <article class="subscriptionpro-dashboard-detail-card">
                <div class="subscriptionpro-dashboard-detail-card__header">
                    <div>
                        <h4><?php esc_html_e( 'Notification Preferences', 'subscriptionpro' ); ?></h4>
                        <p><?php esc_html_e( 'Choose which non-critical updates you would like to receive in your inbox.', 'subscriptionpro' ); ?></p>
                    </div>
                </div>
                <form class="subscriptionpro-dashboard-preferences-form" data-action="save-preferences">
                    <label class="subscriptionpro-dashboard-switch-row">
                        <span><?php esc_html_e( 'Product updates', 'subscriptionpro' ); ?></span>
                        <input type="checkbox" name="prefs[product_updates]" value="1" <?php checked( $preferences['product_updates'] ); ?> />
                    </label>
                    <label class="subscriptionpro-dashboard-switch-row">
                        <span><?php esc_html_e( 'Billing alerts', 'subscriptionpro' ); ?></span>
                        <input type="checkbox" name="prefs[billing_alerts]" value="1" <?php checked( $preferences['billing_alerts'] ); ?> />
                    </label>
                    <label class="subscriptionpro-dashboard-switch-row">
                        <span><?php esc_html_e( 'Product news and marketing', 'subscriptionpro' ); ?></span>
                        <input type="checkbox" name="prefs[marketing]" value="1" <?php checked( $preferences['marketing'] ); ?> />
                    </label>
                    <button type="submit" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span><?php esc_html_e( 'Save Preferences', 'subscriptionpro' ); ?></span></button>
                </form>
            </article>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
