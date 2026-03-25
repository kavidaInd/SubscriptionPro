<?php
/**
 * Admin action log page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\subscription_admin\db\AdminActionLogsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AdminActionLogPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $logs = ( new AdminActionLogsTable() )->find_where( [], 300, 0 );
        $rows = [];

        foreach ( $logs as $log ) {
            $admin   = get_userdata( (int) $log['admin_user_id'] );
            $details = wp_json_encode( $log['details'], JSON_UNESCAPED_SLASHES );

            $rows[] = [
                'admin'      => esc_html( $admin ? $admin->display_name : __( 'Unknown admin', 'subscriptionpro' ) ),
                'action'     => esc_html( ucwords( str_replace( '_', ' ', (string) $log['action_type'] ) ) ),
                'target'     => esc_html( ucfirst( (string) $log['target_type'] ) . ' #' . (int) $log['target_id'] ),
                'details'    => esc_html( mb_strimwidth( (string) $details, 0, 120, '…' ) ),
                'created_at' => esc_html( $this->format_date_time( (string) $log['created_at'] ) ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-admin-action-log',
            'page_slug' => 'subscription-admin-log',
            'class'     => 'subscriptionpro-subscription-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Admin Action Log', 'subscriptionpro' ),
                'subtitle' => __( 'Review manual subscriptions, credit notes, and background import activity performed from the Subscription Admin workspace.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-list-check',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Tools', 'subscriptionpro' ), $this->get_page_url( 'subscription-admin-tools' ), 'secondary', 'fa-solid fa-arrow-left' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Audit Registry', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-table-list',
                    'data'  => [
                        [
                            'type'  => 'card',
                            'title' => __( 'Logged Actions', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-shield-halved',
                            'data'  => [
                                [
                                    'type'        => 'data-table',
                                    'id'          => 'subscriptionpro-admin-action-log-table',
                                    'columns'     => [
                                        'admin'      => [ 'title' => __( 'Admin', 'subscriptionpro' ) ],
                                        'action'     => [ 'title' => __( 'Action', 'subscriptionpro' ) ],
                                        'target'     => [ 'title' => __( 'Target', 'subscriptionpro' ) ],
                                        'details'    => [ 'title' => __( 'Details', 'subscriptionpro' ) ],
                                        'created_at' => [ 'title' => __( 'Timestamp', 'subscriptionpro' ) ],
                                    ],
                                    'data'        => $rows,
                                    'searchable'  => true,
                                    'pagination'  => [ 'enabled' => true, 'per_page' => 25 ],
                                    'empty_state' => [ 'title' => __( 'No admin actions have been logged yet.', 'subscriptionpro' ) ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
