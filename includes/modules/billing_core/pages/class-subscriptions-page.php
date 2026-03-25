<?php
/**
 * Billing subscriptions page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriptionsPage extends BasePage {

    private SubscriptionsTable $subscriptions;

    private PlansTable $plans;

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
        $this->subscriptions     = new SubscriptionsTable();
        $this->plans             = new PlansTable();
    }

    public function get_scheme( $context ): array {
        $status        = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : 'all';
        $conditions    = 'all' === $status ? [] : [ 'status' => $status ];
        $subscriptions = $this->subscriptions->find_where( $conditions, 500, 0 );
        $counts        = $this->count_statuses( $this->subscriptions->find_where( [], 500, 0 ) );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-billing-subscriptions',
            'page_slug' => 'subscriptions',
            'class'     => 'subscriptionpro-billing-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Subscriptions', 'subscriptionpro' ),
                'subtitle' => __( 'Manage lifecycle state, review renewals, and act on subscriber accounts using shared module tooling.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-users',
                'actions'  => [
                    $this->create_url_button( __( 'All', 'subscriptionpro' ), $this->get_page_url( 'subscriptions' ), 'secondary', 'fa-solid fa-table-list' ),
                    $this->create_url_button( __( 'Active', 'subscriptionpro' ), $this->get_page_url( 'subscriptions', [ 'status' => 'active' ] ), 'secondary', 'fa-solid fa-circle-check' ),
                    $this->create_url_button( __( 'Past Due', 'subscriptionpro' ), $this->get_page_url( 'subscriptions', [ 'status' => 'past_due' ] ), 'secondary', 'fa-solid fa-triangle-exclamation' ),
                    $this->create_url_button( __( 'Paused', 'subscriptionpro' ), $this->get_page_url( 'subscriptions', [ 'status' => 'paused' ] ), 'secondary', 'fa-solid fa-pause' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Lifecycle Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-pie',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active', 'subscriptionpro' ), 'value' => $counts['active'], 'format' => 'number', 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Trialing', 'subscriptionpro' ), 'value' => $counts['trialing'], 'format' => 'number', 'icon' => 'fa-regular fa-clock', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Past Due', 'subscriptionpro' ), 'value' => $counts['past_due'], 'format' => 'number', 'icon' => 'fa-solid fa-triangle-exclamation', 'class' => 'warning' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Cancelled', 'subscriptionpro' ), 'value' => $counts['cancelled'], 'format' => 'number', 'icon' => 'fa-solid fa-circle-xmark', 'class' => 'danger' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'card',
                    'title' => __( 'Subscriber Register', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-users',
                    'data'  => [ [
                        'type'       => 'data-table',
                        'id'         => 'subscriptionpro-billing-subscription-table',
                        'title'      => __( 'Subscriber List', 'subscriptionpro' ),
                        'columns'    => [
                            'select'   => [ 'title' => __( 'Select', 'subscriptionpro' ) ],
                            'id'       => [ 'title' => __( 'ID', 'subscriptionpro' ) ],
                            'user'     => [ 'title' => __( 'Subscriber', 'subscriptionpro' ) ],
                            'plan'     => [ 'title' => __( 'Plan', 'subscriptionpro' ) ],
                            'status'   => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                            'gateway'  => [ 'title' => __( 'Gateway', 'subscriptionpro' ) ],
                            'amount'   => [ 'title' => __( 'Amount', 'subscriptionpro' ) ],
                            'renewal'  => [ 'title' => __( 'Current Period End', 'subscriptionpro' ) ],
                            'actions'  => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                        ],
                        'bulk_actions' => [
                            'activate' => __( 'Mark Active', 'subscriptionpro' ),
                            'pause'    => __( 'Pause', 'subscriptionpro' ),
                            'cancel'   => __( 'Cancel At Period End', 'subscriptionpro' ),
                        ],
                        'data'       => $this->build_rows( $subscriptions ),
                        'searchable' => true,
                        'search_placeholder' => __( 'Search subscribers, plans, gateways, or statuses…', 'subscriptionpro' ),
                        'pagination' => [ 'enabled' => count( $subscriptions ) > 15, 'page_size' => 15 ],
                        'empty_state'=> [
                            'title'       => __( 'No subscriptions match the current filter.', 'subscriptionpro' ),
                            'description' => __( 'Adjust the lifecycle filter in the page header or create subscriptions manually from the admin tools area.', 'subscriptionpro' ),
                        ],
                    ] ],
                ],
            ],
            'form'      => [ 'enable' => false ],
        ];
    }

    private function build_rows( array $subscriptions ): array {
        $rows = [];

        foreach ( $subscriptions as $subscription ) {
            $user = get_userdata( (int) ( $subscription['user_id'] ?? 0 ) );
            $plan = $this->plans->find( (int) ( $subscription['plan_id'] ?? 0 ) );
            $rows[] = [
                'select'  => sprintf(
                    '<input type="checkbox" class="subscriptionpro-row-selector" value="%d" aria-label="%s" />',
                    (int) $subscription['id'],
                    esc_attr__(
                        'Select subscription',
                        'subscriptionpro'
                    )
                ),
                'id'      => '#' . (int) $subscription['id'],
                'user'    => esc_html( $user ? $user->display_name . ' (' . $user->user_email . ')' : __( 'Unknown user', 'subscriptionpro' ) ),
                'plan'    => esc_html( (string) ( $plan['name'] ?? __( 'Unknown plan', 'subscriptionpro' ) ) ),
                'status'  => [
                    'content' => esc_html( ucfirst( (string) ( $subscription['status'] ?? 'inactive' ) ) ),
                    'class'   => $this->status_class( (string) ( $subscription['status'] ?? 'inactive' ) ),
                ],
                'gateway' => esc_html( ucfirst( (string) ( $subscription['gateway'] ?? 'manual' ) ) ),
                'amount'  => esc_html( sprintf( '%s %s', strtoupper( (string) ( $subscription['currency'] ?? 'USD' ) ), number_format_i18n( (float) ( $subscription['amount'] ?? 0 ), 2 ) ) ),
                'renewal' => esc_html( ! empty( $subscription['current_period_end'] ) ? $this->format_date_time( (string) $subscription['current_period_end'] ) : __( 'Not scheduled', 'subscriptionpro' ) ),
                'actions' => $this->build_actions( $subscription ),
            ];
        }

        return $rows;
    }

    private function build_actions( array $subscription ): array {
        $buttons = [];
        $id      = (int) ( $subscription['id'] ?? 0 );
        $status  = (string) ( $subscription['status'] ?? '' );

        if ( in_array( $status, [ 'active', 'trialing' ], true ) ) {
            $buttons[] = $this->create_ajax_button( __( 'Pause', 'subscriptionpro' ), 'subscriptionpro_billing_subscription_action', [ 'subscription_id' => $id, 'billing_action' => 'pause' ], 'secondary', 'fa-solid fa-pause' );
            $buttons[] = $this->create_ajax_button( __( 'Cancel', 'subscriptionpro' ), 'subscriptionpro_billing_subscription_action', [ 'subscription_id' => $id, 'billing_action' => 'cancel' ], 'danger', 'fa-solid fa-circle-xmark', __( 'Cancel this subscription at period end?', 'subscriptionpro' ) );
        }

        if ( 'paused' === $status ) {
            $buttons[] = $this->create_ajax_button( __( 'Resume', 'subscriptionpro' ), 'subscriptionpro_billing_subscription_action', [ 'subscription_id' => $id, 'billing_action' => 'resume' ], 'primary', 'fa-solid fa-play' );
        }

        if ( 'past_due' === $status ) {
            $buttons[] = $this->create_ajax_button( __( 'Mark Active', 'subscriptionpro' ), 'subscriptionpro_billing_subscription_action', [ 'subscription_id' => $id, 'billing_action' => 'activate' ], 'primary', 'fa-solid fa-circle-check' );
        }

        return $this->row_actions( $buttons );
    }

    private function count_statuses( array $subscriptions ): array {
        $counts = [
            'active'    => 0,
            'trialing'  => 0,
            'past_due'  => 0,
            'cancelled' => 0,
        ];

        foreach ( $subscriptions as $subscription ) {
            $status = (string) ( $subscription['status'] ?? '' );
            if ( isset( $counts[ $status ] ) ) {
                ++$counts[ $status ];
            }
        }

        return $counts;
    }

    private function status_class( string $status ): string {
        switch ( $status ) {
            case 'active':
                return 'success';

            case 'trialing':
                return 'info';

            case 'paused':
                return 'secondary';

            case 'past_due':
                return 'warning';

            case 'cancelled':
                return 'danger';

            default:
                return 'secondary';
        }
    }
}

