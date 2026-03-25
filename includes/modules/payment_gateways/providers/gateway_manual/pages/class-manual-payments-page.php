<?php
/**
 * Manual payments admin page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_manual\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\gateway_manual\ManualPaymentApproval;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ManualPaymentsPage extends BasePage {

    private ManualPaymentApproval $approval_service;

    public function __construct( Plugin $plugin, ManualPaymentApproval $approval_service ) {
        $this->approval_service = $approval_service;
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $pending = $this->approval_service->get_pending_payments();
        $rows    = [];
        $pending_total = 0.0;
        $customer_keys = [];
        $oldest_ts     = 0;

        foreach ( $pending as $payment ) {
            $user_name  = '';
            $user_email = '';

            if ( ! empty( $payment['user'] ) && $payment['user'] instanceof \WP_User ) {
                $user_name  = (string) ( $payment['user']->display_name ?: $payment['user']->user_login );
                $user_email = (string) $payment['user']->user_email;
                $customer_keys[ (string) $payment['user']->user_email ] = true;
            }

            $pending_total += (float) ( $payment['amount'] ?? 0 );
            $created_ts     = ! empty( $payment['created_at'] ) ? strtotime( (string) $payment['created_at'] ) : 0;
            $oldest_ts      = $oldest_ts > 0 && $created_ts > 0 ? min( $oldest_ts, $created_ts ) : $created_ts;

            $rows[] = [
                'customer' => esc_html( trim( $user_name . ( $user_email ? ' <' . $user_email . '>' : '' ) ) ),
                'plan'     => esc_html( (string) ( $payment['plan']['name'] ?? '' ) ),
                'amount'   => esc_html( strtoupper( (string) ( $payment['currency'] ?? 'USD' ) ) . ' ' . number_format_i18n( (float) ( $payment['amount'] ?? 0 ), 2 ) ),
                'created'  => esc_html( $this->format_date_time( (string) ( $payment['created_at'] ?? '' ) ) ),
                'actions'  => $this->row_actions(
                    [
                        $this->create_ajax_button(
                            __( 'Approve', 'subscriptionpro' ),
                            'subscriptionpro_manual_approve_payment',
                            [ 'subscription_id' => (int) $payment['id'] ],
                            'primary',
                            'fa-solid fa-circle-check'
                        ),
                        $this->create_ajax_button(
                            __( 'Reject', 'subscriptionpro' ),
                            'subscriptionpro_manual_reject_payment',
                            [ 'subscription_id' => (int) $payment['id'], 'reason' => __( 'Rejected by admin review.', 'subscriptionpro' ) ],
                            'secondary',
                            'fa-solid fa-ban',
                            __( 'Reject this pending manual payment?', 'subscriptionpro' )
                        ),
                    ]
                ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-manual-payments',
            'page_slug' => 'manual-payments',
            'class'     => 'subscriptionpro-manual-payments subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Manual Payments', 'subscriptionpro' ),
                'subtitle' => __( 'Review pending bank-transfer and manual payment subscriptions before activating them in the billing engine.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-building-columns',
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Manual Review Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Pending Requests', 'subscriptionpro' ), 'value' => count( $pending ), 'icon' => 'fa-solid fa-inbox', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Pending Value', 'subscriptionpro' ), 'value' => 'USD ' . number_format_i18n( $pending_total, 2 ), 'icon' => 'fa-solid fa-sack-dollar', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Customers Waiting', 'subscriptionpro' ), 'value' => count( $customer_keys ), 'icon' => 'fa-solid fa-users', 'class' => 'secondary' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Oldest Request', 'subscriptionpro' ), 'value' => $oldest_ts > 0 ? human_time_diff( $oldest_ts, current_time( 'timestamp' ) ) . ' ' . __( 'ago', 'subscriptionpro' ) : __( 'None', 'subscriptionpro' ), 'icon' => 'fa-solid fa-hourglass-half', 'class' => 'warning' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'    => 'grid',
                    'columns' => 12,
                    'gap'     => '20px',
                    'items'   => [
                        [
                            'span'      => 8,
                            'component' => [
                                'type'  => 'card',
                                'title' => __( 'Awaiting Review', 'subscriptionpro' ),
                                'icon'  => 'fa-solid fa-list-check',
                                'data'  => [
                                    [
                                        'type'        => 'data-table',
                                        'id'          => 'subscriptionpro-manual-payments-table',
                                        'columns'     => [
                                            'customer' => [ 'title' => __( 'Customer', 'subscriptionpro' ) ],
                                            'plan'     => [ 'title' => __( 'Plan', 'subscriptionpro' ) ],
                                            'amount'   => [ 'title' => __( 'Amount', 'subscriptionpro' ) ],
                                            'created'  => [ 'title' => __( 'Requested', 'subscriptionpro' ) ],
                                            'actions'  => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                        ],
                                        'data'        => $rows,
                                        'searchable'  => true,
                                        'search_placeholder' => __( 'Search customers, plan names, amounts, or request dates…', 'subscriptionpro' ),
                                        'pagination'  => [ 'enabled' => count( $rows ) > 10, 'page_size' => 10 ],
                                        'empty_state' => [ 'title' => __( 'No pending manual payments right now.', 'subscriptionpro' ) ],
                                    ],
                                ],
                            ],
                        ],
                        [
                            'span'      => 4,
                            'component' => [
                                'type'  => 'card',
                                'title' => __( 'Review Playbook', 'subscriptionpro' ),
                                'icon'  => 'fa-solid fa-clipboard-check',
                                'data'  => [
                                    [
                                        'type'       => 'alert-box',
                                        'alert_type' => 'info',
                                        'title'      => __( 'What Approval Does', 'subscriptionpro' ),
                                        'message'    => __( 'Approving records a payment and activates the subscription. Rejecting cancels the incomplete subscription and can notify the customer automatically.', 'subscriptionpro' ),
                                    ],
                                    [
                                        'type'  => 'list',
                                        'items' => [
                                            [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Confirm the bank reference or offline payment before approval.', 'subscriptionpro' ) ],
                                            [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Reject requests that do not match the expected plan amount or customer record.', 'subscriptionpro' ) ],
                                            [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use Billing settings to update the instructions shown for manual payments at checkout.', 'subscriptionpro' ) ],
                                        ],
                                    ],
                                ],
                                'footer' => [
                                    'type'      => 'button-group',
                                    'alignment' => 'left',
                                    'buttons'   => [
                                        $this->create_url_button( __( 'Open Billing Settings', 'subscriptionpro' ), $this->get_page_url( 'billing-settings' ), 'secondary', 'fa-solid fa-sliders' ),
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
