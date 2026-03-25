<?php
/**
 * Email log page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\email_notifications\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\email_notifications\db\EmailLogTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailLogPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : 'all';
        $search_email  = isset( $_GET['email'] ) ? sanitize_email( wp_unslash( (string) $_GET['email'] ) ) : '';
        $rows          = [];
        $log_table     = new EmailLogTable();
        $conditions    = 'all' !== $status_filter ? [ 'status' => $status_filter ] : [];
        $logs          = $log_table->find_where( $conditions, 500, 0 );
        $sent_count    = 0;
        $failed_count  = 0;
        $queued_count  = 0;

        foreach ( $logs as $log ) {
            $email_to = (string) ( $log['email_to'] ?? '' );

            if ( '' !== $search_email && false === stripos( $email_to, $search_email ) ) {
                continue;
            }

            $status = (string) ( $log['status'] ?? 'queued' );

            if ( 'sent' === $status ) {
                $sent_count++;
            } elseif ( 'failed' === $status ) {
                $failed_count++;
            } elseif ( 'queued' === $status ) {
                $queued_count++;
            }

            $rows[] = [
                'to'       => esc_html( $email_to ),
                'template' => esc_html( (string) ( $log['template_key'] ?? '' ) ),
                'subject'  => esc_html( (string) ( $log['subject'] ?? '' ) ),
                'status'   => [
                    'content' => esc_html( ucfirst( $status ) ),
                    'class'   => 'sent' === $status ? 'success' : ( 'failed' === $status ? 'danger' : 'warning' ),
                ],
                'sent_at'  => esc_html( (string) ( $log['sent_at'] ?: $log['created_at'] ) ),
                'error'    => esc_html( (string) ( $log['error_message'] ?? '' ) ),
                'actions'  => $this->build_actions( (int) $log['id'], $status ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-email-log',
            'page_slug' => 'email-log',
            'class'     => 'subscriptionpro-email-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Email Log', 'subscriptionpro' ),
                'subtitle' => __( 'Track every transactional email, review failures, and resend messages when a customer needs another copy.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-clock-rotate-left',
                'actions'  => [
                    $this->create_url_button( __( 'Templates', 'subscriptionpro' ), $this->get_page_url( 'email-templates' ), 'secondary', 'fa-solid fa-envelope-open-text' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Delivery Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Sent', 'subscriptionpro' ), 'value' => (string) $sent_count, 'icon' => 'fa-solid fa-circle-check' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Failed', 'subscriptionpro' ), 'value' => (string) $failed_count, 'icon' => 'fa-solid fa-circle-exclamation' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Queued', 'subscriptionpro' ), 'value' => (string) $queued_count, 'icon' => 'fa-solid fa-clock' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Filters', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-filter',
                    'data'  => [
                        [
                            'type'  => 'card',
                            'title' => __( 'Delivery Filters', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-sliders',
                            'data'  => [
                                [
                                    'type'    => 'select',
                                    'name'    => 'status',
                                    'label'   => __( 'Status', 'subscriptionpro' ),
                                    'value'   => $status_filter,
                                    'options' => [
                                        [ 'value' => 'all', 'label' => __( 'All', 'subscriptionpro' ) ],
                                        [ 'value' => 'sent', 'label' => __( 'Sent', 'subscriptionpro' ) ],
                                        [ 'value' => 'failed', 'label' => __( 'Failed', 'subscriptionpro' ) ],
                                        [ 'value' => 'queued', 'label' => __( 'Queued', 'subscriptionpro' ) ],
                                    ],
                                ],
                                [
                                    'type'        => 'text',
                                    'name'        => 'email',
                                    'label'       => __( 'Recipient Email', 'subscriptionpro' ),
                                    'value'       => $search_email,
                                    'placeholder' => __( 'customer@example.com', 'subscriptionpro' ),
                                ],
                                [
                                    'type'      => 'button-group',
                                    'alignment' => 'left',
                                    'buttons'   => [
                                        [
                                            'type'         => 'submit',
                                            'text'         => __( 'Apply Filters', 'subscriptionpro' ),
                                            'button_style' => 'primary',
                                            'icon'         => 'fa-solid fa-filter',
                                        ],
                                        $this->create_url_button(
                                            __( 'Reset', 'subscriptionpro' ),
                                            $this->get_page_url( 'email-log' ),
                                            'secondary',
                                            'fa-solid fa-rotate-left'
                                        ),
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Delivery History', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-list-check',
                    'data'  => [
                        [
                            'type'       => 'data-table',
                            'id'         => 'subscriptionpro-email-log-table',
                            'columns'    => [
                                'to'       => [ 'title' => __( 'To', 'subscriptionpro' ) ],
                                'template' => [ 'title' => __( 'Template', 'subscriptionpro' ) ],
                                'subject'  => [ 'title' => __( 'Subject', 'subscriptionpro' ) ],
                                'status'   => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                'sent_at'  => [ 'title' => __( 'Sent At', 'subscriptionpro' ) ],
                                'error'    => [ 'title' => __( 'Error', 'subscriptionpro' ) ],
                                'actions'  => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                            ],
                            'data'       => $rows,
                            'searchable' => false,
                            'pagination' => [ 'enabled' => false ],
                            'empty_state'=> [ 'title' => __( 'No email log entries match the current filters.', 'subscriptionpro' ) ],
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable'     => true,
                'id'         => 'subscriptionpro-email-log-filter-form',
                'ajax'       => false,
                'method'     => 'get',
                'action'     => $this->get_page_url( 'email-log' ),
                'attributes' => [
                    'novalidate' => 'novalidate',
                ],
            ],
        ];
    }

    private function build_actions( int $log_id, string $status ): array|string {
        if ( ! in_array( $status, [ 'failed', 'queued' ], true ) ) {
            return '—';
        }

        return $this->row_actions(
            [
                $this->create_ajax_button(
                    __( 'Resend', 'subscriptionpro' ),
                    'subscriptionpro_resend_email_log',
                    [ 'log_id' => $log_id ],
                    'secondary',
                    'fa-solid fa-rotate-right'
                ),
            ]
        );
    }
}
