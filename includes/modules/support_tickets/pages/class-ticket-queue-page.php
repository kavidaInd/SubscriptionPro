<?php
/**
 * Ticket queue page.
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

class TicketQueuePage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $tickets       = ( new TicketsTable() )->find_where( [], 500, 0 );
        $categories    = ( new TicketCategoriesTable() )->find_where( [], 200, 0 );
        $category_names = [];
        $open_count      = 0;
        $waiting_count   = 0;
        $unassigned_count = 0;
        $stale_count     = 0;

        foreach ( $categories as $category ) {
            $category_names[ (int) $category['id'] ] = (string) $category['name'];
        }

        $rows = [];

        foreach ( $tickets as $ticket ) {
            $assignee = ! empty( $ticket['assigned_to'] ) ? get_userdata( (int) $ticket['assigned_to'] ) : null;
            $status   = (string) ( $ticket['status'] ?? 'open' );
            $updated  = ! empty( $ticket['last_reply_at'] ) ? strtotime( (string) $ticket['last_reply_at'] ) : 0;

            if ( in_array( $status, [ 'open', 'waiting_on_customer', 'waiting_on_staff' ], true ) ) {
                ++$open_count;
            }

            if ( in_array( $status, [ 'waiting_on_customer', 'waiting_on_staff' ], true ) ) {
                ++$waiting_count;
            }

            if ( ! $assignee ) {
                ++$unassigned_count;
            }

            if ( $updated > 0 && $updated < ( current_time( 'timestamp' ) - ( 2 * DAY_IN_SECONDS ) ) && ! in_array( $status, [ 'resolved', 'closed' ], true ) ) {
                ++$stale_count;
            }

            $rows[] = [
                'ticket'    => esc_html( (string) ( $ticket['ticket_number'] ?? '' ) ),
                'subject'   => esc_html( (string) ( $ticket['subject'] ?? '' ) ),
                'category'  => esc_html( $category_names[ (int) ( $ticket['category_id'] ?? 0 ) ] ?? __( 'General', 'subscriptionpro' ) ),
                'priority'  => esc_html( ucfirst( (string) ( $ticket['priority'] ?? 'normal' ) ) ),
                'status'    => [
                    'content' => esc_html( ucwords( str_replace( '_', ' ', $status ) ) ),
                    'class'   => $this->map_status_class( $status ),
                ],
                'assignee'  => esc_html( $assignee ? (string) $assignee->display_name : __( 'Unassigned', 'subscriptionpro' ) ),
                'updated'   => esc_html( $this->format_date_time( (string) ( $ticket['last_reply_at'] ?? '' ) ) ),
                'actions'   => $this->row_actions(
                    [
                        $this->create_url_button(
                            __( 'Review', 'subscriptionpro' ),
                            $this->get_page_url( 'ticket-detail', [ 'ticket_id' => (int) $ticket['id'] ] ),
                            'secondary',
                            'fa-solid fa-eye'
                        ),
                    ]
                ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-ticket-queue',
            'page_slug' => 'ticket-queue',
            'class'     => 'subscriptionpro-support-tickets-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Ticket Queue', 'subscriptionpro' ),
                'subtitle' => __( 'Filter the current workload, jump into ticket detail, and keep assignment and status transitions moving.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-inbox',
                'actions'  => [
                    $this->create_url_button( __( 'Categories', 'subscriptionpro' ), $this->get_page_url( 'ticket-categories' ), 'secondary', 'fa-solid fa-tags' ),
                    $this->create_url_button( __( 'Settings', 'subscriptionpro' ), $this->get_page_url( 'ticket-settings' ), 'secondary', 'fa-solid fa-sliders' ),
                    $this->create_url_button( __( 'Back to Dashboard', 'subscriptionpro' ), $this->get_page_url( 'support-tickets-dashboard' ), 'secondary', 'fa-solid fa-arrow-left' ),
                ],
            ],
            'data'      => array_values( array_filter( [
                [
                    'type'  => 'section',
                    'title' => __( 'Queue Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Open Tickets', 'subscriptionpro' ), 'value' => $open_count, 'icon' => 'fa-solid fa-inbox', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Waiting States', 'subscriptionpro' ), 'value' => $waiting_count, 'icon' => 'fa-solid fa-hourglass-half', 'class' => 'warning' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Unassigned', 'subscriptionpro' ), 'value' => $unassigned_count, 'icon' => 'fa-solid fa-user-slash', 'class' => 'secondary' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Stale > 48h', 'subscriptionpro' ), 'value' => $stale_count, 'icon' => 'fa-solid fa-triangle-exclamation', 'class' => $stale_count > 0 ? 'danger' : 'success' ] ],
                            ],
                        ],
                    ],
                ],
                ( $unassigned_count > 0 || $stale_count > 0 ) ? [
                    'type'       => 'alert-box',
                    'alert_type' => $stale_count > 0 ? 'warning' : 'info',
                    'title'      => __( 'Queue Needs Attention', 'subscriptionpro' ),
                    'message'    => sprintf(
                        /* translators: 1: unassigned count, 2: stale count */
                        __( '%1$d ticket(s) are unassigned and %2$d ticket(s) have been waiting for more than 48 hours. Review ownership and customer follow-up first.', 'subscriptionpro' ),
                        $unassigned_count,
                        $stale_count
                    ),
                ] : null,
                [
                    'type'  => 'section',
                    'title' => __( 'Queue Registry', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-table-list',
                    'data'  => [
                        [
                            'type'  => 'card',
                            'title' => __( 'All Tickets', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-comments',
                            'data'  => [
                                [
                                    'type'        => 'data-table',
                                    'id'          => 'subscriptionpro-ticket-queue-table',
                                    'columns'     => [
                                        'ticket'   => [ 'title' => __( 'Ticket', 'subscriptionpro' ) ],
                                        'subject'  => [ 'title' => __( 'Subject', 'subscriptionpro' ) ],
                                        'category' => [ 'title' => __( 'Category', 'subscriptionpro' ) ],
                                        'priority' => [ 'title' => __( 'Priority', 'subscriptionpro' ) ],
                                        'status'   => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                        'assignee' => [ 'title' => __( 'Assignee', 'subscriptionpro' ) ],
                                        'updated'  => [ 'title' => __( 'Updated', 'subscriptionpro' ) ],
                                        'actions'  => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                    ],
                                    'data'        => $rows,
                                    'searchable'  => true,
                                    'search_placeholder' => __( 'Search ticket numbers, subjects, categories, priorities, statuses, or assignees…', 'subscriptionpro' ),
                                    'pagination'  => [ 'enabled' => count( $rows ) > 25, 'page_size' => 25 ],
                                    'empty_state' => [ 'title' => __( 'The queue is empty.', 'subscriptionpro' ) ],
                                ],
                            ],
                        ],
                    ],
                ],
            ] ) ),
        ];
    }

    private function map_status_class( string $status ): string {
        return match ( $status ) {
            'resolved', 'closed' => 'success',
            'waiting_on_customer' => 'info',
            'waiting_on_staff' => 'warning',
            default => 'secondary',
        };
    }
}
