<?php
/**
 * Ticket AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\support_tickets\SupportTicketsModule;
use SubscriptionPro\modules\support_tickets\db\TicketCategoriesTable;
use SubscriptionPro\modules\support_tickets\db\TicketsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TicketAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_ticket_create'                => [ 'handler' => [ $this, 'handle_ticket_create' ], 'cap' => 'read' ],
                'subscriptionpro_ticket_get_list'              => [ 'handler' => [ $this, 'handle_ticket_get_list' ], 'cap' => 'read' ],
                'subscriptionpro_ticket_get_detail'            => [ 'handler' => [ $this, 'handle_ticket_get_detail' ], 'cap' => 'read' ],
                'subscriptionpro_ticket_add_reply'             => [ 'handler' => [ $this, 'handle_ticket_add_reply' ], 'cap' => 'read' ],
                'subscriptionpro_ticket_upload_attachment'     => [ 'handler' => [ $this, 'handle_ticket_upload_attachment' ], 'cap' => 'read' ],
                'subscriptionpro_ticket_get_portal'            => [ 'handler' => [ $this, 'handle_ticket_get_portal' ], 'cap' => 'read' ],
                'subscriptionpro_save_ticket_category'         => [ 'handler' => [ $this, 'handle_save_ticket_category' ], 'cap' => 'manage_options' ],
                'subscriptionpro_save_ticket_settings'         => [ 'handler' => [ $this, 'handle_save_ticket_settings' ], 'cap' => 'manage_options' ],
                'subscriptionpro_update_ticket_admin'          => [ 'handler' => [ $this, 'handle_update_ticket_admin' ], 'cap' => 'manage_options' ],
                'subscriptionpro_add_ticket_admin_reply'       => [ 'handler' => [ $this, 'handle_add_ticket_admin_reply' ], 'cap' => 'manage_options' ],
            ]
        );
    }

    public function handle_ticket_get_portal(): void {
        $user_id = $this->require_dashboard_user();
        $module  = $this->module();

        $this->send_success(
            [
                'message' => __( 'Support tickets loaded.', 'subscriptionpro' ),
                'html'    => $module->get_frontend()->render_portal( $user_id ),
            ]
        );
    }

    public function handle_ticket_create(): void {
        $user_id      = $this->require_dashboard_user();
        $this->require_module_write_access( 'support_tickets', __( 'Support Tickets', 'subscriptionpro' ), __( 'create tickets', 'subscriptionpro' ) );
        $attachment   = $this->upload_ticket_attachment();
        $attachments  = $attachment ? [ $attachment ] : [];
        $ticket_id    = $this->module()->get_manager()->create_ticket(
            $user_id,
            [
                'subject'     => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['subject'] ) ) : '',
                'message'     => isset( $_POST['message'] ) ? wp_kses_post( wp_unslash( (string) $_POST['message'] ) ) : '',
                'category_id' => isset( $_POST['category_id'] ) ? absint( wp_unslash( (string) $_POST['category_id'] ) ) : 0,
                'attachments' => $attachments,
            ]
        );

        if ( $ticket_id <= 0 ) {
            $this->send_error( __( 'The ticket could not be created.', 'subscriptionpro' ), 500, 'ticket_create_failed' );
        }

        $this->send_success(
            [
                'message'   => __( 'Ticket created successfully.', 'subscriptionpro' ),
                'reloadTab' => true,
            ]
        );
    }

    public function handle_ticket_get_list(): void {
        $user_id = $this->require_dashboard_user();
        $tickets = $this->module()->get_manager()->get_user_tickets( $user_id );

        $this->send_success(
            [
                'message' => __( 'Tickets loaded.', 'subscriptionpro' ),
                'items'   => $tickets,
            ]
        );
    }

    public function handle_ticket_get_detail(): void {
        $user_id   = $this->require_dashboard_user();
        $ticket_id = isset( $_POST['ticket_id'] ) ? absint( wp_unslash( (string) $_POST['ticket_id'] ) ) : 0;
        $ticket    = $this->module()->get_manager()->get_ticket( $ticket_id );

        if ( ! $ticket || (int) ( $ticket['user_id'] ?? 0 ) !== $user_id ) {
            $this->send_error( __( 'Ticket not found.', 'subscriptionpro' ), 404, 'ticket_not_found' );
        }

        $this->send_success(
            [
                'message' => __( 'Ticket detail loaded.', 'subscriptionpro' ),
                'html'    => $this->module()->get_frontend()->render_ticket_detail( $ticket, false ),
            ]
        );
    }

    public function handle_ticket_add_reply(): void {
        $user_id   = $this->require_dashboard_user();
        $this->require_module_write_access( 'support_tickets', __( 'Support Tickets', 'subscriptionpro' ), __( 'reply to tickets', 'subscriptionpro' ) );
        $ticket_id = isset( $_POST['ticket_id'] ) ? absint( wp_unslash( (string) $_POST['ticket_id'] ) ) : 0;
        $ticket    = $this->module()->get_manager()->get_ticket( $ticket_id );

        if ( ! $ticket || (int) ( $ticket['user_id'] ?? 0 ) !== $user_id ) {
            $this->send_error( __( 'Ticket not found.', 'subscriptionpro' ), 404, 'ticket_not_found' );
        }

        $reply_id = $this->module()->get_manager()->add_reply(
            $ticket_id,
            $user_id,
            isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( (string) $_POST['content'] ) ) : '',
            false,
            false
        );

        if ( $reply_id <= 0 ) {
            $this->send_error( __( 'The reply could not be added.', 'subscriptionpro' ), 500, 'ticket_reply_failed' );
        }

        $this->send_success(
            [
                'message' => __( 'Reply sent.', 'subscriptionpro' ),
                'reload'  => true,
            ]
        );
    }

    public function handle_ticket_upload_attachment(): void {
        $this->require_dashboard_user();
        $this->require_module_write_access( 'support_tickets', __( 'Support Tickets', 'subscriptionpro' ), __( 'upload ticket attachments', 'subscriptionpro' ) );
        $attachment = $this->upload_ticket_attachment();

        if ( empty( $attachment ) ) {
            $this->send_error( __( 'Attachment upload failed.', 'subscriptionpro' ), 400, 'attachment_failed' );
        }

        $this->send_success(
            [
                'message'    => __( 'Attachment uploaded.', 'subscriptionpro' ),
                'attachment' => $attachment,
            ]
        );
    }

    public function handle_save_ticket_category(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'support_tickets', __( 'Support Tickets', 'subscriptionpro' ), __( 'save ticket categories', 'subscriptionpro' ) );

        $category_id = isset( $_POST['category_id'] ) ? absint( wp_unslash( (string) $_POST['category_id'] ) ) : 0;
        $assignee_id = isset( $_POST['default_assignee'] ) ? absint( wp_unslash( (string) $_POST['default_assignee'] ) ) : 0;

        if ( $assignee_id > 0 && ! get_userdata( $assignee_id ) ) {
            $this->send_error( __( 'Please choose a valid default assignee.', 'subscriptionpro' ), 422, 'invalid_assignee' );
        }

        $saved_id    = $this->module()->get_manager()->save_category(
            [
                'name'             => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '',
                'default_assignee' => $assignee_id,
                'auto_close_days'  => isset( $_POST['auto_close_days'] ) ? absint( wp_unslash( (string) $_POST['auto_close_days'] ) ) : 0,
            ],
            $category_id
        );

        if ( $saved_id <= 0 ) {
            $this->send_error( __( 'The category could not be saved.', 'subscriptionpro' ), 500, 'category_save_failed' );
        }

        $this->send_success(
            [
                'message'     => __( 'Category saved.', 'subscriptionpro' ),
                'category_id' => $saved_id,
                'redirect'    => add_query_arg(
                    [
                        'page'        => 'subscriptionpro-dashboard',
                        'ug_page'     => 'ticket-categories',
                        'category_id' => $saved_id,
                    ],
                    admin_url( 'admin.php' )
                ),
            ]
        );
    }

    public function handle_save_ticket_settings(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'support_tickets', __( 'Support Tickets', 'subscriptionpro' ), __( 'save ticket settings', 'subscriptionpro' ) );

        $settings = [
            'support_tickets_auto_close_enabled'      => ! empty( $_POST['support_tickets_auto_close_enabled'] ),
            'support_tickets_auto_close_days'         => isset( $_POST['support_tickets_auto_close_days'] ) ? max( 1, absint( wp_unslash( (string) $_POST['support_tickets_auto_close_days'] ) ) ) : 7,
            'support_tickets_satisfaction_enabled'    => ! empty( $_POST['support_tickets_satisfaction_enabled'] ),
            'support_tickets_notification_recipients' => isset( $_POST['support_tickets_notification_recipients'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['support_tickets_notification_recipients'] ) ) : '',
        ];

        $this->plugin->settings->save_module_settings( 'support_tickets', $settings );

        $this->send_success(
            [
                'message'       => __( 'Ticket settings saved.', 'subscriptionpro' ),
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:tickets-settings-saved',
                        'detail' => [ 'module' => 'support_tickets' ],
                    ],
                ],
            ]
        );
    }

    public function handle_update_ticket_admin(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'support_tickets', __( 'Support Tickets', 'subscriptionpro' ), __( 'update tickets', 'subscriptionpro' ) );

        $ticket_id = isset( $_POST['ticket_id'] ) ? absint( wp_unslash( (string) $_POST['ticket_id'] ) ) : 0;
        $status    = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( (string) $_POST['status'] ) ) : '';
        $priority  = isset( $_POST['priority'] ) ? sanitize_key( wp_unslash( (string) $_POST['priority'] ) ) : '';
        $assignee  = isset( $_POST['assigned_to'] ) ? absint( wp_unslash( (string) $_POST['assigned_to'] ) ) : 0;
        $table     = new TicketsTable();
        $ticket    = $table->find( $ticket_id );

        if ( ! $ticket ) {
            $this->send_error( __( 'Ticket not found.', 'subscriptionpro' ), 404, 'ticket_not_found' );
        }

        if ( '' !== $status ) {
            $this->module()->get_manager()->update_status( $ticket_id, $status );
        }

        if ( $assignee > 0 && ! get_userdata( $assignee ) ) {
            $this->send_error( __( 'Please choose a valid assignee.', 'subscriptionpro' ), 422, 'invalid_assignee' );
        }

        if ( $assignee >= 0 ) {
            $this->module()->get_manager()->assign_ticket( $ticket_id, $assignee );
        }

        if ( '' !== $priority ) {
            $table->update(
                $ticket_id,
                [
                    'priority'   => $priority,
                    'updated_at' => current_time( 'mysql' ),
                ]
            );
        }

        $this->send_success(
            [
                'message' => __( 'Ticket updated.', 'subscriptionpro' ),
                'reload'  => 150,
            ]
        );
    }

    public function handle_add_ticket_admin_reply(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'support_tickets', __( 'Support Tickets', 'subscriptionpro' ), __( 'reply to tickets', 'subscriptionpro' ) );

        $ticket_id = isset( $_POST['ticket_id'] ) ? absint( wp_unslash( (string) $_POST['ticket_id'] ) ) : 0;
        $content   = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( (string) $_POST['content'] ) ) : '';
        $is_note   = ! empty( $_POST['is_note'] );

        if ( $is_note && ! current_user_can( 'manage_options' ) ) {
            $this->send_error( __( 'You are not allowed to add internal notes.', 'subscriptionpro' ), 403, 'forbidden_internal_note' );
        }

        $reply_id  = $this->module()->get_manager()->add_reply( $ticket_id, get_current_user_id(), $content, true, $is_note );

        if ( $reply_id <= 0 ) {
            $this->send_error( __( 'Reply could not be saved.', 'subscriptionpro' ), 500, 'ticket_reply_failed' );
        }

        $this->send_success(
            [
                'message' => $is_note ? __( 'Internal note added.', 'subscriptionpro' ) : __( 'Reply sent to subscriber.', 'subscriptionpro' ),
                'reload'  => 150,
            ]
        );
    }

    private function require_dashboard_user(): int {
        $this->verify_nonce_only();

        if ( ! is_user_logged_in() ) {
            $this->send_error( __( 'Please sign in to access tickets.', 'subscriptionpro' ), 403, 'login_required' );
        }

        return get_current_user_id();
    }

    private function upload_ticket_attachment(): array {
        if ( empty( $_FILES['attachment'] ) || ! is_array( $_FILES['attachment'] ) ) {
            return [];
        }

        $file = $_FILES['attachment'];

        if ( (int) ( $file['size'] ?? 0 ) > 5 * MB_IN_BYTES ) {
            return [];
        }

        $type = wp_check_filetype_and_ext( (string) ( $file['tmp_name'] ?? '' ), (string) ( $file['name'] ?? '' ) );
        $mime = (string) ( $type['type'] ?? '' );

        if ( '' === $mime || ! in_array( $mime, [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf' ], true ) ) {
            return [];
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        $overrides = [
            'test_form' => false,
            'mimes'     => [
                'jpg|jpeg' => 'image/jpeg',
                'png'      => 'image/png',
                'gif'      => 'image/gif',
                'webp'     => 'image/webp',
                'pdf'      => 'application/pdf',
            ],
        ];

        add_filter( 'upload_dir', [ $this, 'filter_ticket_upload_dir' ] );
        $uploaded = wp_handle_upload( $file, $overrides );
        remove_filter( 'upload_dir', [ $this, 'filter_ticket_upload_dir' ] );

        if ( ! empty( $uploaded['error'] ) || empty( $uploaded['url'] ) ) {
            return [];
        }

        return [
            'url'  => esc_url_raw( (string) $uploaded['url'] ),
            'name' => sanitize_file_name( (string) ( $uploaded['file'] ? basename( (string) $uploaded['file'] ) : (string) $file['name'] ) ),
            'type' => $mime,
            'size' => (int) ( $file['size'] ?? 0 ),
        ];
    }

    public function filter_ticket_upload_dir( array $dirs ): array {
        $subdir = '/plugin-tickets';

        $dirs['subdir'] = $subdir;
        $dirs['path']   = trailingslashit( $dirs['basedir'] ) . ltrim( $subdir, '/' );
        $dirs['url']    = trailingslashit( $dirs['baseurl'] ) . ltrim( $subdir, '/' );

        wp_mkdir_p( $dirs['path'] );

        return $dirs;
    }

    private function module(): SupportTicketsModule {
        return $this->plugin->modules->get( 'support_tickets' );
    }
}
