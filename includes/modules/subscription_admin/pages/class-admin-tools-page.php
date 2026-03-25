<?php
/**
 * Admin tools page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\subscription_admin\db\AdminActionLogsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AdminToolsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode  = $this->is_soft_gated_module_preview( 'subscription_admin' );
        $subscriptions = $preview_mode ? [] : ( new SubscriptionsTable() )->find_where( [], 500, 0 );
        $plans         = $preview_mode ? [] : ( new PlansTable() )->find_where( [], 200, 0 );
        $invoices      = $preview_mode ? [] : ( new InvoicesTable() )->find_where( [], 500, 0 );
        $logs          = $preview_mode ? [] : ( new AdminActionLogsTable() )->find_where( [], 50, 0 );
        $recent_rows   = [];
        $draft_invoices = 0;
        $manual_subscriptions = 0;

        foreach ( $subscriptions as $subscription ) {
            if ( 'manual' === (string) ( $subscription['gateway'] ?? '' ) ) {
                ++$manual_subscriptions;
            }
        }

        foreach ( $invoices as $invoice ) {
            if ( in_array( (string) ( $invoice['status'] ?? '' ), [ 'draft', 'open' ], true ) ) {
                ++$draft_invoices;
            }
        }

        if ( $preview_mode ) {
            $draft_invoices        = 6;
            $manual_subscriptions  = 9;
            $recent_rows = [
                [ 'admin' => __( 'Operations Lead', 'subscriptionpro' ), 'action' => __( 'Create Subscription', 'subscriptionpro' ), 'target' => 'Subscription #1042', 'created_at' => __( 'Today 10:20 am', 'subscriptionpro' ) ],
                [ 'admin' => __( 'Finance Admin', 'subscriptionpro' ), 'action' => __( 'Issue Credit Note', 'subscriptionpro' ), 'target' => 'Invoice #903', 'created_at' => __( 'Today 8:15 am', 'subscriptionpro' ) ],
                [ 'admin' => __( 'Migration Admin', 'subscriptionpro' ), 'action' => __( 'Import Batch', 'subscriptionpro' ), 'target' => 'Import #17', 'created_at' => __( 'Yesterday 4:50 pm', 'subscriptionpro' ) ],
            ];
        } else {
            foreach ( array_slice( $logs, 0, 8 ) as $log ) {
                $admin = get_userdata( (int) $log['admin_user_id'] );

                $recent_rows[] = [
                    'admin'      => esc_html( $admin ? $admin->display_name : __( 'Unknown admin', 'subscriptionpro' ) ),
                    'action'     => esc_html( ucwords( str_replace( '_', ' ', (string) $log['action_type'] ) ) ),
                    'target'     => esc_html( ucfirst( (string) $log['target_type'] ) . ' #' . (int) $log['target_id'] ),
                    'created_at' => esc_html( $this->format_date_time( (string) $log['created_at'] ) ),
                ];
            }
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-admin-tools',
            'page_slug' => 'subscription-admin-tools',
            'class'     => 'subscriptionpro-subscription-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Subscription Admin Tools', 'subscriptionpro' ),
                'subtitle' => __( 'Create subscriptions manually, issue credits, import historical data, and review the admin audit trail from one control center.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-user-gear',
                'actions'  => [
                    $this->create_url_button( __( 'Create Subscription', 'subscriptionpro' ), $this->get_page_url( 'create-subscription' ), 'primary', 'fa-solid fa-user-plus' ),
                    $this->create_url_button( __( 'Import CSV', 'subscriptionpro' ), $this->get_page_url( 'subscription-import' ), 'secondary', 'fa-solid fa-file-import' ),
                    $this->create_url_button( __( 'Action Log', 'subscriptionpro' ), $this->get_page_url( 'subscription-admin-log' ), 'secondary', 'fa-solid fa-list-check' ),
                ],
            ],
            'data'      => $this->prepend_soft_gated_module_notice(
                'subscription_admin',
                __( 'Subscription Admin Tools', 'subscriptionpro' ),
                [
                    $preview_mode ? [
                        'type'       => 'alert-box',
                        'alert_type' => 'info',
                        'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                        'message'    => __( 'This admin-tools dashboard is showing sample operational data only. Activate Pro to access live imports, manual subscription actions, and the real audit trail.', 'subscriptionpro' ),
                    ] : null,
                    [
                    'type'  => 'section',
                    'title' => __( 'Power Tools Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-gauge-high',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Subscriptions', 'subscriptionpro' ), 'value' => count( $subscriptions ), 'icon' => 'fa-solid fa-users', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Plans', 'subscriptionpro' ), 'value' => count( $plans ), 'icon' => 'fa-solid fa-cubes-stacked', 'class' => 'secondary' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Invoices', 'subscriptionpro' ), 'value' => count( $invoices ), 'icon' => 'fa-solid fa-file-invoice-dollar', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Logged Admin Actions', 'subscriptionpro' ), 'value' => count( $logs ), 'icon' => 'fa-solid fa-list-check', 'class' => 'warning' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Tool Directory', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-compass-drafting',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Create Subscription', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-user-plus',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Grant access manually when a sale happens outside the normal checkout flow.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => sprintf( __( '%d manual subscriptions already exist in the system.', 'subscriptionpro' ), $manual_subscriptions ) ],
                                                ],
                                            ],
                                        ],
                                        'footer' => [
                                            'type'      => 'button-group',
                                            'alignment' => 'left',
                                            'buttons'   => [
                                                $this->create_url_button( __( 'Open Creator', 'subscriptionpro' ), $this->get_page_url( 'create-subscription' ), 'primary', 'fa-solid fa-user-plus' ),
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Import Historical Data', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-file-import',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use the CSV wizard when migrating from another billing system.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Dry-run validation is built in before the background import starts.', 'subscriptionpro' ) ],
                                                ],
                                            ],
                                        ],
                                        'footer' => [
                                            'type'      => 'button-group',
                                            'alignment' => 'left',
                                            'buttons'   => [
                                                $this->create_url_button( __( 'Open Import Wizard', 'subscriptionpro' ), $this->get_page_url( 'subscription-import' ), 'secondary', 'fa-solid fa-file-import' ),
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Audit & Corrections', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-clipboard-check',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => sprintf( __( '%d invoices are still in draft or open status and may need follow-up.', 'subscriptionpro' ), $draft_invoices ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Every manual create, import, and credit operation is logged for later review.', 'subscriptionpro' ) ],
                                                ],
                                            ],
                                        ],
                                        'footer' => [
                                            'type'      => 'button-group',
                                            'alignment' => 'left',
                                            'buttons'   => [
                                                $this->create_url_button( __( 'Open Action Log', 'subscriptionpro' ), $this->get_page_url( 'subscription-admin-log' ), 'secondary', 'fa-solid fa-list-check' ),
                                            ],
                                        ],
                                    ],
                                ],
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
                            'span'      => 7,
                            'component' => [
                                'type'  => 'card',
                                'title' => __( 'Recent Admin Actions', 'subscriptionpro' ),
                                'icon'  => 'fa-solid fa-clock-rotate-left',
                                'data'  => [
                                    [
                                        'type'        => 'data-table',
                                        'id'          => 'subscriptionpro-admin-tools-log',
                                        'columns'     => [
                                            'admin'      => [ 'title' => __( 'Admin', 'subscriptionpro' ) ],
                                            'action'     => [ 'title' => __( 'Action', 'subscriptionpro' ) ],
                                            'target'     => [ 'title' => __( 'Target', 'subscriptionpro' ) ],
                                            'created_at' => [ 'title' => __( 'Timestamp', 'subscriptionpro' ) ],
                                        ],
                                        'data'        => $recent_rows,
                                        'searchable'  => false,
                                        'pagination'  => [ 'enabled' => false ],
                                        'empty_state' => [ 'title' => __( 'No admin actions have been logged yet.', 'subscriptionpro' ) ],
                                    ],
                                ],
                            ],
                        ],
                        [
                            'span'      => 5,
                            'component' => [
                                'type'  => 'card',
                                'title' => __( 'Quick Credit Note', 'subscriptionpro' ),
                                'icon'  => 'fa-solid fa-receipt',
                                'data'  => [
                                    [
                                        'type'       => 'alert-box',
                                        'alert_type' => 'info',
                                        'title'      => __( 'Apply Credits Without Leaving This Screen', 'subscriptionpro' ),
                                        'message'    => __( 'Use this fast path for one-off service recoveries or manual balance adjustments. The credit is stored and applied automatically on the next payment.', 'subscriptionpro' ),
                                    ],
                                    [
                                        'type'  => 'number',
                                        'name'  => 'subscription_id',
                                        'label' => __( 'Subscription ID', 'subscriptionpro' ),
                                        'value' => '',
                                        'min'   => 1,
                                        'step'  => 1,
                                    ],
                                    [
                                        'type'        => 'number',
                                        'name'        => 'amount',
                                        'label'       => __( 'Credit Amount', 'subscriptionpro' ),
                                        'value'       => '',
                                        'min'         => 0.01,
                                        'step'        => 0.01,
                                        'description' => __( 'Enter the credit amount that should be carried forward to the next invoice.', 'subscriptionpro' ),
                                    ],
                                    [
                                        'type'        => 'textarea',
                                        'name'        => 'reason',
                                        'label'       => __( 'Reason', 'subscriptionpro' ),
                                        'value'       => '',
                                        'rows'        => 4,
                                        'description' => __( 'This note is stored against the generated credit invoice for later audit review.', 'subscriptionpro' ),
                                    ],
                                    [
                                        'type'       => 'alert-box',
                                        'alert_type' => 'warning',
                                        'title'      => __( 'Best For Service Recovery', 'subscriptionpro' ),
                                        'message'    => __( 'Use credits for goodwill adjustments or temporary outages. For long-term plan changes, update the subscription or issue a formal refund instead.', 'subscriptionpro' ),
                                    ],
                                ],
                                'footer' => [
                                    'type'      => 'button-group',
                                    'alignment' => 'left',
                                    'buttons'   => [
                                        $this->create_ajax_button(
                                            __( 'Issue Credit Note', 'subscriptionpro' ),
                                            'subscriptionpro_issue_credit_note',
                                            [],
                                            'primary',
                                            'fa-solid fa-receipt',
                                            __( 'Issue this credit note now?', 'subscriptionpro' )
                                        ),
                                    ],
                                ],
                            ],
                        ],
                    ],
                    ],
                ]
            ),
        ];
    }
}
