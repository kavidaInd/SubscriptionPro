<?php
/**
 * Email settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\email_notifications\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\email_notifications\EmailNotificationsModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailSettingsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings = $this->settings->get_module_settings( 'email' );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-email-settings',
            'page_slug' => 'email-settings',
            'class'     => 'subscriptionpro-email-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Email Settings', 'subscriptionpro' ),
                'subtitle' => __( 'Define sender identity, reply routing, and whether messages should send immediately or through the email queue.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-sliders',
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'identity' => [
                            'title' => __( 'Identity', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-at',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Sender Identity', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-envelope',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'From & Reply-To', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-user-pen',
                                            'data'  => [
                                                [ 'type' => 'text', 'name' => 'email_from_name', 'label' => __( 'From Name', 'subscriptionpro' ), 'value' => (string) ( $settings['email_from_name'] ?? EmailNotificationsModule::get_default_sender_name() ) ],
                                                [ 'type' => 'text', 'name' => 'email_from_email', 'label' => __( 'From Email', 'subscriptionpro' ), 'value' => (string) ( $settings['email_from_email'] ?? EmailNotificationsModule::get_default_sender_email() ) ],
                                                [ 'type' => 'text', 'name' => 'email_reply_to_email', 'label' => __( 'Reply-To Email', 'subscriptionpro' ), 'value' => (string) ( $settings['email_reply_to_email'] ?? EmailNotificationsModule::get_default_reply_to_email() ) ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'delivery' => [
                            'title' => __( 'Delivery', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-paper-plane',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Queue Controls', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-clock',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Delivery Settings', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-gears',
                                            'data'  => [
                                                [ 'type' => 'radio', 'name' => 'email_queue_method', 'label' => __( 'Queue Method', 'subscriptionpro' ), 'value' => (string) ( $settings['email_queue_method'] ?? 'direct' ), 'inline' => true, 'options' => [ [ 'value' => 'direct', 'label' => __( 'Direct', 'subscriptionpro' ) ], [ 'value' => 'queue', 'label' => __( 'Queue via Cron', 'subscriptionpro' ) ] ] ],
                                                [ 'type' => 'number', 'name' => 'email_queue_batch_size', 'label' => __( 'Queue Batch Size', 'subscriptionpro' ), 'value' => (int) ( $settings['email_queue_batch_size'] ?? 25 ), 'min' => 1, 'step' => 1 ],
                                            ],
                                        ],
                                        [
                                            'type'       => 'alert-box',
                                            'alert_type' => 'info',
                                            'title'      => __( 'SMTP Integration Note', 'subscriptionpro' ),
                                            'message'    => __( 'This module uses WordPress mail delivery, so any site-level SMTP plugin or host mail transport applies automatically. If you need provider-specific routing, configure it through your SMTP layer rather than inside this module.', 'subscriptionpro' ),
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
                'id'     => 'subscriptionpro-email-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_email_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Email Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
