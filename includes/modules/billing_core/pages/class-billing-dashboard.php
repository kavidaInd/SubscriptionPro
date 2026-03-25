<?php
/**
 * Billing dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BillingDashboard extends BasePage {

    private InvoicesTable $invoices;

    private SubscriptionsTable $subscriptions;

    private PlansTable $plans;

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->invoices      = new InvoicesTable();
        $this->subscriptions = new SubscriptionsTable();
        $this->plans         = new PlansTable();
    }

    public function get_scheme( $context ): array {
        $settings        = $this->settings->get_module_settings( 'billing' );
        $stripe          = $this->settings->get_module_settings( 'stripe' );
        $paypal          = $this->settings->get_module_settings( 'paypal' );
        $paddle          = $this->settings->get_module_settings( 'paddle' );
        $razorpay        = $this->settings->get_module_settings( 'razorpay' );
        $mollie          = $this->settings->get_module_settings( 'mollie' );
        $manual          = $this->settings->get_module_settings( 'manual' );
        $subscriptions   = $this->subscriptions->find_where( [], 500, 0 );
        $recent_invoices = $this->invoices->find_where( [], 12, 0 );
        $all_invoices    = $this->invoices->find_where( [], 300, 0 );
        $all_plans       = $this->plans->find_where( [], 300, 0 );
        $gateway_rows    = $this->build_gateway_rows( $settings, $stripe, $paypal, $paddle, $razorpay, $mollie, $manual );

        $active_count    = 0;
        $trialing_count  = 0;
        $past_due_count  = 0;
        $paused_count    = 0;
        $open_invoice_count = 0;
        $mrr             = 0.0;
        $month_revenue   = 0.0;
        $upcoming_rows   = [];
        $invoice_rows    = [];
        $chart_labels    = [];
        $chart_revenue   = [];
        $chart_mrr       = [];
        $dashboard_notices = [];

        foreach ( $subscriptions as $subscription ) {
            $status = (string) ( $subscription['status'] ?? '' );

            if ( 'active' === $status ) {
                ++$active_count;
                $mrr += $this->normalize_monthly_amount( $subscription );
            } elseif ( 'trialing' === $status ) {
                ++$trialing_count;
            } elseif ( 'past_due' === $status ) {
                ++$past_due_count;
            } elseif ( 'paused' === $status ) {
                ++$paused_count;
            }

            if ( in_array( $status, [ 'active', 'trialing' ], true ) && ! empty( $subscription['current_period_end'] ) ) {
                $upcoming_rows[] = $this->build_subscription_row( $subscription );
            }
        }

        usort(
            $upcoming_rows,
            static fn( array $left, array $right ): int => strtotime( (string) ( $left['_sort'] ?? '' ) ) <=> strtotime( (string) ( $right['_sort'] ?? '' ) )
        );
        $upcoming_rows = array_map(
            static function ( array $row ): array {
                unset( $row['_sort'] );
                return $row;
            },
            array_slice( $upcoming_rows, 0, 8 )
        );

        foreach ( $recent_invoices as $invoice ) {
            $invoice_rows[] = $this->build_invoice_row( $invoice );
        }

        foreach ( $all_invoices as $invoice ) {
            if ( 'open' === (string) ( $invoice['status'] ?? '' ) ) {
                ++$open_invoice_count;
            }
        }

        foreach ( range( 5, 0 ) as $offset ) {
            $month = gmdate( 'Y-m', strtotime( '-' . $offset . ' months' ) );
            $chart_labels[] = gmdate( 'M Y', strtotime( $month . '-01' ) );
            $chart_revenue[] = round( $this->invoice_total_for_month( $all_invoices, $month ), 2 );
            $chart_mrr[]     = round( $mrr, 2 );
        }

        $chart_labels[]  = gmdate( 'M Y' );
        $chart_revenue[] = round( $this->invoice_total_for_month( $all_invoices, gmdate( 'Y-m' ) ), 2 );
        $chart_mrr[]     = round( $mrr, 2 );
        $month_revenue   = $this->invoice_total_for_month( $all_invoices, gmdate( 'Y-m' ) );

        if ( 0 === count( $all_plans ) ) {
            $dashboard_notices[] = [
                'type'       => 'alert-box',
                'alert_type' => 'warning',
                'title'      => __( 'No Billing Plans Configured Yet', 'subscriptionpro' ),
                'message'    => __( 'Billing is active, but you do not have any plans published yet. Create at least one active plan before sending customers to checkout or pricing pages.', 'subscriptionpro' ),
                'actions'    => [
                    $this->create_url_button( __( 'Create Plan', 'subscriptionpro' ), $this->get_page_url( 'plans' ), 'primary', 'fa-solid fa-plus' ),
                ],
            ];
        }

        if ( $past_due_count > 0 ) {
            $dashboard_notices[] = [
                'type'       => 'alert-box',
                'alert_type' => 'warning',
                'title'      => __( 'Past-Due Subscriptions Need Review', 'subscriptionpro' ),
                'message'    => sprintf(
                    /* translators: %d: number of past due subscriptions */
                    __( '%d subscriptions are currently marked past due. Review dunning, retry state, and payment methods before churn increases.', 'subscriptionpro' ),
                    $past_due_count
                ),
                'actions'    => [
                    $this->create_url_button( __( 'Review Past Due', 'subscriptionpro' ), $this->get_page_url( 'subscriptions', [ 'status' => 'past_due' ] ), 'secondary', 'fa-solid fa-triangle-exclamation' ),
                ],
            ];
        }

        if ( $open_invoice_count > 0 ) {
            $dashboard_notices[] = [
                'type'       => 'alert-box',
                'alert_type' => 'info',
                'title'      => __( 'Open Invoices Are Waiting For Action', 'subscriptionpro' ),
                'message'    => sprintf(
                    /* translators: %d: number of open invoices */
                    __( '%d invoices are still open. Use the invoice register to review due dates, payment state, or follow-up actions.', 'subscriptionpro' ),
                    $open_invoice_count
                ),
                'actions'    => [
                    $this->create_url_button( __( 'Open Invoice Register', 'subscriptionpro' ), $this->get_page_url( 'invoices', [ 'status' => 'open' ] ), 'secondary', 'fa-solid fa-file-invoice-dollar' ),
                ],
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-billing-dashboard',
            'page_slug' => 'billing-dashboard',
            'class'     => 'subscriptionpro-billing-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Billing Dashboard', 'subscriptionpro' ),
                'subtitle' => __( 'Recurring revenue, subscriber health, invoices, and renewals in one framework-native dashboard.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-sack-dollar',
                'actions'  => [
                    $this->create_url_button( __( 'Subscriptions', 'subscriptionpro' ), $this->get_page_url( 'subscriptions' ), 'secondary', 'fa-solid fa-users' ),
                    $this->create_url_button( __( 'Plans', 'subscriptionpro' ), $this->get_page_url( 'plans' ), 'secondary', 'fa-solid fa-cubes-stacked' ),
                    $this->create_url_button( __( 'Invoices', 'subscriptionpro' ), $this->get_page_url( 'invoices' ), 'secondary', 'fa-solid fa-file-invoice-dollar' ),
                    $this->create_url_button( __( 'Payment Gateways', 'subscriptionpro' ), $this->get_page_url( 'payment-gateways' ), 'secondary', 'fa-solid fa-credit-card' ),
                    $this->create_url_button( __( 'Settings', 'subscriptionpro' ), $this->get_page_url( 'billing-settings' ), 'secondary', 'fa-solid fa-sliders' ),
                ],
            ],
            'data'      => [
                [
                    'type'       => 'alert-box',
                    'alert_type' => 'info',
                    'title'      => __( 'Framework-native Billing Workspace', 'subscriptionpro' ),
                    'message'    => __( 'This module now uses the shared page renderer, module-local assets, AJAX controller, and registered database schema so it behaves like a first-party SubscriptionPro module.', 'subscriptionpro' ),
                ],
                ...$dashboard_notices,
                [
                    'type'  => 'section',
                    'title' => __( 'Revenue Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-area',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active Subscribers', 'subscriptionpro' ), 'value' => $active_count, 'format' => 'number', 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Trials', 'subscriptionpro' ), 'value' => $trialing_count, 'format' => 'number', 'icon' => 'fa-regular fa-clock', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Past Due', 'subscriptionpro' ), 'value' => $past_due_count, 'format' => 'number', 'icon' => 'fa-solid fa-triangle-exclamation', 'class' => $past_due_count > 0 ? 'warning' : 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Paused', 'subscriptionpro' ), 'value' => $paused_count, 'format' => 'number', 'icon' => 'fa-solid fa-pause', 'class' => 'secondary' ] ],
                                [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'MRR', 'subscriptionpro' ), 'value' => round( $mrr, 2 ), 'format' => 'currency', 'icon' => 'fa-solid fa-chart-line', 'class' => 'info' ] ],
                                [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Revenue This Month', 'subscriptionpro' ), 'value' => round( $month_revenue, 2 ), 'format' => 'currency', 'icon' => 'fa-solid fa-money-bill-trend-up', 'class' => 'success' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Trend Charts', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'MRR Trend', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-line',
                                        'data'  => [ [
                                            'type'       => 'chart',
                                            'chart_type' => 'line',
                                            'height'     => '260px',
                                            'labels'     => $chart_labels,
                                            'datasets'   => [ [ 'label' => __( 'MRR', 'subscriptionpro' ), 'data' => $chart_mrr, 'borderColor' => '#1f7ae0', 'backgroundColor' => 'rgba(31,122,224,0.12)', 'fill' => true ] ],
                                        ] ],
                                    ],
                                ],
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Revenue Trend', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-column',
                                        'data'  => [ [
                                            'type'       => 'chart',
                                            'chart_type' => 'bar',
                                            'height'     => '260px',
                                            'labels'     => $chart_labels,
                                            'datasets'   => [ [ 'label' => __( 'Revenue', 'subscriptionpro' ), 'data' => $chart_revenue, 'backgroundColor' => [ '#20a464', '#20a464', '#20a464', '#20a464', '#20a464', '#20a464' ] ] ],
                                        ] ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Gateway Availability', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-credit-card',
                    'data'  => [
                        [
                            'type'  => 'card',
                            'title' => __( 'Available Payment Methods', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-list-check',
                            'data'  => [
                                [
                                    'type'       => 'data-table',
                                    'id'         => 'billing-dashboard-gateway-availability',
                                    'columns'    => [
                                        'gateway' => [ 'title' => __( 'Gateway', 'subscriptionpro' ) ],
                                        'status'  => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                        'notes'   => [ 'title' => __( 'Notes', 'subscriptionpro' ) ],
                                    ],
                                    'data'       => $gateway_rows,
                                    'searchable' => false,
                                    'pagination' => [ 'enabled' => false ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Operational Tables', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-table-list',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Recent Invoices', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-file-invoice-dollar',
                                        'data'  => [ [
                                            'type'       => 'data-table',
                                            'id'         => 'billing-dashboard-recent-invoices',
                                            'columns'    => [
                                                'invoice'    => [ 'title' => __( 'Invoice', 'subscriptionpro' ) ],
                                                'subscriber' => [ 'title' => __( 'Subscriber', 'subscriptionpro' ) ],
                                                'status'     => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'total'      => [ 'title' => __( 'Total', 'subscriptionpro' ) ],
                                                'paid'       => [ 'title' => __( 'Paid', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $invoice_rows,
                                            'searchable' => false,
                                            'pagination' => [ 'enabled' => false ],
                                            'empty_state'=> [ 'title' => __( 'No invoices recorded yet.', 'subscriptionpro' ) ],
                                        ] ],
                                    ],
                                ],
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Upcoming Renewals', 'subscriptionpro' ),
                                        'icon'  => 'fa-regular fa-calendar-days',
                                        'data'  => [ [
                                            'type'       => 'data-table',
                                            'id'         => 'billing-dashboard-upcoming-renewals',
                                            'columns'    => [
                                                'subscriber' => [ 'title' => __( 'Subscriber', 'subscriptionpro' ) ],
                                                'plan'       => [ 'title' => __( 'Plan', 'subscriptionpro' ) ],
                                                'status'     => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'renewal'    => [ 'title' => __( 'Renewal', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $upcoming_rows,
                                            'searchable' => false,
                                            'pagination' => [ 'enabled' => false ],
                                            'empty_state'=> [ 'title' => __( 'No renewals are scheduled yet.', 'subscriptionpro' ) ],
                                        ] ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'form'      => [ 'enable' => false ],
        ];
    }

    private function build_invoice_row( array $invoice ): array {
        $user = get_userdata( (int) ( $invoice['user_id'] ?? 0 ) );

        return [
            'invoice'    => esc_html( (string) ( $invoice['invoice_number'] ?: '#' . (int) $invoice['id'] ) ),
            'subscriber' => esc_html( $user ? $user->display_name : __( 'Unknown user', 'subscriptionpro' ) ),
            'status'     => [
                'content' => esc_html( ucfirst( (string) ( $invoice['status'] ?? 'draft' ) ) ),
                'class'   => $this->status_class( (string) ( $invoice['status'] ?? 'draft' ) ),
            ],
            'total'      => esc_html( $this->format_money( (float) ( $invoice['total'] ?? 0 ), (string) ( $invoice['currency'] ?? 'USD' ) ) ),
            'paid'       => esc_html( ! empty( $invoice['paid_at'] ) ? $this->format_date_time( (string) $invoice['paid_at'] ) : __( 'Not paid', 'subscriptionpro' ) ),
        ];
    }

    private function build_subscription_row( array $subscription ): array {
        $user = get_userdata( (int) ( $subscription['user_id'] ?? 0 ) );
        $plan = $this->plans->find( (int) ( $subscription['plan_id'] ?? 0 ) );

        return [
            'subscriber' => esc_html( $user ? $user->display_name : __( 'Unknown user', 'subscriptionpro' ) ),
            'plan'       => esc_html( (string) ( $plan['name'] ?? __( 'Unknown plan', 'subscriptionpro' ) ) ),
            'status'     => [
                'content' => esc_html( ucfirst( (string) ( $subscription['status'] ?? 'active' ) ) ),
                'class'   => $this->status_class( (string) ( $subscription['status'] ?? 'active' ) ),
            ],
            'renewal'    => esc_html( $this->format_date_time( (string) ( $subscription['current_period_end'] ?? '' ) ) ),
            '_sort'      => (string) ( $subscription['current_period_end'] ?? '' ),
        ];
    }

    private function invoice_total_for_month( array $invoices, string $month ): float {
        $total = 0.0;

        foreach ( $invoices as $invoice ) {
            if ( 'paid' !== (string) ( $invoice['status'] ?? '' ) ) {
                continue;
            }

            $paid_at = ! empty( $invoice['paid_at'] ) ? strtotime( (string) $invoice['paid_at'] ) : 0;
            if ( $paid_at && gmdate( 'Y-m', $paid_at ) === $month ) {
                $total += (float) ( $invoice['total'] ?? 0 );
            }
        }

        return $total;
    }

    private function normalize_monthly_amount( array $subscription ): float {
        $plan = $this->plans->find( (int) ( $subscription['plan_id'] ?? 0 ) );

        if ( ! $plan ) {
            return (float) ( $subscription['amount'] ?? 0 );
        }

        $amount   = (float) ( $plan['price'] ?? $subscription['amount'] ?? 0 );
        $interval = (string) ( $plan['billing_interval'] ?? 'month' );
        $count    = max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) );

        switch ( $interval ) {
            case 'day':
            case 'daily':
                return ( $amount / $count ) * 30;

            case 'week':
            case 'weekly':
                return ( $amount / $count ) * 4.33;

            case 'year':
            case 'yearly':
            case 'annual':
                return $amount / ( 12 * $count );

            default:
                return $amount / $count;
        }
    }

    private function build_gateway_rows( array $settings, array $stripe, array $paypal, array $paddle, array $razorpay, array $mollie, array $manual ): array {
        return [
            $this->gateway_row(
                __( 'Stripe', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_stripe_enabled'] ),
                ! empty( $stripe['stripe_publishable_key'] ) && ! empty( $stripe['stripe_secret_key'] )
                    ? __( 'Checkout ready with hosted flows.', 'subscriptionpro' )
                    : __( 'Missing publishable or secret key.', 'subscriptionpro' )
            ),
            $this->gateway_row(
                __( 'PayPal', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_paypal_enabled'] ),
                ! empty( $paypal['paypal_client_id'] ) && ! empty( $paypal['paypal_client_secret'] )
                    ? __( 'Smart Buttons and subscriptions available.', 'subscriptionpro' )
                    : __( 'Missing client credentials.', 'subscriptionpro' )
            ),
            $this->gateway_row(
                __( 'Paddle', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_paddle_enabled'] ),
                ! empty( $paddle['paddle_api_key'] ) && ! empty( $paddle['paddle_client_token'] )
                    ? __( 'Overlay checkout ready.', 'subscriptionpro' )
                    : __( 'Missing API key or client token.', 'subscriptionpro' )
            ),
            $this->gateway_row(
                __( 'Razorpay', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_razorpay_enabled'] ),
                ! empty( $razorpay['razorpay_key_id'] ) && ! empty( $razorpay['razorpay_key_secret'] )
                    ? __( 'Checkout and subscriptions ready.', 'subscriptionpro' )
                    : __( 'Missing key ID or secret.', 'subscriptionpro' )
            ),
            $this->gateway_row(
                __( 'Mollie', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_mollie_enabled'] ),
                ! empty( $mollie['mollie_api_key'] )
                    ? __( 'Mode detected from API key prefix.', 'subscriptionpro' )
                    : __( 'Missing Mollie API key.', 'subscriptionpro' )
            ),
            $this->gateway_row(
                __( 'Manual / Offline', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_manual_enabled'] ),
                ! empty( $manual['manual_payment_instructions_html'] )
                    ? __( 'Instructions configured for offline payment.', 'subscriptionpro' )
                    : __( 'Add payment instructions for customers.', 'subscriptionpro' )
            ),
        ];
    }

    private function gateway_row( string $name, bool $enabled, string $notes ): array {
        return [
            'gateway' => esc_html( $name ),
            'status'  => [
                'content' => esc_html( $enabled ? __( 'Enabled', 'subscriptionpro' ) : __( 'Disabled', 'subscriptionpro' ) ),
                'class'   => $enabled ? 'success' : 'secondary',
            ],
            'notes'   => esc_html( $notes ),
        ];
    }

    private function status_class( string $status ): string {
        switch ( $status ) {
            case 'active':
            case 'paid':
                return 'success';

            case 'trialing':
                return 'info';

            case 'paused':
                return 'secondary';

            case 'past_due':
                return 'warning';

            case 'cancelled':
            case 'void':
            case 'refunded':
                return 'danger';

            default:
                return 'secondary';
        }
    }

    private function format_money( float $amount, string $currency = 'USD' ): string {
        return sprintf( '%s %s', strtoupper( $currency ), number_format_i18n( $amount, 2 ) );
    }
}

