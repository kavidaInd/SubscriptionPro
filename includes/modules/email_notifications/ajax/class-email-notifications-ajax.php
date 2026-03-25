<?php
/**
 * Email notifications AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\email_notifications\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\email_notifications\EmailNotificationsModule;
use SubscriptionPro\modules\email_notifications\db\EmailLogTable;
use SubscriptionPro\modules\email_notifications\db\EmailTemplatesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailNotificationsAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_save_email_template'  => [ 'handler' => [ $this, 'handle_save_email_template' ], 'cap' => 'manage_options' ],
                'subscriptionpro_send_test_email'      => [ 'handler' => [ $this, 'handle_send_test_email' ], 'cap' => 'manage_options' ],
                'subscriptionpro_resend_email_log'     => [ 'handler' => [ $this, 'handle_resend_email_log' ], 'cap' => 'manage_options' ],
                'subscriptionpro_save_email_settings'  => [ 'handler' => [ $this, 'handle_save_email_settings' ], 'cap' => 'manage_options' ],
            ]
        );
    }

    public function handle_save_email_template(): void {
        $this->verify_cap( 'manage_options' );

        $table        = new EmailTemplatesTable();
        $template_key = isset( $_POST['template_key'] ) ? sanitize_key( wp_unslash( (string) $_POST['template_key'] ) ) : '';
        $existing     = '' !== $template_key ? $table->find_by_key( $template_key ) : null;
        $data         = [
            'template_key' => $template_key,
            'name'         => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '',
            'subject'      => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['subject'] ) ) : '',
            'body_html'    => isset( $_POST['body_html'] ) ? wp_kses_post( wp_unslash( (string) $_POST['body_html'] ) ) : '',
            'body_text'    => isset( $_POST['body_text'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['body_text'] ) ) : '',
            'is_active'    => ! empty( $_POST['is_active'] ),
            'metadata'     => [],
            'updated_at'   => current_time( 'mysql' ),
        ];

        if ( $existing ) {
            $table->update( (int) $existing['id'], $data );
        } else {
            $data['created_at'] = current_time( 'mysql' );
            $table->insert( $data );
        }

        $this->send_success(
            [
                'message' => __( 'Email template saved.', 'subscriptionpro' ),
                'reload'  => 150,
            ]
        );
    }

    public function handle_send_test_email(): void {
        $this->verify_cap( 'manage_options' );

        $template_key = isset( $_POST['template_key'] ) ? sanitize_key( wp_unslash( (string) $_POST['template_key'] ) ) : '';
        $user         = wp_get_current_user();
        $module       = $this->plugin->modules->get( 'email_notifications' );
        $result       = $module ? $module->send_template(
            $template_key,
            (int) $user->ID,
            [
                'subscriber_name'   => (string) $user->display_name,
                'subscriber_email'  => (string) $user->user_email,
                'plan_name'         => __( 'Sample Plan', 'subscriptionpro' ),
                'amount'            => '49.00',
                'currency'          => (string) $this->plugin->settings->get_option( 'billing_currency', 'USD' ),
                'next_billing_date' => gmdate( 'Y-m-d', time() + MONTH_IN_SECONDS ),
                'invoice_number'    => 'INV-TEST-0001',
                'invoice_url'       => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=invoices' ),
                'license_key'       => 'TEST23-EMAIL4-SEND56-DEMO78',
                'dashboard_url'     => admin_url( 'admin.php?page=subscriptionpro-dashboard' ),
                'cancellation_date' => gmdate( 'Y-m-d' ),
                'trial_end_date'    => gmdate( 'Y-m-d', time() + ( 7 * DAY_IN_SECONDS ) ),
            ],
            [
                'email_to'            => (string) $user->user_email,
                'ignore_preferences'  => true,
                'queue'               => false,
            ]
        ) : false;

        if ( ! $result ) {
            $this->send_error( __( 'Test email could not be sent.', 'subscriptionpro' ), 400, 'email_test_failed' );
        }

        $this->send_success(
            [
                'message' => __( 'Test email sent to your current admin address.', 'subscriptionpro' ),
            ]
        );
    }

    public function handle_resend_email_log(): void {
        $this->verify_cap( 'manage_options' );

        $log_id    = isset( $_POST['log_id'] ) ? absint( wp_unslash( (string) $_POST['log_id'] ) ) : 0;
        $log_table = new EmailLogTable();
        $log       = $log_table->find( $log_id );

        if ( ! $log ) {
            $this->send_error( __( 'Email log entry not found.', 'subscriptionpro' ), 404, 'email_log_not_found' );
        }

        $metadata = is_array( $log['metadata'] ?? null ) ? $log['metadata'] : [];
        $vars     = is_array( $metadata['variables'] ?? null ) ? $metadata['variables'] : [];
        $module   = $this->plugin->modules->get( 'email_notifications' );
        $result   = $module ? $module->send_template(
            (string) ( $log['template_key'] ?? '' ),
            (int) ( $log['user_id'] ?? 0 ),
            $vars,
            [
                'email_to'           => (string) ( $log['email_to'] ?? '' ),
                'ignore_preferences' => true,
                'queue'              => false,
            ]
        ) : false;

        if ( ! $result ) {
            $this->send_error( __( 'The email could not be resent.', 'subscriptionpro' ), 400, 'email_resend_failed' );
        }

        $this->send_success(
            [
                'message' => __( 'Email resend queued successfully.', 'subscriptionpro' ),
                'reload'  => 150,
            ]
        );
    }

    public function handle_save_email_settings(): void {
        $this->verify_cap( 'manage_options' );

        $from_name      = isset( $_POST['email_from_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['email_from_name'] ) ) : '';
        $from_email     = isset( $_POST['email_from_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email_from_email'] ) ) : '';
        $reply_to_email = isset( $_POST['email_reply_to_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email_reply_to_email'] ) ) : '';
        $queue_method   = isset( $_POST['email_queue_method'] ) ? sanitize_key( wp_unslash( (string) $_POST['email_queue_method'] ) ) : 'direct';

        if ( ! in_array( $queue_method, [ 'direct', 'queue' ], true ) ) {
            $queue_method = 'direct';
        }

        $settings = [
            'email_from_name'        => '' !== $from_name ? $from_name : EmailNotificationsModule::get_default_sender_name(),
            'email_from_email'       => '' !== $from_email ? $from_email : EmailNotificationsModule::get_default_sender_email(),
            'email_reply_to_email'   => '' !== $reply_to_email ? $reply_to_email : EmailNotificationsModule::get_default_reply_to_email(),
            'email_queue_method'     => $queue_method,
            'email_queue_batch_size' => isset( $_POST['email_queue_batch_size'] ) ? absint( wp_unslash( (string) $_POST['email_queue_batch_size'] ) ) : 25,
        ];

        $this->plugin->settings->save_module_settings( 'email', $settings );

        $this->send_success(
            [
                'message'       => __( 'Email settings saved.', 'subscriptionpro' ),
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:email-settings-saved',
                        'detail' => [ 'module' => 'email_notifications' ],
                    ],
                ],
            ]
        );
    }
}
