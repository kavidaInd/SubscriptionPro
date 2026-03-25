<?php
/**
 * Email templates page.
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

class EmailTemplatesPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $module              = $this->plugin->modules->get( 'email_notifications' );
        $templates           = $module ? $module->get_template_engine()->get_all_templates() : [];
        $log_table           = new EmailLogTable();
        $logs                = $log_table->find_where( [], 500, 0 );
        $selected_key        = isset( $_GET['template_key'] ) ? sanitize_key( wp_unslash( (string) $_GET['template_key'] ) ) : 'subscription_welcome';
        $selected_template   = $templates[ $selected_key ] ?? reset( $templates );
        $template_options    = [];
        $rows                = [];
        $custom_count        = 0;
        $active_count        = 0;
        $sent_today          = 0;
        $queued_count        = 0;
        $inactive_count      = 0;

        foreach ( $templates as $template_key => $template ) {
            $template_options[] = [
                'value' => (string) $template_key,
                'label' => (string) ( $template['name'] ?? $template_key ),
            ];

            if ( ! empty( $template['is_custom'] ) ) {
                $custom_count++;
            }

            if ( ! array_key_exists( 'is_active', $template ) || ! empty( $template['is_active'] ) ) {
                $active_count++;
            } else {
                $inactive_count++;
            }

            $rows[] = [
                'name'    => [
                    'content' => esc_html( (string) ( $template['name'] ?? $template_key ) ),
                    'meta'    => esc_html( $template_key ),
                ],
                'subject' => esc_html( (string) ( $template['subject'] ?? '' ) ),
                'source'  => esc_html( ! empty( $template['is_custom'] ) ? __( 'Custom Override', 'subscriptionpro' ) : __( 'Bundled Default', 'subscriptionpro' ) ),
                'status'  => [
                    'content' => ! empty( $template['is_active'] ) || ! array_key_exists( 'is_active', $template ) ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ),
                    'class'   => ! empty( $template['is_active'] ) || ! array_key_exists( 'is_active', $template ) ? 'success' : 'warning',
                ],
                'actions' => $this->build_actions( (string) $template_key ),
            ];
        }

        foreach ( $logs as $log ) {
            $created_at = ! empty( $log['created_at'] ) ? strtotime( (string) $log['created_at'] ) : 0;

            if ( 'queued' === (string) ( $log['status'] ?? '' ) ) {
                $queued_count++;
            }

            if ( 'sent' === (string) ( $log['status'] ?? '' ) && gmdate( 'Y-m-d', $created_at ) === gmdate( 'Y-m-d' ) ) {
                $sent_today++;
            }
        }

        if ( ! is_array( $selected_template ) ) {
            $selected_template = [
                'template_key' => 'subscription_welcome',
                'name'         => __( 'Subscription Welcome', 'subscriptionpro' ),
                'subject'      => '',
                'body_html'    => '',
                'body_text'    => '',
            ];
        }

        $variable_items = [];

        if ( $module ) {
            foreach ( $module->get_template_engine()->get_available_variables() as $variable ) {
                $variable_items[] = [
                    'icon' => 'fa-solid fa-code',
                    'text' => $variable,
                ];
            }
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-email-templates',
            'page_slug' => 'email-templates',
            'class'     => 'subscriptionpro-email-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Email Templates', 'subscriptionpro' ),
                'subtitle' => __( 'Manage transactional email content, preview template coverage, send test emails, and keep your notification system consistent across subscriptions and licenses.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-envelope-open-text',
                'actions'  => [
                    $this->create_ajax_button( __( 'Send Test Email', 'subscriptionpro' ), 'subscriptionpro_send_test_email', [ 'template_key' => (string) ( $selected_template['template_key'] ?? 'subscription_welcome' ) ], 'secondary', 'fa-solid fa-paper-plane' ),
                    $this->create_url_button( __( 'Delivery Log', 'subscriptionpro' ), $this->get_page_url( 'email-log' ), 'secondary', 'fa-solid fa-clock-rotate-left' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Notification Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 7,
                                    'component' => [
                                        'type'    => 'grid',
                                        'columns' => 12,
                                        'gap'     => '16px',
                                        'items'   => [
                                            [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Templates', 'subscriptionpro' ), 'value' => (string) count( $templates ), 'icon' => 'fa-solid fa-envelope' ] ],
                                            [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active Templates', 'subscriptionpro' ), 'value' => (string) $active_count, 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                            [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Custom Overrides', 'subscriptionpro' ), 'value' => (string) $custom_count, 'icon' => 'fa-solid fa-pen-ruler', 'class' => 'info' ] ],
                                            [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Sent Today', 'subscriptionpro' ), 'value' => (string) $sent_today, 'icon' => 'fa-solid fa-paper-plane', 'class' => 'secondary' ] ],
                                            [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Queued', 'subscriptionpro' ), 'value' => (string) $queued_count, 'icon' => 'fa-solid fa-clock', 'class' => 'warning' ] ],
                                            [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Inactive', 'subscriptionpro' ), 'value' => (string) $inactive_count, 'icon' => 'fa-solid fa-ban', 'class' => $inactive_count > 0 ? 'danger' : 'success' ] ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 5,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Template Coverage', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-pie',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'doughnut',
                                                'height'     => '240px',
                                                'labels'     => [
                                                    __( 'Active', 'subscriptionpro' ),
                                                    __( 'Inactive', 'subscriptionpro' ),
                                                    __( 'Custom Overrides', 'subscriptionpro' ),
                                                    __( 'Bundled Defaults', 'subscriptionpro' ),
                                                ],
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Templates', 'subscriptionpro' ),
                                                        'data'            => [ $active_count, $inactive_count, $custom_count, max( 0, count( $templates ) - $custom_count ) ],
                                                        'backgroundColor' => [ '#20a464', '#e25c5c', '#1f7ae0', '#9cb7d8' ],
                                                        'borderWidth'     => 0,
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
                    'type' => 'tabs',
                    'tabs' => [
                        'editor' => [
                            'title' => __( 'Template Editor', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-pen-to-square',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Edit Template', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-sliders',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Template Content', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-envelope-open',
                                            'data'  => [
                                                [
                                                    'type'       => 'alert-box',
                                                    'alert_type' => 'info',
                                                    'title'      => __( 'Editing Guidance', 'subscriptionpro' ),
                                                    'message'    => __( 'Keep subjects short and use test sends after each major change. Critical billing and dunning templates should remain enabled so payment events continue to reach customers.', 'subscriptionpro' ),
                                                ],
                                                [ 'type' => 'select', 'name' => 'template_key', 'label' => __( 'Template Key', 'subscriptionpro' ), 'value' => (string) ( $selected_template['template_key'] ?? 'subscription_welcome' ), 'options' => $template_options ],
                                                [ 'type' => 'text', 'name' => 'name', 'label' => __( 'Template Name', 'subscriptionpro' ), 'value' => (string) ( $selected_template['name'] ?? '' ) ],
                                                [ 'type' => 'text', 'name' => 'subject', 'label' => __( 'Subject', 'subscriptionpro' ), 'value' => (string) ( $selected_template['subject'] ?? '' ), 'required' => true ],
                                                [ 'type' => 'textarea', 'name' => 'body_html', 'label' => __( 'HTML Body', 'subscriptionpro' ), 'value' => (string) ( $selected_template['body_html'] ?? '' ), 'rows' => 14 ],
                                                [ 'type' => 'textarea', 'name' => 'body_text', 'label' => __( 'Plain Text Body', 'subscriptionpro' ), 'value' => (string) ( $selected_template['body_text'] ?? '' ), 'rows' => 10 ],
                                                [ 'type' => 'toggle', 'name' => 'is_active', 'label' => __( 'Template Active', 'subscriptionpro' ), 'value' => ! empty( $selected_template['is_active'] ) || ! array_key_exists( 'is_active', $selected_template ) ],
                                            ],
                                        ],
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Variable Reference', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-brackets-curly',
                                            'data'  => [
                                                [
                                                    'type'  => 'list',
                                                    'items' => $variable_items,
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'registry' => [
                            'title' => __( 'Template Registry', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Available Templates', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-list-check',
                                    'data'  => [
                                        [
                                            'type'       => 'data-table',
                                            'id'         => 'subscriptionpro-email-template-table',
                                            'columns'    => [
                                                'name'    => [ 'title' => __( 'Template', 'subscriptionpro' ) ],
                                                'subject' => [ 'title' => __( 'Subject', 'subscriptionpro' ) ],
                                                'source'  => [ 'title' => __( 'Source', 'subscriptionpro' ) ],
                                                'status'  => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'actions' => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $rows,
                                            'searchable' => true,
                                            'search_placeholder' => __( 'Search templates by name, key, subject, source, or status…', 'subscriptionpro' ),
                                            'pagination' => [ 'enabled' => count( $rows ) > 10, 'page_size' => 10 ],
                                            'empty_state'=> [ 'title' => __( 'No email templates are available yet.', 'subscriptionpro' ) ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-email-template-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_email_template',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Template', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }

    private function build_actions( string $template_key ): array {
        return $this->row_actions(
            [
                $this->create_url_button(
                    __( 'Edit', 'subscriptionpro' ),
                    $this->get_page_url( 'email-templates', [ 'template_key' => $template_key ] ),
                    'secondary',
                    'fa-solid fa-pen-to-square'
                ),
                $this->create_ajax_button(
                    __( 'Send Test', 'subscriptionpro' ),
                    'subscriptionpro_send_test_email',
                    [ 'template_key' => $template_key ],
                    'secondary',
                    'fa-solid fa-paper-plane'
                ),
            ]
        );
    }
}
