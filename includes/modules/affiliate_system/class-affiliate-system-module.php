<?php
/**
 * Affiliate system module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system;

use SubscriptionPro\modules\affiliate_system\ajax\AffiliatePortalAjax;
use SubscriptionPro\modules\affiliate_system\db\AffiliatePayoutsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliateReferralsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliatesTable;
use SubscriptionPro\modules\affiliate_system\pages\AffiliateDashboard;
use SubscriptionPro\modules\affiliate_system\pages\AffiliateSettingsPage;
use SubscriptionPro\modules\affiliate_system\pages\AffiliatesPage;
use SubscriptionPro\modules\affiliate_system\pages\PayoutsPage;
use SubscriptionPro\modules\affiliate_system\pages\ReferralsPage;
use SubscriptionPro\modules\affiliate_system\schema\AffiliateSystemSchema;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\dashboard\DashboardRegistry;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliateSystemModule extends AbstractModule {

    private ?AffiliateTracker $tracker = null;

    private ?AffiliateCommissionCalculator $calculator = null;

    private ?AffiliatePayoutManager $payout_manager = null;

    private ?AffiliatePortalShortcode $portal_shortcode = null;

    private ?AffiliateDashboard $dashboard_page = null;

    private ?AffiliatesPage $affiliates_page = null;

    private ?ReferralsPage $referrals_page = null;

    private ?PayoutsPage $payouts_page = null;

    private ?AffiliateSettingsPage $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'affiliate_', 'affiliate' );
    }

    public function get_id(): string {
        return 'affiliate_system';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new AffiliateSystemSchema() );
        }

        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'affiliate', 'affiliate_', $this->get_settings_schema() );
        }

        add_action( 'admin_init', [ $this, 'handle_admin_requests' ] );
        add_action( 'init', [ $this->get_tracker(), 'maybe_track_click' ], 5 );
        add_action( BillingCoreModule::HOOK_INVOICE_PAID, [ $this->get_calculator(), 'process_invoice' ], 10, 3 );
        add_action( BillingCoreModule::HOOK_SUBSCRIPTION_CANCELLED, [ $this->get_calculator(), 'reverse_pending_commissions_for_subscription' ], 10, 2 );
        add_action( BillingCoreModule::CRON_HOOK, [ $this->get_calculator(), 'run_auto_approval' ] );
        add_action( 'user_register', [ $this, 'attribute_affiliate_on_registration' ], 20, 1 );
        add_shortcode( 'subscriptionpro_affiliate_portal', [ $this->get_portal_shortcode(), 'render' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_assets' ] );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 130, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'subscriptionpro_dashboard_module_contribute_affiliate_system', [ $this, 'contribute_to_dashboard' ], 10, 3 );

        ( new AffiliatePortalAjax( $this->plugin ) )->register();
    }

    public function attribute_affiliate_on_registration( int $user_id ): void {
        $referral_code = $this->get_tracker()->get_referral_from_cookie();

        if ( $referral_code ) {
            $this->get_tracker()->attribute_referral( $user_id, $referral_code );
        }
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'affiliate-dashboard',
                'page_title'      => __( 'Affiliate System', 'subscriptionpro' ),
                'menu_title'      => __( 'Affiliates', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->dashboard_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 130,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-handshake-angle',
            ],
            [
                'id'              => 'affiliate-partners',
                'page_title'      => __( 'Affiliate Partners', 'subscriptionpro' ),
                'menu_title'      => __( 'Partners', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->affiliates_page(), 'get_scheme' ],
                'parent_id'       => 'affiliate-dashboard',
                'priority'        => 131,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-users',
            ],
            [
                'id'              => 'affiliate-referrals',
                'page_title'      => __( 'Affiliate Referrals', 'subscriptionpro' ),
                'menu_title'      => __( 'Referrals', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->referrals_page(), 'get_scheme' ],
                'parent_id'       => 'affiliate-dashboard',
                'priority'        => 132,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-arrow-trend-up',
            ],
            [
                'id'              => 'affiliate-payouts',
                'page_title'      => __( 'Affiliate Payouts', 'subscriptionpro' ),
                'menu_title'      => __( 'Payouts', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->payouts_page(), 'get_scheme' ],
                'parent_id'       => 'affiliate-dashboard',
                'priority'        => 133,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-wallet',
            ],
            [
                'id'              => 'affiliate-settings',
                'page_title'      => __( 'Affiliate Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'Settings', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->settings_page(), 'get_scheme' ],
                'parent_id'       => 'affiliate-dashboard',
                'priority'        => 134,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-sliders',
            ],
        ];

        foreach ( $pages as $page ) {
            $admin->register_page( $page );
        }
    }

    public function enqueue_frontend_assets(): void {
        if ( is_admin() || ! is_singular() ) {
            return;
        }

        $post = get_post();

        if ( ! $post || ! has_shortcode( (string) $post->post_content, 'subscriptionpro_affiliate_portal' ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-affiliate-portal',
            $module_url . 'assets/css/affiliate-portal.css',
            [],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-affiliate-portal',
            $module_url . 'assets/js/affiliate-portal.js',
            [ 'jquery' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-affiliate-portal',
            'subscriptionproAffiliatePortal',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
                'strings' => [
                    'loadFailed'   => __( 'We could not load this affiliate section right now.', 'subscriptionpro' ),
                    'requestSent'  => __( 'Your payout request has been submitted.', 'subscriptionpro' ),
                ],
            ]
        );
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'affiliate-dashboard', 'affiliate-partners', 'affiliate-referrals', 'affiliate-payouts', 'affiliate-settings' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-affiliate-admin',
            $module_url . 'assets/css/affiliate-admin.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-affiliate-admin',
            $module_url . 'assets/js/affiliate-admin.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-affiliate-admin',
            'subscriptionproAffiliateAdmin',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
            ]
        );
    }

    public function contribute_to_dashboard( array $module, DashboardRegistry $registry, $plugin ): void {
        unset( $module, $plugin );

        $affiliates_table = new AffiliatesTable();
        $referrals_table  = new AffiliateReferralsTable();
        $payouts_table    = new AffiliatePayoutsTable();

        $active_affiliates = $affiliates_table->count( [ 'status' => 'active' ] );
        $pending_affiliates = $affiliates_table->count( [ 'status' => 'pending' ] );
        $pending_referrals = $referrals_table->count( [ 'status' => 'pending' ] );
        $approved_referrals = $referrals_table->count( [ 'status' => 'approved' ] );
        $pending_payouts = $payouts_table->count( [ 'status' => 'pending' ] );

        do_action(
            'subscriptionpro_dashboard_register_stat',
            [
                'id'       => 'affiliate-active-partners',
                'title'    => __( 'Active Affiliates', 'subscriptionpro' ),
                'value'    => $active_affiliates,
                'format'   => 'number',
                'icon'     => 'fa-solid fa-handshake-angle',
                'class'    => $active_affiliates > 0 ? 'success' : 'info',
                'priority' => 50,
                'span'     => 3,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_status',
            [
                'id'       => 'affiliate-pipeline',
                'text'     => __( 'Affiliate Pipeline', 'subscriptionpro' ),
                'detail'   => sprintf(
                    /* translators: 1: pending referrals, 2: pending payouts */
                    __( '%1$d referrals are pending approval and %2$d payouts are waiting to be processed.', 'subscriptionpro' ),
                    $pending_referrals,
                    $pending_payouts
                ),
                'icon'     => 'fa-solid fa-arrow-trend-up',
                'badge'    => [
                    'text'       => ( $pending_referrals + $pending_payouts ) > 0 ? __( 'In Review', 'subscriptionpro' ) : __( 'Flowing', 'subscriptionpro' ),
                    'badge_type' => ( $pending_referrals + $pending_payouts ) > 0 ? 'warning' : 'success',
                ],
                'priority' => 32,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_coverage',
            [
                'id'       => 'affiliate-approval-ratio',
                'title'    => __( 'Referral Approval Flow', 'subscriptionpro' ),
                'value'    => $approved_referrals,
                'max'      => max( 1, $approved_referrals + $pending_referrals ),
                'status'   => $pending_referrals > $approved_referrals ? 'warning' : 'success',
                'label'    => sprintf(
                    /* translators: 1: approved referrals, 2: pending referrals */
                    __( '%1$d approved, %2$d pending', 'subscriptionpro' ),
                    $approved_referrals,
                    $pending_referrals
                ),
                'priority' => 32,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_tile',
            [
                'title'    => __( 'Affiliate Hub', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-bullhorn',
                'content'  => __( 'Monitor partner approvals, referrals, and payout batches.', 'subscriptionpro' ),
                'footer'   => [
                    'label' => __( 'Open Affiliates', 'subscriptionpro' ),
                    'url'   => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=affiliate-dashboard' ),
                ],
                'priority' => 48,
            ]
        );

        $registry->add_extra_card(
            [
                'span'      => 6,
                'priority'  => 50,
                'component' => [
                    'type'  => 'card',
                    'title' => __( 'Affiliate Operations', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-handshake',
                    'data'  => [
                        [
                            'type'    => 'list',
                            'items'   => [
                                [
                                    'title'       => __( 'Active Partners', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d partners are currently approved and able to earn commissions.', 'subscriptionpro' ), $active_affiliates ),
                                    'icon'        => 'fa-solid fa-user-check',
                                ],
                                [
                                    'title'       => __( 'Partner Approvals', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d new affiliate applications are waiting for approval.', 'subscriptionpro' ), $pending_affiliates ),
                                    'icon'        => 'fa-solid fa-user-clock',
                                ],
                                [
                                    'title'       => __( 'Pending Payouts', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d payout batches still need finance processing.', 'subscriptionpro' ), $pending_payouts ),
                                    'icon'        => 'fa-solid fa-wallet',
                                ],
                            ],
                            'style'   => 'timeline',
                            'compact' => false,
                        ],
                    ],
                ],
            ],
            'row_3'
        );
    }

    public function handle_admin_requests(): void {
        if ( ! is_admin() || ! current_user_can( $this->plugin->get_capability() ) ) {
            return;
        }

        if ( empty( $_GET['subscriptionpro_affiliate_export'] ) ) {
            return;
        }

        if ( empty( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ), 'subscriptionpro_affiliate_export' ) ) {
            return;
        }

        $modules = $this->plugin->modules->get_all_modules( true );
        $meta    = $modules['affiliate_system'] ?? [];

        if ( ! empty( $meta['license_required'] ) && 'free' !== (string) $meta['license_required'] && empty( $meta['license_ok'] ) ) {
            wp_die(
                esc_html__( 'Affiliate payout export is available in the premium edition only.', 'subscriptionpro' ),
                esc_html__( 'Premium Feature', 'subscriptionpro' ),
                [ 'response' => 403 ]
            );
        }

        if ( 'csv' !== sanitize_key( wp_unslash( (string) $_GET['subscriptionpro_affiliate_export'] ) ) ) {
            return;
        }

        $payouts = ( new \SubscriptionPro\modules\affiliate_system\db\AffiliatePayoutsTable() )->find_where( [], 5000, 0 );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="subscriptionpro-affiliate-payouts.csv"' );

        $handle = fopen( 'php://output', 'w' );

        if ( false === $handle ) {
            exit;
        }

        fputcsv( $handle, [ 'Affiliate ID', 'Amount', 'Currency', 'Status', 'Payment Reference', 'Requested At', 'Processed At' ] );

        foreach ( $payouts as $payout ) {
            fputcsv(
                $handle,
                [
                    (int) ( $payout['affiliate_id'] ?? 0 ),
                    round( (float) ( $payout['amount'] ?? 0 ), 2 ),
                    (string) ( $payout['currency'] ?? 'USD' ),
                    (string) ( $payout['status'] ?? 'pending' ),
                    (string) ( $payout['payment_reference'] ?? '' ),
                    (string) ( $payout['requested_at'] ?? '' ),
                    (string) ( $payout['processed_at'] ?? '' ),
                ]
            );
        }

        fclose( $handle );
        exit;
    }

    public function get_tracker(): AffiliateTracker {
        if ( null === $this->tracker ) {
            $this->tracker = new AffiliateTracker( $this->plugin );
        }

        return $this->tracker;
    }

    public function get_calculator(): AffiliateCommissionCalculator {
        if ( null === $this->calculator ) {
            $this->calculator = new AffiliateCommissionCalculator( $this->plugin );
        }

        return $this->calculator;
    }

    public function get_payout_manager(): AffiliatePayoutManager {
        if ( null === $this->payout_manager ) {
            $this->payout_manager = new AffiliatePayoutManager( $this->plugin );
        }

        return $this->payout_manager;
    }

    public function get_portal_shortcode(): AffiliatePortalShortcode {
        if ( null === $this->portal_shortcode ) {
            $this->portal_shortcode = new AffiliatePortalShortcode( $this->plugin );
        }

        return $this->portal_shortcode;
    }

    private function dashboard_page(): AffiliateDashboard {
        if ( null === $this->dashboard_page ) {
            $this->dashboard_page = new AffiliateDashboard( $this->plugin );
        }

        return $this->dashboard_page;
    }

    private function affiliates_page(): AffiliatesPage {
        if ( null === $this->affiliates_page ) {
            $this->affiliates_page = new AffiliatesPage( $this->plugin );
        }

        return $this->affiliates_page;
    }

    private function referrals_page(): ReferralsPage {
        if ( null === $this->referrals_page ) {
            $this->referrals_page = new ReferralsPage( $this->plugin );
        }

        return $this->referrals_page;
    }

    private function payouts_page(): PayoutsPage {
        if ( null === $this->payouts_page ) {
            $this->payouts_page = new PayoutsPage( $this->plugin );
        }

        return $this->payouts_page;
    }

    private function settings_page(): AffiliateSettingsPage {
        if ( null === $this->settings_page ) {
            $this->settings_page = new AffiliateSettingsPage( $this->plugin );
        }

        return $this->settings_page;
    }

    private function get_settings_schema(): array {
        return [
            'affiliate_enabled'                    => [ 'type' => 'bool', 'default' => true ],
            'affiliate_default_commission_type'    => [ 'type' => 'string', 'default' => 'percentage' ],
            'affiliate_default_commission_rate'    => [ 'type' => 'float', 'default' => 20 ],
            'affiliate_cookie_days'                => [ 'type' => 'int', 'default' => 30 ],
            'affiliate_auto_approve'               => [ 'type' => 'bool', 'default' => false ],
            'affiliate_hold_period_days'           => [ 'type' => 'int', 'default' => 14 ],
            'affiliate_registration_page_id'       => [ 'type' => 'int', 'default' => 0 ],
            'affiliate_terms_url'                  => [ 'type' => 'string', 'default' => '' ],
            'affiliate_marketing_materials_title'  => [ 'type' => 'string', 'default' => 'Partner Resources' ],
            'affiliate_marketing_links'            => [ 'type' => 'string', 'default' => "Primary landing page|" . home_url( '/' ) . "\nPricing page|" . home_url( '/pricing/' ) ],
            'affiliate_marketing_banners'          => [ 'type' => 'string', 'default' => '' ],
        ];
    }
}
