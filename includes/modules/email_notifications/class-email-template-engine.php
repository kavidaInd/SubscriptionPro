<?php
/**
 * Email template engine.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\email_notifications;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\email_notifications\db\EmailTemplatesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailTemplateEngine {

    private Plugin $plugin;

    private EmailTemplatesTable $templates_table;

    public function __construct( Plugin $plugin ) {
        $this->plugin          = $plugin;
        $this->templates_table = new EmailTemplatesTable();
    }

    public function render( string $template_key, array $variables ): array {
        $template_key = sanitize_key( $template_key );
        $defaults     = $this->get_default_templates();
        $default      = $defaults[ $template_key ] ?? null;
        $stored       = $this->templates_table->find_by_key( $template_key );

        if ( ! $default && ! $stored ) {
            return [
                'subject' => '',
                'html'    => '',
                'text'    => '',
            ];
        }

        $source = [
            'template_key' => $template_key,
            'name'         => (string) ( $stored['name'] ?? $default['name'] ?? $template_key ),
            'subject'      => (string) ( $stored['subject'] ?? $default['subject'] ?? '' ),
            'body_html'    => (string) ( ! empty( $stored['body_html'] ) ? $stored['body_html'] : ( $default['body_html'] ?? '' ) ),
            'body_text'    => (string) ( ! empty( $stored['body_text'] ) ? $stored['body_text'] : ( $default['body_text'] ?? '' ) ),
            'metadata'     => is_array( $stored['metadata'] ?? null ) ? $stored['metadata'] : [],
        ];

        $merged_vars = array_merge( $this->get_default_variables(), $variables );

        return [
            'subject' => $this->interpolate( $source['subject'], $merged_vars ),
            'html'    => $this->interpolate( $source['body_html'], $merged_vars ),
            'text'    => $this->interpolate( $source['body_text'], $merged_vars ),
        ];
    }

    public function get_all_templates(): array {
        $defaults = $this->get_default_templates();
        $stored   = $this->templates_table->find_where( [], 500, 0 );

        foreach ( $stored as $template ) {
            $key = (string) ( $template['template_key'] ?? '' );

            if ( '' === $key ) {
                continue;
            }

            $defaults[ $key ] = array_merge(
                $defaults[ $key ] ?? [],
                [
                    'template_key' => $key,
                    'name'         => (string) ( $template['name'] ?? $key ),
                    'subject'      => (string) ( $template['subject'] ?? '' ),
                    'body_html'    => (string) ( ! empty( $template['body_html'] ) ? $template['body_html'] : ( $defaults[ $key ]['body_html'] ?? '' ) ),
                    'body_text'    => (string) ( ! empty( $template['body_text'] ) ? $template['body_text'] : ( $defaults[ $key ]['body_text'] ?? '' ) ),
                    'is_custom'    => true,
                    'is_active'    => ! empty( $template['is_active'] ),
                ]
            );
        }

        return $defaults;
    }

    public function get_template( string $template_key ): ?array {
        $templates = $this->get_all_templates();

        return $templates[ sanitize_key( $template_key ) ] ?? null;
    }

    public function get_available_variables(): array {
        return [
            '{{subscriber_name}}',
            '{{subscriber_email}}',
            '{{plan_name}}',
            '{{amount}}',
            '{{currency}}',
            '{{next_billing_date}}',
            '{{invoice_number}}',
            '{{invoice_url}}',
            '{{license_key}}',
            '{{dashboard_url}}',
            '{{cancellation_date}}',
            '{{trial_end_date}}',
        ];
    }

    private function interpolate( string $content, array $variables ): string {
        foreach ( $variables as $key => $value ) {
            $content = str_replace( '{{' . $key . '}}', (string) $value, $content );
        }

        return $content;
    }

    private function get_default_variables(): array {
        return [
            'subscriber_name'   => __( 'Subscriber', 'subscriptionpro' ),
            'subscriber_email'  => get_option( 'admin_email', '' ),
            'plan_name'         => __( 'Your Plan', 'subscriptionpro' ),
            'amount'            => '0.00',
            'currency'          => (string) $this->plugin->settings->get_option( 'billing_currency', 'USD' ),
            'next_billing_date' => gmdate( 'Y-m-d' ),
            'invoice_number'    => 'INV-000000',
            'invoice_url'       => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=invoices' ),
            'license_key'       => 'ABCD23-EFGH45-JKLM67-NPQR89',
            'dashboard_url'     => admin_url( 'admin.php?page=subscriptionpro-dashboard' ),
            'cancellation_date' => gmdate( 'Y-m-d' ),
            'trial_end_date'    => gmdate( 'Y-m-d', time() + ( 7 * DAY_IN_SECONDS ) ),
        ];
    }

    private function get_default_templates(): array {
        $templates = [];

        $templates['subscription_welcome'] = $this->compose_template(
            'subscription_welcome',
            __( 'Subscription Welcome', 'subscriptionpro' ),
            __( 'Welcome to {{plan_name}}', 'subscriptionpro' ),
            __( 'Your subscription is active', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your {{plan_name}} subscription is now active and ready to use.', 'subscriptionpro' ),
                __( 'You can manage billing, invoices, and service access from your dashboard whenever you need.', 'subscriptionpro' ),
                __( 'Your next billing date is {{next_billing_date}}.', 'subscriptionpro' ),
            ],
            __( 'Open Dashboard', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#0f766e'
        );

        $templates['subscription_trial_start'] = $this->compose_template(
            'subscription_trial_start',
            __( 'Trial Started', 'subscriptionpro' ),
            __( 'Your trial for {{plan_name}} has started', 'subscriptionpro' ),
            __( 'Your free trial is live', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your trial access for {{plan_name}} is now active.', 'subscriptionpro' ),
                __( 'Your trial is scheduled to end on {{trial_end_date}} unless you cancel first.', 'subscriptionpro' ),
                __( 'You can review billing and update your account preferences from the customer dashboard.', 'subscriptionpro' ),
            ],
            __( 'Review Account', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#2563eb'
        );

        $templates['subscription_trial_ending'] = $this->compose_template(
            'subscription_trial_ending',
            __( 'Trial Ending Soon', 'subscriptionpro' ),
            __( 'Your {{plan_name}} trial ends on {{trial_end_date}}', 'subscriptionpro' ),
            __( 'Your trial is ending soon', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your trial for {{plan_name}} is almost finished.', 'subscriptionpro' ),
                __( 'The trial period closes on {{trial_end_date}} and the subscription will continue based on your current billing setup.', 'subscriptionpro' ),
                __( 'Visit your dashboard if you want to review invoices or update the plan before renewal.', 'subscriptionpro' ),
            ],
            __( 'Manage Subscription', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#d97706'
        );

        $templates['subscription_renewed'] = $this->compose_template(
            'subscription_renewed',
            __( 'Subscription Renewed', 'subscriptionpro' ),
            __( 'Your {{plan_name}} subscription has renewed', 'subscriptionpro' ),
            __( 'Renewal payment received', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, we successfully renewed your {{plan_name}} subscription.', 'subscriptionpro' ),
                __( 'Invoice {{invoice_number}} was paid for {{currency}} {{amount}}.', 'subscriptionpro' ),
                __( 'Your next billing date is {{next_billing_date}}.', 'subscriptionpro' ),
            ],
            __( 'View Invoice', 'subscriptionpro' ),
            '{{invoice_url}}',
            '#0f766e'
        );

        $templates['subscription_renewal_reminder'] = $this->compose_template(
            'subscription_renewal_reminder',
            __( 'Subscription Renewal Reminder', 'subscriptionpro' ),
            __( 'Your {{plan_name}} subscription renews on {{next_billing_date}}', 'subscriptionpro' ),
            __( 'Upcoming renewal reminder', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, this is a reminder that your {{plan_name}} subscription is scheduled to renew soon.', 'subscriptionpro' ),
                __( 'Your next billing date is {{next_billing_date}} and the expected renewal amount is {{currency}} {{amount}}.', 'subscriptionpro' ),
                __( 'If you want to review billing details, switch plans, or cancel before renewal, please visit your account dashboard.', 'subscriptionpro' ),
            ],
            __( 'Manage Subscription', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#2563eb'
        );

        $templates['subscription_cancelled'] = $this->compose_template(
            'subscription_cancelled',
            __( 'Subscription Cancelled', 'subscriptionpro' ),
            __( 'Your {{plan_name}} subscription has been cancelled', 'subscriptionpro' ),
            __( 'Subscription cancelled', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your {{plan_name}} subscription has been cancelled.', 'subscriptionpro' ),
                __( 'Your cancellation date is {{cancellation_date}}.', 'subscriptionpro' ),
                __( 'You can still review past invoices and account details from the dashboard.', 'subscriptionpro' ),
            ],
            __( 'Open Dashboard', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#dc2626'
        );

        $templates['subscription_paused'] = $this->compose_template(
            'subscription_paused',
            __( 'Subscription Paused', 'subscriptionpro' ),
            __( 'Your {{plan_name}} subscription is paused', 'subscriptionpro' ),
            __( 'Subscription paused', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your {{plan_name}} subscription has been paused.', 'subscriptionpro' ),
                __( 'While paused, access and billing behavior follow your current plan rules and module configuration.', 'subscriptionpro' ),
                __( 'Return to the dashboard whenever you are ready to resume the subscription.', 'subscriptionpro' ),
            ],
            __( 'View Account', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#ca8a04'
        );

        $templates['subscription_resumed'] = $this->compose_template(
            'subscription_resumed',
            __( 'Subscription Resumed', 'subscriptionpro' ),
            __( 'Your {{plan_name}} subscription is active again', 'subscriptionpro' ),
            __( 'Subscription resumed', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your {{plan_name}} subscription has resumed successfully.', 'subscriptionpro' ),
                __( 'Billing and access are now restored according to your active plan settings.', 'subscriptionpro' ),
                __( 'You can review the latest billing dates and invoices from your dashboard.', 'subscriptionpro' ),
            ],
            __( 'Go to Dashboard', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#0f766e'
        );

        $templates['subscription_plan_changed'] = $this->compose_template(
            'subscription_plan_changed',
            __( 'Plan Changed', 'subscriptionpro' ),
            __( 'Your subscription plan has changed to {{plan_name}}', 'subscriptionpro' ),
            __( 'Plan change confirmed', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your subscription now uses the {{plan_name}} plan.', 'subscriptionpro' ),
                __( 'Please review the next billing date and any proration details from your account dashboard.', 'subscriptionpro' ),
                __( 'Updated invoices and plan access information are available in your billing area.', 'subscriptionpro' ),
            ],
            __( 'Review Changes', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#7c3aed'
        );

        $templates['invoice_paid'] = $this->compose_template(
            'invoice_paid',
            __( 'Invoice Paid', 'subscriptionpro' ),
            __( 'Invoice {{invoice_number}} has been paid', 'subscriptionpro' ),
            __( 'Payment received', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, we received payment for invoice {{invoice_number}}.', 'subscriptionpro' ),
                __( 'The payment total was {{currency}} {{amount}}.', 'subscriptionpro' ),
                __( 'You can access the full invoice and billing history from the dashboard.', 'subscriptionpro' ),
            ],
            __( 'Open Invoice', 'subscriptionpro' ),
            '{{invoice_url}}',
            '#0f766e'
        );

        $templates['invoice_failed'] = $this->compose_template(
            'invoice_failed',
            __( 'Invoice Failed', 'subscriptionpro' ),
            __( 'We could not process invoice {{invoice_number}}', 'subscriptionpro' ),
            __( 'Payment failed', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, we were unable to collect payment for invoice {{invoice_number}}.', 'subscriptionpro' ),
                __( 'The attempted charge amount was {{currency}} {{amount}}.', 'subscriptionpro' ),
                __( 'Please review your billing method and invoice details as soon as possible to avoid service interruption.', 'subscriptionpro' ),
            ],
            __( 'Fix Billing', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#dc2626'
        );

        $templates['dunning_reminder_1'] = $this->compose_template(
            'dunning_reminder_1',
            __( 'Dunning Reminder 1', 'subscriptionpro' ),
            __( 'Payment reminder for {{plan_name}}', 'subscriptionpro' ),
            __( 'Payment reminder', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, a recent renewal payment for {{plan_name}} did not go through successfully.', 'subscriptionpro' ),
                __( 'Please review your billing method now to avoid service interruption during the dunning cycle.', 'subscriptionpro' ),
                __( 'The outstanding amount is {{currency}} {{amount}}.', 'subscriptionpro' ),
            ],
            __( 'Review Billing', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#f59e0b'
        );

        $templates['dunning_reminder_2'] = $this->compose_template(
            'dunning_reminder_2',
            __( 'Dunning Reminder 2', 'subscriptionpro' ),
            __( 'Second payment reminder for {{plan_name}}', 'subscriptionpro' ),
            __( 'Second billing reminder', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, this is your second reminder that a recent renewal payment for {{plan_name}} has not yet succeeded.', 'subscriptionpro' ),
                __( 'Please review your billing details now so access remains uninterrupted.', 'subscriptionpro' ),
                __( 'The outstanding amount is {{currency}} {{amount}}.', 'subscriptionpro' ),
            ],
            __( 'Update Billing Method', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#d97706'
        );

        $templates['dunning_reminder_3'] = $this->compose_template(
            'dunning_reminder_3',
            __( 'Dunning Reminder 3', 'subscriptionpro' ),
            __( 'Final billing reminder for {{plan_name}}', 'subscriptionpro' ),
            __( 'Final billing reminder', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, this is your final reminder before the subscription may be cancelled due to failed payment attempts.', 'subscriptionpro' ),
                __( 'Please update your payment details immediately if you want service continuity for {{plan_name}}.', 'subscriptionpro' ),
                __( 'The current outstanding amount is {{currency}} {{amount}}.', 'subscriptionpro' ),
            ],
            __( 'Resolve Billing Now', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#dc2626'
        );

        $templates['dunning_final'] = $this->compose_template(
            'dunning_final',
            __( 'Subscription Failed Final', 'subscriptionpro' ),
            __( 'Your {{plan_name}} subscription has been cancelled after failed payments', 'subscriptionpro' ),
            __( 'Subscription cancelled after payment failures', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, repeated payment attempts for {{plan_name}} were unsuccessful.', 'subscriptionpro' ),
                __( 'The subscription has now been cancelled after the final dunning cycle.', 'subscriptionpro' ),
                __( 'You can reactivate service at any time from the customer dashboard.', 'subscriptionpro' ),
            ],
            __( 'Restart Subscription', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#991b1b'
        );

        $templates['license_key_issued'] = $this->compose_template(
            'license_key_issued',
            __( 'License Key Issued', 'subscriptionpro' ),
            __( 'Your license key for {{plan_name}} is ready', 'subscriptionpro' ),
            __( 'License key issued', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your license key has been issued successfully.', 'subscriptionpro' ),
                __( 'License Key: {{license_key}}', 'subscriptionpro' ),
                __( 'Keep this key secure and visit the dashboard for activation history and product details.', 'subscriptionpro' ),
            ],
            __( 'View License Details', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#2563eb'
        );

        $templates['license_key_expiring'] = $this->compose_template(
            'license_key_expiring',
            __( 'License Key Expiring', 'subscriptionpro' ),
            __( 'Your license key will expire soon', 'subscriptionpro' ),
            __( 'License expiry reminder', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your active license key is approaching expiry.', 'subscriptionpro' ),
                __( 'Please review your subscription or renewal plan to avoid interruption of updates and activations.', 'subscriptionpro' ),
                __( 'The current key is {{license_key}}.', 'subscriptionpro' ),
            ],
            __( 'Review License', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#d97706'
        );

        $templates['affiliate_application_approved'] = $this->compose_template(
            'affiliate_application_approved',
            __( 'Affiliate Application Approved', 'subscriptionpro' ),
            __( 'Your affiliate account has been approved', 'subscriptionpro' ),
            __( 'Affiliate account approved', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your affiliate application has been approved.', 'subscriptionpro' ),
                __( 'You can now log in to view referral stats, payout history, and marketing assets.', 'subscriptionpro' ),
                __( 'Use the portal to review your referral link and conversion performance.', 'subscriptionpro' ),
            ],
            __( 'Open Affiliate Portal', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#0f766e'
        );

        $templates['affiliate_payout_processed'] = $this->compose_template(
            'affiliate_payout_processed',
            __( 'Affiliate Payout Processed', 'subscriptionpro' ),
            __( 'Your affiliate payout has been processed', 'subscriptionpro' ),
            __( 'Affiliate payout processed', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, a payout from your affiliate balance has been processed.', 'subscriptionpro' ),
                __( 'Please review the affiliate portal for the latest payout status and commission totals.', 'subscriptionpro' ),
                __( 'If you need more detail, check the payout history from your dashboard.', 'subscriptionpro' ),
            ],
            __( 'View Payouts', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#2563eb'
        );

        $templates['affiliate_payout_request'] = $this->compose_template(
            'affiliate_payout_request',
            __( 'Affiliate Payout Request', 'subscriptionpro' ),
            __( 'Your affiliate payout request has been submitted', 'subscriptionpro' ),
            __( 'Payout request received', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, we received your affiliate payout request.', 'subscriptionpro' ),
                __( 'Our team will review the request and update the payout status from your affiliate dashboard.', 'subscriptionpro' ),
                __( 'You can return to the portal at any time to review balances and payout history.', 'subscriptionpro' ),
            ],
            __( 'View Affiliate Portal', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#2563eb'
        );

        $templates['refund_processed'] = $this->compose_template(
            'refund_processed',
            __( 'Refund Processed', 'subscriptionpro' ),
            __( 'Your refund has been processed', 'subscriptionpro' ),
            __( 'Refund confirmed', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your refund request has been processed successfully.', 'subscriptionpro' ),
                __( 'Refund amount: {{currency}} {{amount}}.', 'subscriptionpro' ),
                __( 'Please allow your payment provider time to post the transaction back to the original payment method.', 'subscriptionpro' ),
            ],
            __( 'View Billing History', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#0f766e'
        );

        $templates['ticket_reply_received'] = $this->compose_template(
            'ticket_reply_received',
            __( 'Support Reply Received', 'subscriptionpro' ),
            __( 'You have a new reply on your support ticket', 'subscriptionpro' ),
            __( 'Support ticket updated', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, a new reply has been added to your support conversation.', 'subscriptionpro' ),
                __( 'Open your dashboard to review the latest message and continue the discussion.', 'subscriptionpro' ),
                __( 'We recommend responding from the support area so the full thread stays together.', 'subscriptionpro' ),
            ],
            __( 'Open Support Thread', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#2563eb'
        );

        $templates['account_welcome'] = $this->compose_template(
            'account_welcome',
            __( 'Account Welcome', 'subscriptionpro' ),
            __( 'Welcome to your SubscriptionPro account', 'subscriptionpro' ),
            __( 'Your account is ready', 'subscriptionpro' ),
            [
                __( 'Hi {{subscriber_name}}, your account has been created successfully.', 'subscriptionpro' ),
                __( 'You can now sign in to manage subscriptions, payment methods, invoices, and product access.', 'subscriptionpro' ),
                __( 'We recommend visiting the dashboard first to review your profile and billing preferences.', 'subscriptionpro' ),
            ],
            __( 'Go to Dashboard', 'subscriptionpro' ),
            '{{dashboard_url}}',
            '#0f766e'
        );

        return $templates;
    }

    private function compose_template( string $key, string $name, string $subject, string $heading, array $paragraphs, string $cta_label, string $cta_url, string $accent ): array {
        $paragraph_html = '';
        $paragraph_text = [];

        foreach ( $paragraphs as $paragraph ) {
            $paragraph_html .= '<p style="margin:0 0 16px;color:#475569;font-size:15px;line-height:1.75;">' . esc_html( $paragraph ) . '</p>';
            $paragraph_text[] = $paragraph;
        }

        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #dbeafe;border-radius:18px;overflow:hidden;">'
            . '<tr><td style="padding:24px 28px;background:' . esc_attr( $accent ) . ';color:#ffffff;">'
            . '<div style="font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;opacity:.9;">SubscriptionPro</div>'
            . '<div style="margin-top:10px;font-size:26px;font-weight:700;line-height:1.25;">' . esc_html( $heading ) . '</div>'
            . '</td></tr>'
            . '<tr><td style="padding:28px 28px 20px;">'
            . $paragraph_html
            . '<div style="margin-top:24px;"><a href="' . esc_attr( $cta_url ) . '" style="display:inline-block;background:' . esc_attr( $accent ) . ';color:#ffffff;text-decoration:none;padding:12px 18px;border-radius:10px;font-size:14px;font-weight:700;">' . esc_html( $cta_label ) . '</a></div>'
            . '</td></tr>'
            . '<tr><td style="padding:18px 28px 26px;background:#f8fafc;border-top:1px solid #e2e8f0;color:#64748b;font-size:12px;line-height:1.7;">'
            . esc_html__( 'Subscriber: {{subscriber_name}} ({{subscriber_email}})', 'subscriptionpro' ) . '<br>'
            . esc_html__( 'Plan: {{plan_name}}', 'subscriptionpro' ) . '<br>'
            . esc_html__( 'Invoice: {{invoice_number}} | Amount: {{currency}} {{amount}}', 'subscriptionpro' ) . '<br>'
            . esc_html__( 'Dashboard: {{dashboard_url}}', 'subscriptionpro' )
            . '</td></tr>'
            . '</table></body></html>';

        $text = $heading . "\n\n" . implode( "\n\n", $paragraph_text ) . "\n\n"
            . $cta_label . ': ' . $cta_url . "\n\n"
            . 'Subscriber: {{subscriber_name}} ({{subscriber_email}})' . "\n"
            . 'Plan: {{plan_name}}' . "\n"
            . 'Invoice: {{invoice_number}} | Amount: {{currency}} {{amount}}' . "\n"
            . 'License Key: {{license_key}}' . "\n"
            . 'Next Billing Date: {{next_billing_date}}' . "\n"
            . 'Cancellation Date: {{cancellation_date}}' . "\n"
            . 'Trial End Date: {{trial_end_date}}' . "\n"
            . 'Dashboard: {{dashboard_url}}';

        return [
            'template_key' => $key,
            'name'         => $name,
            'subject'      => $subject,
            'body_html'    => $html,
            'body_text'    => $text,
            'is_custom'    => false,
            'is_active'    => true,
        ];
    }
}
