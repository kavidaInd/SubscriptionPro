<?php
/**
 * Email notifications module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\email_notifications;

use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\email_notifications\ajax\EmailNotificationsAjax;
use SubscriptionPro\modules\email_notifications\db\EmailLogTable;
use SubscriptionPro\modules\email_notifications\pages\EmailLogPage;
use SubscriptionPro\modules\email_notifications\pages\EmailSettingsPage;
use SubscriptionPro\modules\email_notifications\pages\EmailTemplatesPage;
use SubscriptionPro\modules\email_notifications\schema\EmailNotificationsSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailNotificationsModule extends AbstractModule {

    private ?EmailTemplateEngine $template_engine = null;

    private ?EmailPreferences $preferences = null;

    private ?EmailTemplatesPage $templates_page = null;

    private ?EmailLogPage $log_page = null;

    private ?EmailSettingsPage $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'email_', 'email' );
    }

    public function get_id(): string {
        return 'email_notifications';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new EmailNotificationsSchema() );
        }

        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'email', 'email_', $this->get_settings_schema() );
        }

        add_action( 'subscriptionpro/mail/send', [ $this, 'handle_send_action' ], 10, 4 );
        add_filter( 'cron_schedules', [ $this, 'register_cron_schedule' ] );
        add_action( 'wp_loaded', [ $this, 'register_cron_jobs' ] );
        add_action( 'subscriptionpro_email_notifications_process_queue', [ $this, 'process_queue' ] );
        add_action( BillingCoreModule::CRON_HOOK, [ $this, 'send_renewal_reminders' ] );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 160, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );

        foreach ( $this->get_event_template_map() as $hook => $template_key ) {
            add_action(
                $hook,
                function ( ...$args ) use ( $template_key ): void {
                    $this->dispatch_template_from_event( $template_key, $args );
                },
                10,
                5
            );
        }

        ( new EmailNotificationsAjax( $this->plugin ) )->register();
    }

    public function handle_send_action( string $template_key, int $user_id = 0, array $vars = [], array $options = [] ): void {
        $this->send_template( $template_key, $user_id, $vars, $options );
    }

    public function send_template( string $template_key, int $user_id = 0, array $vars = [], array $options = [] ): bool {
        $template_key = $this->resolve_template_alias( sanitize_key( $template_key ) );

        if ( '' === $template_key ) {
            return false;
        }

        $vars      = array_merge( $this->build_base_variables( $user_id ), $vars );
        $email_to  = (string) ( $options['email_to'] ?? $vars['subscriber_email'] ?? '' );
        $queue     = ! empty( $options['queue'] ) || 'queue' === (string) $this->plugin->settings->get_option( 'email_queue_method', 'direct' );
        $template  = $this->get_template_engine()->render( $template_key, $vars );

        if ( '' === $email_to || '' === $template['subject'] || '' === $template['html'] ) {
            return false;
        }

        if ( ! empty( $user_id ) && empty( $options['ignore_preferences'] ) && ! $this->get_preferences()->can_send( $user_id, $template_key ) ) {
            return false;
        }

        if ( $queue ) {
            return $this->queue_email( $template_key, $user_id, $email_to, $template, $vars );
        }

        return $this->send_rendered_email( $template_key, $user_id, $email_to, $template, $vars );
    }

    public function register_cron_schedule( array $schedules ): array {
        if ( ! isset( $schedules['subscriptionpro_five_minutes'] ) ) {
            $schedules['subscriptionpro_five_minutes'] = [
                'interval' => 5 * MINUTE_IN_SECONDS,
                'display'  => __( 'Every 5 Minutes', 'subscriptionpro' ),
            ];
        }

        return $schedules;
    }

    public function register_cron_jobs(): void {
        if ( ! wp_next_scheduled( 'subscriptionpro_email_notifications_process_queue' ) ) {
            wp_schedule_event( time() + MINUTE_IN_SECONDS, 'subscriptionpro_five_minutes', 'subscriptionpro_email_notifications_process_queue' );
        }
    }

    public function process_queue(): void {
        $log_table = new EmailLogTable();
        $batch     = max( 1, (int) $this->plugin->settings->get_option( 'email_queue_batch_size', 25 ) );
        $queue     = $log_table->find_where( [ 'status' => 'queued' ], $batch, 0 );

        foreach ( $queue as $item ) {
            $metadata = is_array( $item['metadata'] ?? null ) ? $item['metadata'] : [];
            $template = [
                'subject' => (string) ( $metadata['subject'] ?? $item['subject'] ?? '' ),
                'html'    => (string) ( $metadata['html'] ?? '' ),
                'text'    => (string) ( $metadata['text'] ?? '' ),
            ];

            $result = $this->send_rendered_email(
                (string) ( $item['template_key'] ?? '' ),
                (int) ( $item['user_id'] ?? 0 ),
                (string) ( $item['email_to'] ?? '' ),
                $template,
                is_array( $metadata['variables'] ?? null ) ? $metadata['variables'] : [],
                (int) $item['id']
            );

            if ( ! $result ) {
                continue;
            }
        }
    }

    public function send_renewal_reminders(): void {
        $days_before = max( 1, (int) apply_filters( 'subscriptionpro/email/renewal_reminder_days', (int) $this->plugin->settings->get_option( 'email_renewal_reminder_days', 3 ) ) );
        $plans_table = new PlansTable();
        $subscriptions_table = new SubscriptionsTable();
        $subscriptions = $subscriptions_table->find_where( [], 500, 0 );
        $now = current_time( 'timestamp', true );

        foreach ( $subscriptions as $subscription ) {
            $status = (string) ( $subscription['status'] ?? '' );

            if ( ! in_array( $status, [ 'active', 'trialing' ], true ) || ! empty( $subscription['cancel_at_period_end'] ) ) {
                continue;
            }

            $period_end = (string) ( $subscription['current_period_end'] ?? '' );

            if ( '' === $period_end ) {
                continue;
            }

            $period_end_timestamp = strtotime( $period_end );

            if ( ! $period_end_timestamp || $period_end_timestamp <= $now ) {
                continue;
            }

            $days_remaining = (int) ceil( ( $period_end_timestamp - $now ) / DAY_IN_SECONDS );

            if ( $days_remaining < 1 || $days_remaining > $days_before ) {
                continue;
            }

            $metadata      = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
            $reminder_token = md5( $period_end . '|' . $days_before );

            if ( (string) ( $metadata['renewal_reminder_sent_for'] ?? '' ) === $reminder_token ) {
                continue;
            }

            $plan = $plans_table->find( (int) ( $subscription['plan_id'] ?? 0 ) );

            $sent = $this->send_template(
                'subscription_renewal_reminder',
                (int) ( $subscription['user_id'] ?? 0 ),
                [
                    'subscription_id'   => (int) ( $subscription['id'] ?? 0 ),
                    'plan_id'           => (int) ( $subscription['plan_id'] ?? 0 ),
                    'plan_name'         => (string) ( $plan['name'] ?? __( 'Your Plan', 'subscriptionpro' ) ),
                    'amount'            => number_format_i18n( (float) ( $subscription['amount'] ?? $plan['price'] ?? 0 ), 2 ),
                    'currency'          => (string) ( $subscription['currency'] ?? $plan['currency'] ?? 'USD' ),
                    'next_billing_date' => gmdate( 'Y-m-d', $period_end_timestamp ),
                ],
                [
                    'ignore_preferences' => true,
                ]
            );

            if ( ! $sent ) {
                continue;
            }

            $metadata['renewal_reminder_sent_for'] = $reminder_token;
            $metadata['renewal_reminder_sent_at']  = current_time( 'mysql' );

            $subscriptions_table->update(
                (int) $subscription['id'],
                [
                    'metadata'   => $metadata,
                    'updated_at' => current_time( 'mysql' ),
                ]
            );
        }
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'email-templates',
                'page_title'      => __( 'Email Templates', 'subscriptionpro' ),
                'menu_title'      => __( 'Emails', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->templates_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 160,
                'group'           => 'Communication',
                'icon'            => 'fa-solid fa-envelope-open-text',
            ],
            [
                'id'              => 'email-log',
                'page_title'      => __( 'Email Log', 'subscriptionpro' ),
                'menu_title'      => __( 'Delivery Log', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->log_page(), 'get_scheme' ],
                'parent_id'       => 'email-templates',
                'priority'        => 161,
                'group'           => 'Communication',
                'icon'            => 'fa-solid fa-clock-rotate-left',
            ],
            [
                'id'              => 'email-settings',
                'page_title'      => __( 'Email Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'Settings', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->settings_page(), 'get_scheme' ],
                'parent_id'       => 'email-templates',
                'priority'        => 162,
                'group'           => 'Communication',
                'icon'            => 'fa-solid fa-sliders',
            ],
        ];

        foreach ( $pages as $page ) {
            $admin->register_page( $page );
        }
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'email-templates', 'email-log', 'email-settings' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-email-admin',
            $module_url . 'assets/css/email-admin.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-email-admin',
            $module_url . 'assets/js/email-admin.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-email-admin',
            'subscriptionproEmailAdmin',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
            ]
        );
    }

    public function get_template_engine(): EmailTemplateEngine {
        if ( null === $this->template_engine ) {
            $this->template_engine = new EmailTemplateEngine( $this->plugin );
        }

        return $this->template_engine;
    }

    public function get_preferences(): EmailPreferences {
        if ( null === $this->preferences ) {
            $this->preferences = new EmailPreferences();
        }

        return $this->preferences;
    }

    private function dispatch_template_from_event( string $template_key, array $args ): void {
        $context = $this->extract_email_context( $args );

        if ( $context['user_id'] <= 0 && '' === $context['email_to'] ) {
            return;
        }

        $this->send_template(
            $template_key,
            $context['user_id'],
            $context['variables'],
            array_filter(
                [
                    'email_to' => $context['email_to'],
                ]
            )
        );
    }

    private function extract_email_context( array $args ): array {
        $context = [
            'user_id'   => 0,
            'email_to'  => '',
            'variables' => [],
        ];

        foreach ( $args as $arg ) {
            if ( $arg instanceof \WP_User ) {
                $context['user_id'] = $context['user_id'] > 0 ? $context['user_id'] : (int) $arg->ID;
                $context['email_to']= '' !== $context['email_to'] ? $context['email_to'] : (string) $arg->user_email;
                $context['variables']['subscriber_name']  = (string) $arg->display_name;
                $context['variables']['subscriber_email'] = (string) $arg->user_email;
                continue;
            }

            if ( ! is_array( $arg ) ) {
                continue;
            }

            if ( isset( $arg['user_id'] ) && $context['user_id'] <= 0 ) {
                $context['user_id'] = (int) $arg['user_id'];
            }

            if ( isset( $arg['email_to'] ) && '' === $context['email_to'] ) {
                $context['email_to'] = sanitize_email( (string) $arg['email_to'] );
            }

            if ( isset( $arg['subscriber_email'] ) && '' === $context['email_to'] ) {
                $context['email_to'] = sanitize_email( (string) $arg['subscriber_email'] );
            }

            if ( isset( $arg['user_email'] ) && '' === $context['email_to'] ) {
                $context['email_to'] = sanitize_email( (string) $arg['user_email'] );
            }

            if ( isset( $arg['display_name'] ) && empty( $context['variables']['subscriber_name'] ) ) {
                $context['variables']['subscriber_name'] = sanitize_text_field( (string) $arg['display_name'] );
            }

            if ( isset( $arg['subscriber_name'] ) ) {
                $context['variables']['subscriber_name'] = sanitize_text_field( (string) $arg['subscriber_name'] );
            }

            if ( isset( $arg['subscriber_email'] ) ) {
                $context['variables']['subscriber_email'] = sanitize_email( (string) $arg['subscriber_email'] );
            }

            if ( isset( $arg['invoice_number'] ) ) {
                $context['variables']['invoice_number'] = sanitize_text_field( (string) $arg['invoice_number'] );
            }

            if ( isset( $arg['invoice_url'] ) ) {
                $context['variables']['invoice_url'] = esc_url_raw( (string) $arg['invoice_url'] );
            }

            if ( isset( $arg['license_key'] ) ) {
                $context['variables']['license_key'] = sanitize_text_field( (string) $arg['license_key'] );
            }

            if ( isset( $arg['amount'] ) ) {
                $context['variables']['amount'] = (string) $arg['amount'];
            }

            if ( isset( $arg['currency'] ) ) {
                $context['variables']['currency'] = sanitize_text_field( (string) $arg['currency'] );
            }

            if ( isset( $arg['next_billing_date'] ) ) {
                $context['variables']['next_billing_date'] = sanitize_text_field( (string) $arg['next_billing_date'] );
            }

            if ( isset( $arg['cancellation_date'] ) ) {
                $context['variables']['cancellation_date'] = sanitize_text_field( (string) $arg['cancellation_date'] );
            }

            if ( isset( $arg['trial_end_date'] ) ) {
                $context['variables']['trial_end_date'] = sanitize_text_field( (string) $arg['trial_end_date'] );
            }

            if ( isset( $arg['current_period_end'] ) && empty( $context['variables']['next_billing_date'] ) ) {
                $context['variables']['next_billing_date'] = sanitize_text_field( (string) $arg['current_period_end'] );
            }

            if ( isset( $arg['trial_end'] ) && empty( $context['variables']['trial_end_date'] ) ) {
                $context['variables']['trial_end_date'] = sanitize_text_field( (string) $arg['trial_end'] );
            }

            if ( isset( $arg['cancelled_at'] ) && empty( $context['variables']['cancellation_date'] ) ) {
                $context['variables']['cancellation_date'] = sanitize_text_field( (string) $arg['cancelled_at'] );
            }

            if ( isset( $arg['paid_at'] ) && empty( $context['variables']['next_billing_date'] ) ) {
                $context['variables']['next_billing_date'] = sanitize_text_field( (string) $arg['paid_at'] );
            }

            if ( isset( $arg['plan_name'] ) ) {
                $context['variables']['plan_name'] = sanitize_text_field( (string) $arg['plan_name'] );
            }

            if ( isset( $arg['invoice_number'] ) || isset( $arg['invoice_id'] ) ) {
                $context = $this->enrich_invoice_context( $context, $arg );
            }

            if ( isset( $arg['plan_id'] ) || isset( $arg['subscription_id'] ) ) {
                $context = $this->enrich_subscription_context( $context, $arg );
            }
        }

        if ( $context['user_id'] > 0 && '' === $context['email_to'] ) {
            $user = get_userdata( $context['user_id'] );

            if ( $user ) {
                $context['email_to']                    = (string) $user->user_email;
                $context['variables']['subscriber_name']  = $context['variables']['subscriber_name'] ?? (string) $user->display_name;
                $context['variables']['subscriber_email'] = $context['variables']['subscriber_email'] ?? (string) $user->user_email;
            }
        }

        return $context;
    }

    private function enrich_subscription_context( array $context, array $arg ): array {
        $plan_id = isset( $arg['plan_id'] ) ? (int) $arg['plan_id'] : 0;

        if ( $plan_id > 0 && empty( $context['variables']['plan_name'] ) ) {
            $plans_table = new \SubscriptionPro\modules\billing_core\db\PlansTable();
            $plan        = $plans_table->find( $plan_id );

            if ( $plan ) {
                $context['variables']['plan_name'] = (string) ( $plan['name'] ?? '' );
            }
        }

        if ( isset( $arg['amount'] ) ) {
            $context['variables']['amount'] = number_format_i18n( (float) $arg['amount'], 2 );
        }

        if ( isset( $arg['currency'] ) ) {
            $context['variables']['currency'] = (string) $arg['currency'];
        }

        return $context;
    }

    private function enrich_invoice_context( array $context, array $arg ): array {
        $invoice = null;

        if ( isset( $arg['invoice_number'] ) ) {
            $invoice = $arg;
        } elseif ( isset( $arg['invoice_id'] ) ) {
            $invoice = ( new \SubscriptionPro\modules\billing_core\db\InvoicesTable() )->find( (int) $arg['invoice_id'] );
        }

        if ( ! is_array( $invoice ) ) {
            return $context;
        }

        $context['variables']['invoice_number'] = $context['variables']['invoice_number'] ?? (string) ( $invoice['invoice_number'] ?? '' );
        $context['variables']['amount']         = $context['variables']['amount'] ?? number_format_i18n( (float) ( $invoice['total'] ?? 0 ), 2 );
        $context['variables']['currency']       = $context['variables']['currency'] ?? (string) ( $invoice['currency'] ?? 'USD' );
        $context['variables']['invoice_url']    = $context['variables']['invoice_url'] ?? admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=invoices' );

        return $context;
    }

    private function build_base_variables( int $user_id ): array {
        $vars = [
            'dashboard_url' => admin_url( 'admin.php?page=subscriptionpro-dashboard' ),
        ];

        if ( $user_id > 0 ) {
            $user = get_userdata( $user_id );

            if ( $user ) {
                $vars['subscriber_name']  = (string) $user->display_name;
                $vars['subscriber_email'] = (string) $user->user_email;
            }
        }

        return $vars;
    }

    private function queue_email( string $template_key, int $user_id, string $email_to, array $template, array $vars ): bool {
        $log_table = new EmailLogTable();
        $queued_id = $log_table->insert(
            [
                'user_id'      => $user_id,
                'email_to'     => $email_to,
                'template_key' => $template_key,
                'subject'      => (string) $template['subject'],
                'status'       => 'queued',
                'metadata'     => [
                    'subject'   => (string) $template['subject'],
                    'html'      => (string) $template['html'],
                    'text'      => (string) $template['text'],
                    'variables' => $vars,
                ],
                'created_at'   => current_time( 'mysql' ),
                'updated_at'   => current_time( 'mysql' ),
            ]
        );

        return $queued_id > 0;
    }

    private function send_rendered_email( string $template_key, int $user_id, string $email_to, array $template, array $vars, int $existing_log_id = 0 ): bool {
        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $this->build_from_header(),
        ];

        $reply_to = (string) $this->plugin->settings->get_option( 'email_reply_to_email', self::get_default_reply_to_email() );

        if ( '' !== $reply_to ) {
            $headers[] = 'Reply-To: ' . sanitize_email( $reply_to );
        }

        $error_message = '';
        $listener      = static function ( \WP_Error $error ) use ( &$error_message ): void {
            $error_message = $error->get_error_message();
        };

        add_action( 'wp_mail_failed', $listener );
        $result = wp_mail( $email_to, (string) $template['subject'], (string) $template['html'], $headers );
        remove_action( 'wp_mail_failed', $listener );

        $log_table = new EmailLogTable();
        $payload   = [
            'user_id'       => $user_id,
            'email_to'      => $email_to,
            'template_key'  => $template_key,
            'subject'       => (string) $template['subject'],
            'status'        => $result ? 'sent' : 'failed',
            'error_message' => $result ? '' : $error_message,
            'metadata'      => [
                'html'      => (string) $template['html'],
                'text'      => (string) $template['text'],
                'variables' => $vars,
            ],
            'sent_at'       => $result ? current_time( 'mysql' ) : null,
            'updated_at'    => current_time( 'mysql' ),
        ];

        if ( $existing_log_id > 0 ) {
            $log_table->update( $existing_log_id, $payload );
        } else {
            $payload['created_at'] = current_time( 'mysql' );
            $log_table->insert( $payload );
        }

        return $result;
    }

    private function build_from_header(): string {
        $from_email = (string) $this->plugin->settings->get_option( 'email_from_email', self::get_default_sender_email() );
        $from_name  = (string) $this->plugin->settings->get_option( 'email_from_name', self::get_default_sender_name() );

        return sanitize_text_field( $from_name ) . ' <' . sanitize_email( $from_email ) . '>';
    }

    private function resolve_template_alias( string $template_key ): string {
        return match ( $template_key ) {
            'dunning_retry_1'         => 'dunning_reminder_1',
            'dunning_retry_2'         => 'dunning_reminder_2',
            'dunning_retry_3'         => 'dunning_reminder_3',
            'subscription_failed_final' => 'dunning_final',
            default                   => $template_key
        };
    }

    private function get_event_template_map(): array {
        return [
            BillingCoreModule::HOOK_SUBSCRIPTION_CREATED      => 'subscription_welcome',
            'subscriptionpro/billing/trial_starting'          => 'subscription_trial_start',
            BillingCoreModule::HOOK_TRIAL_ENDING_SOON         => 'subscription_trial_ending',
            BillingCoreModule::HOOK_SUBSCRIPTION_RENEWED      => 'subscription_renewed',
            BillingCoreModule::HOOK_SUBSCRIPTION_CANCELLED    => 'subscription_cancelled',
            'subscriptionpro/billing/subscription_paused'     => 'subscription_paused',
            'subscriptionpro/billing/subscription_resumed'    => 'subscription_resumed',
            'subscriptionpro/billing/subscription_plan_changed' => 'subscription_plan_changed',
            BillingCoreModule::HOOK_INVOICE_PAID              => 'invoice_paid',
            BillingCoreModule::HOOK_INVOICE_FAILED            => 'invoice_failed',
            'subscriptionpro/billing/dunning_retry_1'         => 'dunning_reminder_1',
            'subscriptionpro/billing/dunning_retry_2'         => 'dunning_reminder_2',
            'subscriptionpro/billing/dunning_retry_3'         => 'dunning_reminder_3',
            BillingCoreModule::HOOK_SUBSCRIPTION_FAILED_FINAL => 'dunning_final',
            'subscriptionpro/license/key_issued'              => 'license_key_issued',
            'subscriptionpro/license/key_expiring'            => 'license_key_expiring',
            'subscriptionpro/affiliate/application_approved'  => 'affiliate_application_approved',
            'subscriptionpro/affiliate/payout_processed'      => 'affiliate_payout_processed',
            'subscriptionpro/billing/refund_processed'        => 'refund_processed',
            'subscriptionpro/ticket/reply_added'              => 'ticket_reply_received',
            'subscriptionpro/billing/account_created'         => 'account_welcome',
        ];
    }

    private function templates_page(): EmailTemplatesPage {
        if ( null === $this->templates_page ) {
            $this->templates_page = new EmailTemplatesPage( $this->plugin );
        }

        return $this->templates_page;
    }

    private function log_page(): EmailLogPage {
        if ( null === $this->log_page ) {
            $this->log_page = new EmailLogPage( $this->plugin );
        }

        return $this->log_page;
    }

    private function settings_page(): EmailSettingsPage {
        if ( null === $this->settings_page ) {
            $this->settings_page = new EmailSettingsPage( $this->plugin );
        }

        return $this->settings_page;
    }

    public static function get_settings_schema(): array {
        return [
            'email_from_name'      => [ 'type' => 'text', 'default' => self::get_default_sender_name() ],
            'email_from_email'     => [ 'type' => 'email', 'default' => self::get_default_sender_email() ],
            'email_reply_to_email' => [ 'type' => 'email', 'default' => self::get_default_reply_to_email() ],
            'email_queue_method'   => [ 'type' => 'select', 'default' => 'direct', 'options' => [ 'direct', 'queue' ] ],
            'email_queue_batch_size' => [ 'type' => 'int', 'default' => 25 ],
            'email_renewal_reminder_days' => [ 'type' => 'int', 'default' => 3 ],
        ];
    }

    public static function get_default_sender_name(): string {
        return (string) get_bloginfo( 'name' );
    }

    public static function get_default_sender_email(): string {
        $host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
        $host = preg_replace( '/^www\./i', '', $host );
        $host = is_string( $host ) ? strtolower( trim( $host ) ) : '';

        if ( empty( $host ) || false === strpos( $host, '.' ) ) {
            return (string) get_option( 'admin_email', '' );
        }

        return self::get_default_sender_local_part() . '@' . $host;
    }

    public static function get_default_reply_to_email(): string {
        return self::get_default_sender_email();
    }

    private static function get_default_sender_local_part(): string {
        $site_name  = (string) get_bloginfo( 'name' );
        $local_part = sanitize_title( $site_name );

        if ( '' === $local_part ) {
            $local_part = 'wordpress';
        }

        $local_part = preg_replace( '/[^a-z0-9._-]/i', '', $local_part );
        $local_part = is_string( $local_part ) ? trim( $local_part, '.-_' ) : '';

        if ( '' === $local_part ) {
            $local_part = 'wordpress';
        }

        return substr( strtolower( $local_part ), 0, 48 );
    }
}
