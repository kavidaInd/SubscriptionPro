<?php
/**
 * Ticket detail page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\support_tickets\TicketFrontend;
use SubscriptionPro\modules\support_tickets\TicketManager;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TicketDetailPage extends BasePage {

    private TicketManager $manager;

    private TicketFrontend $frontend;

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
        $module                  = $plugin->modules->get( 'support_tickets' );
        $this->manager           = $module->get_manager();
        $this->frontend          = $module->get_frontend();
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $ticket_id = isset( $_GET['ticket_id'] ) ? absint( wp_unslash( (string) $_GET['ticket_id'] ) ) : 0;
        $ticket    = $ticket_id > 0 ? $this->manager->get_ticket( $ticket_id ) : null;

        if ( ! $ticket ) {
            return [
                'type'      => 'page',
                'id'        => 'subscriptionpro-ticket-detail-missing',
                'page_slug' => 'ticket-detail',
                'class'     => 'subscriptionpro-support-tickets-admin subscriptionpro-page-no-sidebar',
                'header'    => [
                    'title' => __( 'Ticket Detail', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-comments',
                ],
                'data'      => [
                    [
                        'type'       => 'alert-box',
                        'alert_type' => 'warning',
                        'title'      => __( 'Ticket not found', 'subscriptionpro' ),
                        'message'    => __( 'Select a ticket from the queue to open its conversation workspace.', 'subscriptionpro' ),
                    ],
                ],
            ];
        }

        $customer = $ticket['customer'] ?? null;
        $subscription = is_array( $ticket['subscription'] ?? null ) ? $ticket['subscription'] : null;
        $assignee_options = $this->assignee_options();

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-ticket-detail',
            'page_slug' => 'ticket-detail',
            'class'     => 'subscriptionpro-support-tickets-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => sprintf( __( 'Ticket %s', 'subscriptionpro' ), (string) ( $ticket['ticket_number'] ?? '' ) ),
                'subtitle' => (string) ( $ticket['subject'] ?? '' ),
                'icon'     => 'fa-solid fa-comments',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Queue', 'subscriptionpro' ), $this->get_page_url( 'ticket-queue' ), 'secondary', 'fa-solid fa-arrow-left' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Conversation', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-comment-dots',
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
                                        'title' => __( 'Reply Thread', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-comments',
                                        'data'  => [
                                            [
                                                'type' => 'html',
                                                'html' => $this->frontend->render_ticket_detail( $ticket, true ),
                                            ],
                                            [
                                                'type'        => 'textarea',
                                                'name'        => 'content',
                                                'label'       => __( 'Reply to subscriber', 'subscriptionpro' ),
                                                'placeholder' => __( 'Write your reply…', 'subscriptionpro' ),
                                                'rows'        => 5,
                                                'required'    => true,
                                                'value'       => '',
                                            ],
                                            [
                                                'type'    => 'button-group',
                                                'buttons' => [
                                                    $this->create_ajax_button(
                                                        __( 'Send Reply', 'subscriptionpro' ),
                                                        'subscriptionpro_add_ticket_admin_reply',
                                                        [ 'ticket_id' => (int) $ticket['id'], 'is_note' => 0 ],
                                                        'primary',
                                                        'fa-solid fa-reply'
                                                    ),
                                                    $this->create_ajax_button(
                                                        __( 'Add Internal Note', 'subscriptionpro' ),
                                                        'subscriptionpro_add_ticket_admin_reply',
                                                        [ 'ticket_id' => (int) $ticket['id'], 'is_note' => 1 ],
                                                        'secondary',
                                                        'fa-solid fa-note-sticky'
                                                    ),
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Ticket Controls', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-sliders',
                                        'data'  => [
                                            [ 'type' => 'select', 'name' => 'status', 'label' => __( 'Status', 'subscriptionpro' ), 'value' => (string) ( $ticket['status'] ?? 'open' ), 'options' => $this->status_options() ],
                                            [ 'type' => 'select', 'name' => 'priority', 'label' => __( 'Priority', 'subscriptionpro' ), 'value' => (string) ( $ticket['priority'] ?? 'normal' ), 'options' => $this->priority_options() ],
                                            [ 'type' => 'select', 'name' => 'assigned_to', 'label' => __( 'Assigned To', 'subscriptionpro' ), 'value' => (string) (int) ( $ticket['assigned_to'] ?? 0 ), 'options' => $assignee_options ],
                                            $this->create_ajax_button( __( 'Update Ticket', 'subscriptionpro' ), 'subscriptionpro_update_ticket_admin', [ 'ticket_id' => (int) $ticket['id'] ], 'primary', 'fa-solid fa-floppy-disk' ),
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Subscriber Profile', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-user',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-user', 'text' => $customer ? (string) $customer->display_name : __( 'Unknown subscriber', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-envelope', 'text' => $customer ? (string) $customer->user_email : __( 'No email available', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-calendar', 'text' => sprintf( __( 'Created %s', 'subscriptionpro' ), $this->format_date_time( (string) ( $ticket['created_at'] ?? '' ) ) ) ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Active Subscription', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-repeat',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => $subscription ? [
                                                    [ 'icon' => 'fa-solid fa-circle-check', 'text' => sprintf( __( 'Status: %s', 'subscriptionpro' ), (string) $subscription['status'] ) ],
                                                    [ 'icon' => 'fa-solid fa-calendar-days', 'text' => sprintf( __( 'Period ends: %s', 'subscriptionpro' ), (string) ( $subscription['current_period_end'] ?: __( 'N/A', 'subscriptionpro' ) ) ) ],
                                                ] : [
                                                    [ 'icon' => 'fa-solid fa-circle-info', 'text' => __( 'No active subscription is linked to this subscriber right now.', 'subscriptionpro' ) ],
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
        ];
    }

    private function status_options(): array {
        return [
            [ 'value' => 'open', 'label' => __( 'Open', 'subscriptionpro' ) ],
            [ 'value' => 'waiting_on_staff', 'label' => __( 'Waiting on Staff', 'subscriptionpro' ) ],
            [ 'value' => 'waiting_on_customer', 'label' => __( 'Waiting on Customer', 'subscriptionpro' ) ],
            [ 'value' => 'resolved', 'label' => __( 'Resolved', 'subscriptionpro' ) ],
            [ 'value' => 'closed', 'label' => __( 'Closed', 'subscriptionpro' ) ],
        ];
    }

    private function priority_options(): array {
        return [
            [ 'value' => 'low', 'label' => __( 'Low', 'subscriptionpro' ) ],
            [ 'value' => 'normal', 'label' => __( 'Normal', 'subscriptionpro' ) ],
            [ 'value' => 'high', 'label' => __( 'High', 'subscriptionpro' ) ],
            [ 'value' => 'urgent', 'label' => __( 'Urgent', 'subscriptionpro' ) ],
        ];
    }

    private function assignee_options(): array {
        $options = [
            [
                'value' => '0',
                'label' => __( 'Unassigned', 'subscriptionpro' ),
            ],
        ];

        foreach ( get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] ) as $user ) {
            $options[] = [
                'value' => (string) (int) $user->ID,
                'label' => sprintf(
                    '%1$s (%2$s)',
                    (string) $user->display_name,
                    (string) $user->user_email
                ),
            ];
        }

        return $options;
    }
}
