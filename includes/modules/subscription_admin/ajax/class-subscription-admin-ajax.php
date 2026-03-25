<?php
/**
 * Subscription admin AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\subscription_admin\SubscriptionAdminModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriptionAdminAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    private const UPLOADS_OPTION = 'subscriptionpro_subscription_import_uploads';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_subscription_admin_user_search' => [ 'handler' => [ $this, 'handle_user_search' ], 'cap' => 'manage_options' ],
                'subscriptionpro_create_manual_subscription'     => [ 'handler' => [ $this, 'handle_create_subscription' ], 'cap' => 'manage_options' ],
                'subscriptionpro_issue_credit_note'              => [ 'handler' => [ $this, 'handle_issue_credit' ], 'cap' => 'manage_options' ],
                'subscriptionpro_upload_subscription_import'     => [ 'handler' => [ $this, 'handle_upload_import' ], 'cap' => 'manage_options' ],
                'subscriptionpro_dry_run_subscription_import'    => [ 'handler' => [ $this, 'handle_dry_run_import' ], 'cap' => 'manage_options' ],
                'subscriptionpro_start_subscription_import'      => [ 'handler' => [ $this, 'handle_start_import' ], 'cap' => 'manage_options' ],
                'subscriptionpro_get_subscription_import_status' => [ 'handler' => [ $this, 'handle_get_import_status' ], 'cap' => 'manage_options' ],
            ]
        );
    }

    public function handle_user_search(): void {
        $this->verify_cap( 'manage_options' );

        $term    = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['term'] ) ) : '';
        $results = [];

        if ( '' !== $term ) {
            $users = get_users(
                [
                    'search'         => '*' . $term . '*',
                    'search_columns' => [ 'user_login', 'user_email', 'display_name' ],
                    'number'         => 10,
                    'fields'         => [ 'ID', 'display_name', 'user_email' ],
                ]
            );

            foreach ( $users as $user ) {
                $results[] = [
                    'id'    => (int) $user->ID,
                    'label' => $user->display_name . ' <' . $user->user_email . '>',
                ];
            }
        }

        $this->send_success(
            [
                'message' => __( 'User search complete.', 'subscriptionpro' ),
                'results' => $results,
            ]
        );
    }

    public function handle_create_subscription(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'subscription_admin', __( 'Subscription Admin Tools', 'subscriptionpro' ), __( 'create subscriptions', 'subscriptionpro' ) );

        $module = $this->get_module();

        if ( ! $module ) {
            $this->send_error( __( 'Subscription admin module is not available.', 'subscriptionpro' ), 500, 'module_unavailable' );
        }

        $subscription_id = $module->creator()->create(
            [
                'user_id'        => isset( $_POST['subscription_admin_user_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_admin_user_id'] ) ) : 0,
                'plan_id'        => isset( $_POST['subscription_admin_plan_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_admin_plan_id'] ) ) : 0,
                'start_date'     => isset( $_POST['subscription_admin_start_date'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['subscription_admin_start_date'] ) ) : '',
                'end_date'       => isset( $_POST['subscription_admin_end_date'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['subscription_admin_end_date'] ) ) : '',
                'status'         => isset( $_POST['subscription_admin_status'] ) ? sanitize_key( wp_unslash( (string) $_POST['subscription_admin_status'] ) ) : 'active',
                'internal_notes' => isset( $_POST['subscription_admin_internal_notes'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['subscription_admin_internal_notes'] ) ) : '',
            ]
        );

        if ( $subscription_id <= 0 ) {
            $this->send_error( __( 'The manual subscription could not be created.', 'subscriptionpro' ), 400, 'create_failed' );
        }

        $this->send_success(
            [
                'message'         => __( 'Manual subscription created.', 'subscriptionpro' ),
                'subscription_id' => $subscription_id,
                'reset_form'      => 'subscriptionpro-create-subscription-form',
            ]
        );
    }

    public function handle_issue_credit(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'subscription_admin', __( 'Subscription Admin Tools', 'subscriptionpro' ), __( 'issue credit notes', 'subscriptionpro' ) );

        $module = $this->get_module();

        if ( ! $module ) {
            $this->send_error( __( 'Subscription admin module is not available.', 'subscriptionpro' ), 500, 'module_unavailable' );
        }

        $invoice_id = $module->credit_manager()->issue_credit(
            isset( $_POST['subscription_id'] ) ? absint( wp_unslash( (string) $_POST['subscription_id'] ) ) : 0,
            isset( $_POST['amount'] ) ? (float) wp_unslash( (string) $_POST['amount'] ) : 0,
            isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['reason'] ) ) : ''
        );

        if ( $invoice_id <= 0 ) {
            $this->send_error( __( 'The credit note could not be issued.', 'subscriptionpro' ), 400, 'credit_failed' );
        }

        $this->send_success(
            [
                'message'    => __( 'Credit note issued.', 'subscriptionpro' ),
                'invoice_id' => $invoice_id,
                'reload'     => 150,
            ]
        );
    }

    public function handle_upload_import(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'subscription_admin', __( 'Subscription Admin Tools', 'subscriptionpro' ), __( 'upload subscription imports', 'subscriptionpro' ) );

        if ( empty( $_FILES['subscription_csv']['name'] ) ) {
            $this->send_error( __( 'Please choose a CSV file first.', 'subscriptionpro' ), 400, 'missing_file' );
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        $upload = wp_handle_upload(
            $_FILES['subscription_csv'],
            [
                'test_form' => false,
                'mimes'     => [
                    'csv' => 'text/csv',
                    'txt' => 'text/plain',
                ],
            ]
        );

        if ( ! is_array( $upload ) || ! empty( $upload['error'] ) ) {
            $this->send_error( __( 'The CSV file could not be uploaded.', 'subscriptionpro' ), 400, 'upload_failed' );
        }

        $file_path = (string) ( $upload['file'] ?? '' );
        $token     = wp_generate_uuid4();
        $registry  = $this->get_upload_registry();
        $headers   = [];
        $preview   = [];

        if ( file_exists( $file_path ) ) {
            $handle = fopen( $file_path, 'rb' );

            if ( $handle ) {
                $headers = array_map( 'sanitize_text_field', (array) fgetcsv( $handle ) );

                for ( $i = 0; $i < 3; $i++ ) {
                    $row = fgetcsv( $handle );

                    if ( false === $row ) {
                        break;
                    }

                    $preview[] = $row;
                }

                fclose( $handle );
            }
        }

        $registry[ $token ] = [
            'file_path'   => $file_path,
            'created_at'  => current_time( 'mysql' ),
            'uploaded_by' => get_current_user_id(),
        ];

        update_option( self::UPLOADS_OPTION, $registry, false );

        $fields = [];

        if ( $this->get_module() ) {
            $fields = $this->get_module()->importer()->get_internal_fields();
        }

        $this->send_success(
            [
                'message' => __( 'CSV uploaded successfully.', 'subscriptionpro' ),
                'token'   => $token,
                'headers' => $headers,
                'preview' => $preview,
                'fields'  => $fields,
            ]
        );
    }

    public function handle_dry_run_import(): void {
        $this->verify_cap( 'manage_options' );

        $module    = $this->get_module();
        $token     = isset( $_POST['upload_token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['upload_token'] ) ) : '';
        $column_map = isset( $_POST['column_map'] ) ? (array) wp_unslash( $_POST['column_map'] ) : [];
        $path      = $this->get_uploaded_file_path( $token );

        if ( ! $module || ! $path ) {
            $this->send_error( __( 'The upload token is invalid or expired.', 'subscriptionpro' ), 400, 'invalid_upload' );
        }

        $summary = $module->importer()->dry_run( $path, $column_map );

        $this->send_success(
            [
                'message' => __( 'Dry run completed.', 'subscriptionpro' ),
                'summary' => $summary,
            ]
        );
    }

    public function handle_start_import(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'subscription_admin', __( 'Subscription Admin Tools', 'subscriptionpro' ), __( 'start subscription imports', 'subscriptionpro' ) );

        $module     = $this->get_module();
        $token      = isset( $_POST['upload_token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['upload_token'] ) ) : '';
        $column_map = isset( $_POST['column_map'] ) ? (array) wp_unslash( $_POST['column_map'] ) : [];
        $path       = $this->get_uploaded_file_path( $token );

        if ( ! $module || ! $path ) {
            $this->send_error( __( 'The upload token is invalid or expired.', 'subscriptionpro' ), 400, 'invalid_upload' );
        }

        $job_token = $module->importer()->create_job( $path, $column_map );
        wp_schedule_single_event( time() + 5, SubscriptionAdminModule::IMPORT_CRON_HOOK, [ $job_token ] );

        $this->send_success(
            [
                'message' => __( 'Background import started.', 'subscriptionpro' ),
                'token'   => $job_token,
            ]
        );
    }

    public function handle_get_import_status(): void {
        $this->verify_cap( 'manage_options' );

        $module = $this->get_module();
        $token  = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['token'] ) ) : '';

        if ( ! $module || '' === $token ) {
            $this->send_error( __( 'Import job token is missing.', 'subscriptionpro' ), 400, 'missing_token' );
        }

        $job = $module->importer()->get_job( $token );

        if ( ! $job ) {
            $this->send_error( __( 'Import job not found.', 'subscriptionpro' ), 404, 'job_not_found' );
        }

        $this->send_success(
            [
                'message' => __( 'Import status loaded.', 'subscriptionpro' ),
                'job'     => $job,
            ]
        );
    }

    private function get_module(): ?SubscriptionAdminModule {
        $module = $this->plugin->modules->get( 'subscription_admin' );

        return $module instanceof SubscriptionAdminModule ? $module : null;
    }

    private function get_upload_registry(): array {
        $registry = get_option( self::UPLOADS_OPTION, [] );

        return is_array( $registry ) ? $registry : [];
    }

    private function get_uploaded_file_path( string $token ): string {
        $registry = $this->get_upload_registry();

        return isset( $registry[ $token ]['file_path'] ) ? (string) $registry[ $token ]['file_path'] : '';
    }
}
