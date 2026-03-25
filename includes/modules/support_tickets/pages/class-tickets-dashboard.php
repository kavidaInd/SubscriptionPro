<?php
/**
 * Tickets dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\support_tickets\db\TicketCategoriesTable;
use SubscriptionPro\modules\support_tickets\db\TicketsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TicketsDashboard extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode = $this->is_soft_gated_module_preview( 'support_tickets' );
        $tickets      = $preview_mode ? [] : ( new TicketsTable() )->find_where( [], 300, 0 );
        $categories   = $preview_mode ? [] : ( new TicketCategoriesTable() )->find_where( [], 100, 0 );
        $open_count   = 0;
        $resolved_count = 0;
        $closed_count = 0;
        $first_times  = [];
        $satisfaction = [];
        $category_map = [];

        foreach ( $categories as $category ) {
            $category_map[ (int) $category['id'] ] = [
                'name'  => (string) $category['name'],
                'count' => 0,
            ];
        }

        foreach ( $tickets as $ticket ) {
            if ( in_array( (string) ( $ticket['status'] ?? '' ), [ 'open', 'waiting_on_staff', 'waiting_on_customer' ], true ) ) {
                $open_count++;
            } elseif ( 'resolved' === (string) ( $ticket['status'] ?? '' ) ) {
                $resolved_count++;
            } elseif ( 'closed' === (string) ( $ticket['status'] ?? '' ) ) {
                $closed_count++;
            }

            if ( ! empty( $ticket['first_response_at'] ) ) {
                $first_times[] = max( 0, strtotime( (string) $ticket['first_response_at'] ) - strtotime( (string) $ticket['created_at'] ) );
            }

            if ( ! empty( $ticket['satisfaction_score'] ) ) {
                $satisfaction[] = (float) $ticket['satisfaction_score'];
            }

            $category_id = (int) ( $ticket['category_id'] ?? 0 );

            if ( isset( $category_map[ $category_id ] ) ) {
                $category_map[ $category_id ]['count']++;
            }
        }

        $recent_rows = [];

        if ( $preview_mode ) {
            $open_count      = 12;
            $resolved_count  = 37;
            $closed_count    = 56;
            $first_times     = [ 1800, 2700, 2100 ];
            $satisfaction    = [ 4.8, 4.6, 4.9 ];
            $category_items  = [
                [ 'icon' => 'fa-solid fa-tag', 'text' => __( 'Billing (22)', 'subscriptionpro' ) ],
                [ 'icon' => 'fa-solid fa-tag', 'text' => __( 'Licensing (18)', 'subscriptionpro' ) ],
                [ 'icon' => 'fa-solid fa-tag', 'text' => __( 'Technical Support (11)', 'subscriptionpro' ) ],
            ];
            $category_chart_labels = [ __( 'Billing', 'subscriptionpro' ), __( 'Licensing', 'subscriptionpro' ), __( 'Technical', 'subscriptionpro' ) ];
            $category_chart_values = [ 22, 18, 11 ];
            $recent_rows = [
                [ 'ticket' => 'TKT-1042', 'subject' => __( 'Invoice mismatch', 'subscriptionpro' ), 'status' => [ 'content' => __( 'Open', 'subscriptionpro' ), 'class' => 'warning' ], 'updated' => __( 'Today 11:35 am', 'subscriptionpro' ), 'action' => '' ],
                [ 'ticket' => 'TKT-1038', 'subject' => __( 'License activation help', 'subscriptionpro' ), 'status' => [ 'content' => __( 'Resolved', 'subscriptionpro' ), 'class' => 'success' ], 'updated' => __( 'Today 09:10 am', 'subscriptionpro' ), 'action' => '' ],
                [ 'ticket' => 'TKT-1031', 'subject' => __( 'Webhook delivery failed', 'subscriptionpro' ), 'status' => [ 'content' => __( 'Closed', 'subscriptionpro' ), 'class' => 'secondary' ], 'updated' => __( 'Yesterday 6:45 pm', 'subscriptionpro' ), 'action' => '' ],
            ];
        } else {
            foreach ( array_slice( $tickets, 0, 10 ) as $ticket ) {
                $recent_rows[] = [
                    'ticket'     => esc_html( (string) ( $ticket['ticket_number'] ?? '' ) ),
                    'subject'    => esc_html( (string) ( $ticket['subject'] ?? '' ) ),
                    'status'     => [
                        'content' => esc_html( ucwords( str_replace( '_', ' ', (string) ( $ticket['status'] ?? 'open' ) ) ) ),
                        'class'   => $this->map_status_class( (string) ( $ticket['status'] ?? 'open' ) ),
                    ],
                    'updated'    => esc_html( $this->format_date_time( (string) ( $ticket['last_reply_at'] ?? $ticket['updated_at'] ?? '' ) ) ),
                    'action'     => $this->row_actions(
                        [
                            $this->create_url_button(
                                __( 'Open', 'subscriptionpro' ),
                                $this->get_page_url( 'ticket-detail', [ 'ticket_id' => (int) $ticket['id'] ] ),
                                'secondary',
                                'fa-solid fa-eye'
                            ),
                        ]
                    ),
                ];
            }
        }

        if ( ! isset( $category_items ) ) {
            $category_items = [];

            foreach ( array_values( $category_map ) as $category ) {
                $category_items[] = [
                    'icon' => 'fa-solid fa-tag',
                    'text' => sprintf(
                        '%s (%d)',
                        esc_html( $category['name'] ),
                        (int) $category['count']
                    ),
                ];
            }

            $category_chart_source = array_values(
                array_filter(
                    $category_map,
                    static fn( array $row ): bool => (int) ( $row['count'] ?? 0 ) > 0
                )
            );
            $category_chart_labels = array_map( static fn( array $row ): string => (string) $row['name'], $category_chart_source );
            $category_chart_values = array_map( static fn( array $row ): int => (int) $row['count'], $category_chart_source );
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-tickets-dashboard',
            'page_slug' => 'support-tickets-dashboard',
            'class'     => 'subscriptionpro-support-tickets-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Support Tickets', 'subscriptionpro' ),
                'subtitle' => __( 'Track queue health, reply speed, category load, and the latest customer conversations from a single workspace.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-life-ring',
                'actions'  => [
                    $this->create_url_button( __( 'Open Queue', 'subscriptionpro' ), $this->get_page_url( 'ticket-queue' ), 'primary', 'fa-solid fa-inbox' ),
                    $this->create_url_button( __( 'Manage Categories', 'subscriptionpro' ), $this->get_page_url( 'ticket-categories' ), 'secondary', 'fa-solid fa-tags' ),
                ],
            ],
            'data'      => $this->prepend_soft_gated_module_notice(
                'support_tickets',
                __( 'Support Tickets', 'subscriptionpro' ),
                [
                    $preview_mode ? [
                        'type'       => 'alert-box',
                        'alert_type' => 'info',
                        'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                        'message'    => __( 'This support dashboard is displaying sample queue data only. Activate Pro to access live tickets, response metrics, and category workload.', 'subscriptionpro' ),
                    ] : null,
                    [
                    'type'  => 'section',
                    'title' => __( 'Support Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Open Tickets', 'subscriptionpro' ), 'value' => $open_count, 'icon' => 'fa-solid fa-envelope-open-text', 'class' => 'warning' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Avg First Response', 'subscriptionpro' ), 'value' => ! empty( $first_times ) ? gmdate( 'H\h i\m', (int) floor( array_sum( $first_times ) / count( $first_times ) ) ) : __( 'N/A', 'subscriptionpro' ), 'icon' => 'fa-solid fa-stopwatch', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Satisfaction Score', 'subscriptionpro' ), 'value' => ! empty( $satisfaction ) ? number_format( array_sum( $satisfaction ) / count( $satisfaction ), 1 ) . '/5' : __( 'No ratings', 'subscriptionpro' ), 'icon' => 'fa-solid fa-face-smile', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Categories', 'subscriptionpro' ), 'value' => count( $categories ), 'icon' => 'fa-solid fa-tags', 'class' => 'secondary' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Ticket Visuals', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-pie',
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
                                        'title' => __( 'Queue Status Mix', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-pie',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'doughnut',
                                                'height'     => '260px',
                                                'labels'     => [
                                                    __( 'Open', 'subscriptionpro' ),
                                                    __( 'Resolved', 'subscriptionpro' ),
                                                    __( 'Closed', 'subscriptionpro' ),
                                                ],
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Tickets', 'subscriptionpro' ),
                                                        'data'            => [ $open_count, $resolved_count, $closed_count ],
                                                        'backgroundColor' => [ '#f59e0b', '#20a464', '#c8d3e3' ],
                                                        'borderWidth'     => 0,
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Category Load', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-column',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'bar',
                                                'height'     => '260px',
                                                'labels'     => ! empty( $category_chart_labels ) ? $category_chart_labels : [ __( 'No Categories', 'subscriptionpro' ) ],
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Tickets', 'subscriptionpro' ),
                                                        'data'            => ! empty( $category_chart_values ) ? $category_chart_values : [ 0 ],
                                                        'backgroundColor' => '#1f7ae0',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Queue Overview', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-table-list',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 8,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Latest Conversations', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-comments',
                                        'data'  => [
                                            [
                                                'type'        => 'data-table',
                                                'id'          => 'subscriptionpro-ticket-dashboard-table',
                                                'columns'     => [
                                                    'ticket'  => [ 'title' => __( 'Ticket', 'subscriptionpro' ) ],
                                                    'subject' => [ 'title' => __( 'Subject', 'subscriptionpro' ) ],
                                                    'status'  => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                    'updated' => [ 'title' => __( 'Last Update', 'subscriptionpro' ) ],
                                                    'action'  => [ 'title' => __( 'Action', 'subscriptionpro' ) ],
                                                ],
                                                'data'        => $recent_rows,
                                                'searchable'  => false,
                                                'pagination'  => [ 'enabled' => false ],
                                                'empty_state' => [ 'title' => __( 'No tickets exist yet.', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Tickets by Category', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-layer-group',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => ! empty( $category_items ) ? $category_items : [
                                                    [ 'icon' => 'fa-solid fa-circle-info', 'text' => __( 'No categories configured yet.', 'subscriptionpro' ) ],
                                                ],
                                            ],
                                        ],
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

    private function map_status_class( string $status ): string {
        switch ( $status ) {
            case 'resolved':
            case 'closed':
                return 'success';
            case 'waiting_on_customer':
                return 'info';
            case 'waiting_on_staff':
                return 'warning';
            default:
                return 'secondary';
        }
    }
}
