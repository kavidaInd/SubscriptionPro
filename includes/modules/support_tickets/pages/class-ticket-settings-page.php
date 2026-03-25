<?php
/**
 * Ticket settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TicketSettingsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings = $this->settings->get_module_settings( 'support_tickets' );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-ticket-settings',
            'page_slug' => 'ticket-settings',
            'class'     => 'subscriptionpro-support-tickets-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Ticket Settings', 'subscriptionpro' ),
                'subtitle' => __( 'Control auto-close behavior, satisfaction capture, and the inboxes that should receive staff-side ticket notifications.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-sliders',
            ],
            'data'      => [
                [
                    'type'  => 'tabs',
                    'tabs'  => [
                        'automation' => [
                            'title' => __( 'Automation', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-robot',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Auto-Close Rules', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-hourglass-half',
                                    'data'  => [
                                        [ 'type' => 'toggle', 'name' => 'support_tickets_auto_close_enabled', 'label' => __( 'Enable Auto-Close', 'subscriptionpro' ), 'value' => ! empty( $settings['support_tickets_auto_close_enabled'] ) ],
                                        [ 'type' => 'number', 'name' => 'support_tickets_auto_close_days', 'label' => __( 'Default Auto-Close Days', 'subscriptionpro' ), 'value' => (int) ( $settings['support_tickets_auto_close_days'] ?? 7 ), 'min' => 1, 'step' => 1 ],
                                    ],
                                ],
                            ],
                        ],
                        'notifications' => [
                            'title' => __( 'Notifications', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-bell',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Staff Delivery', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-envelope',
                                    'data'  => [
                                        [ 'type' => 'toggle', 'name' => 'support_tickets_satisfaction_enabled', 'label' => __( 'Enable Satisfaction Capture', 'subscriptionpro' ), 'value' => ! empty( $settings['support_tickets_satisfaction_enabled'] ) ],
                                        [ 'type' => 'text', 'name' => 'support_tickets_notification_recipients', 'label' => __( 'Notification Recipients', 'subscriptionpro' ), 'value' => (string) ( $settings['support_tickets_notification_recipients'] ?? get_option( 'admin_email', '' ) ), 'description' => __( 'Comma-separated staff inboxes that should receive ticket notifications.', 'subscriptionpro' ) ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-ticket-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_ticket_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Ticket Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
