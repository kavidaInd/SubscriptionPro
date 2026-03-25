<?php
/**
 * Subscriber dashboard module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscriber_dashboard;

use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\dashboard\DashboardRegistry;
use SubscriptionPro\modules\subscriber_dashboard\ajax\SubscriberDashboardAjax;
use SubscriptionPro\modules\subscriber_dashboard\pages\SubscriberDashboardAdminPage;
use SubscriptionPro\modules\subscriber_dashboard\pages\SubscriberDashboardSettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriberDashboardModule extends AbstractModule {

    private ?SubscriberDashboardShortcode $shortcode = null;
    private ?SubscriberDashboardAdminPage $dashboard_page = null;
    private ?SubscriberDashboardSettingsPage $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'subscriber_dashboard_', 'subscriber_dashboard' );
    }

    public function get_id(): string {
        return 'subscriber_dashboard';
    }

    public function boot(): void {
        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema(
                'subscriber_dashboard',
                'subscriber_dashboard_',
                $this->get_settings_schema()
            );
        }

        add_shortcode( 'subscriptionpro_account_dashboard', [ $this->get_shortcode(), 'render' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_assets' ] );
        add_action( 'template_redirect', [ $this, 'maybe_boot_portal_context' ], 20 );
        add_filter( 'subscriptionpro/subscriber_dashboard/enabled_tabs', [ $this, 'register_default_tabs' ] );
        add_filter( 'subscriptionpro/subscriber_dashboard/overview_cards', [ $this, 'register_overview_cards' ] );
        add_filter( 'subscriptionpro/subscriber_dashboard/portal_actions', [ $this, 'register_portal_actions' ] );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 90, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'subscriptionpro_dashboard_module_contribute_subscriber_dashboard', [ $this, 'contribute_to_dashboard' ], 10, 3 );

        ( new SubscriberDashboardAjax( $this->plugin ) )->register();
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'subscriber-portal-dashboard',
                'page_title'      => __( 'Subscriber Portal', 'subscriptionpro' ),
                'menu_title'      => __( 'Subscriber Portal', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->dashboard_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 96,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-id-card',
            ],
            [
                'id'              => 'subscriber-portal-settings',
                'page_title'      => __( 'Subscriber Portal Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'Settings', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->settings_page(), 'get_scheme' ],
                'parent_id'       => 'subscriber-portal-dashboard',
                'priority'        => 97,
                'group'           => 'Commerce',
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

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'subscriber-portal-dashboard', 'subscriber-portal-settings' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-subscriber-portal-admin',
            $module_url . 'assets/css/subscriber-dashboard-admin.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );
    }

    public function enqueue_frontend_assets(): void {
        if ( is_admin() || ! is_singular() ) {
            return;
        }

        $post = get_post();
        if ( ! $post ) {
            return;
        }

        if ( ! has_shortcode( (string) $post->post_content, 'subscriptionpro_account_dashboard' ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-subscriber-dashboard',
            $module_url . 'assets/css/subscriber-dashboard.css',
            [],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-subscriber-dashboard',
            $module_url . 'assets/js/subscriber-dashboard.js',
            [ 'jquery' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-subscriber-dashboard',
            'subscriptionproSubscriberDashboard',
            [
                'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
                'nonce'       => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
                'loginUrl'    => wp_login_url( get_permalink( $post ) ),
                'dashboardUrl'=> get_permalink( $post ),
                'gatewayActions' => [
                    'stripe' => [
                        'action' => 'subscriptionpro_stripe_create_session',
                        'nonce'  => wp_create_nonce( 'subscriptionpro_stripe_checkout' ),
                    ],
                    'paypal' => [
                        'action' => 'subscriptionpro_paypal_create_subscription',
                        'nonce'  => wp_create_nonce( 'subscriptionpro_paypal_checkout' ),
                    ],
                    'paddle' => [
                        'action' => 'subscriptionpro_paddle_create_checkout',
                        'nonce'  => wp_create_nonce( 'subscriptionpro_paddle_checkout' ),
                    ],
                    'razorpay' => [
                        'action' => 'subscriptionpro_razorpay_create_order',
                        'nonce'  => wp_create_nonce( 'subscriptionpro_razorpay_checkout' ),
                    ],
                ],
                'strings'     => [
                    'loading'         => __( 'Loading your account data…', 'subscriptionpro' ),
                    'loadFailed'      => __( 'We could not load this section right now.', 'subscriptionpro' ),
                    'confirmCancel'   => __( 'Cancel this subscription at period end?', 'subscriptionpro' ),
                    'confirmPause'    => __( 'Pause this subscription?', 'subscriptionpro' ),
                    'confirmResume'   => __( 'Resume this subscription now?', 'subscriptionpro' ),
                    'selectPlan'      => __( 'Please choose a plan before continuing.', 'subscriptionpro' ),
                    'selectRetentionPlan' => __( 'Choose a lower-priced plan before using the downgrade offer.', 'subscriptionpro' ),
                    'confirmDowngrade' => __( 'Switch to the selected lower-priced plan at the next renewal?', 'subscriptionpro' ),
                    'confirmDelete'   => __( 'Remove this payment method?', 'subscriptionpro' ),
                    'saved'           => __( 'Your preferences have been saved.', 'subscriptionpro' ),
                    'loginRequired'   => __( 'Please sign in to view your account dashboard.', 'subscriptionpro' ),
                    'emptyState'      => __( 'Nothing is available in this section yet.', 'subscriptionpro' ),
                    'missingReference' => __( 'Please enter your payment reference before submitting a manual payment request.', 'subscriptionpro' ),
                    'openingCheckout'  => __( 'Opening secure checkout…', 'subscriptionpro' ),
                    'manualSubmitted'  => __( 'Manual payment request submitted.', 'subscriptionpro' ),
                    'resumeSuccess'    => __( 'Subscription resumed.', 'subscriptionpro' ),
                    'checkoutUnavailable' => __( 'This payment option is not available right now.', 'subscriptionpro' ),
                ],
            ]
        );
    }

    public function maybe_boot_portal_context(): void {
        if ( is_admin() || ! is_user_logged_in() || ! is_singular() ) {
            return;
        }

        $post = get_post();
        if ( ! $post ) {
            return;
        }

        if ( has_shortcode( (string) $post->post_content, 'subscriptionpro_account_dashboard' ) ) {
            do_action( 'subscriptionpro/subscriber_dashboard/context_booted', get_current_user_id(), $post );
        }
    }

    public function register_default_tabs( $tabs ): array {
        $tabs = is_array( $tabs ) ? $tabs : [];
        $settings = $this->plugin->settings->get_module_settings( 'subscriber_dashboard' );

        $defaults = [
            'overview'        => [ 'title' => __( 'Overview', 'subscriptionpro' ), 'icon' => 'fa-solid fa-gauge-high', 'ajax_action' => 'subscriptionpro_dash_get_overview' ],
            'subscriptions'   => [ 'title' => __( 'Subscriptions', 'subscriptionpro' ), 'icon' => 'fa-solid fa-repeat', 'ajax_action' => 'subscriptionpro_dash_get_subscriptions' ],
            'invoices'        => [ 'title' => __( 'Invoices', 'subscriptionpro' ), 'icon' => 'fa-solid fa-file-invoice-dollar', 'ajax_action' => 'subscriptionpro_dash_get_invoices' ],
            'license_keys'    => [ 'title' => __( 'License Keys', 'subscriptionpro' ), 'icon' => 'fa-solid fa-key', 'ajax_action' => 'subscriptionpro_dash_get_license_keys' ],
            'payment_methods' => [ 'title' => __( 'Payment Methods', 'subscriptionpro' ), 'icon' => 'fa-solid fa-credit-card', 'ajax_action' => 'subscriptionpro_dash_get_payment_methods' ],
            'billing_portal'  => [ 'title' => __( 'Manage Billing', 'subscriptionpro' ), 'icon' => 'fa-solid fa-arrow-up-right-from-square', 'ajax_action' => 'subscriptionpro_dash_get_billing_portal' ],
            'profile'         => [ 'title' => __( 'Profile & Preferences', 'subscriptionpro' ), 'icon' => 'fa-solid fa-user-gear', 'ajax_action' => 'subscriptionpro_dash_get_profile' ],
        ];

        if ( empty( $settings['subscriber_dashboard_show_license_keys'] ) ) {
            unset( $defaults['license_keys'] );
        }

        if ( empty( $settings['subscriber_dashboard_show_billing_portal'] ) ) {
            unset( $defaults['billing_portal'] );
        }

        return array_merge( $defaults, $tabs );
    }

    public function register_overview_cards( $cards ): array {
        $cards = is_array( $cards ) ? $cards : [];

        $defaults = [
            'active_plan' => [
                'title' => __( 'Active Plan', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-layer-group',
            ],
            'next_billing' => [
                'title' => __( 'Next Billing', 'subscriptionpro' ),
                'icon'  => 'fa-regular fa-calendar',
            ],
            'license_status' => [
                'title' => __( 'License Status', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-key',
            ],
            'payment_method' => [
                'title' => __( 'Default Payment Method', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-credit-card',
            ],
        ];

        return array_merge( $defaults, $cards );
    }

    public function register_portal_actions( $actions ): array {
        $actions = is_array( $actions ) ? $actions : [];

        $defaults = [
            'manage_billing' => [
                'label' => __( 'Manage Billing', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-arrow-up-right-from-square',
                'style' => 'primary',
            ],
            'change_plan' => [
                'label' => __( 'Switch Plan', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-shuffle',
                'style' => 'secondary',
            ],
            'pause_offer' => [
                'label' => __( 'Pause Instead', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-circle-pause',
                'style' => 'secondary',
            ],
            'save_offer' => [
                'label' => __( 'Review Save Options', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-life-ring',
                'style' => 'secondary',
            ],
            'download_invoice' => [
                'label' => __( 'Download Latest Invoice', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-download',
                'style' => 'secondary',
            ],
        ];

        return array_merge( $defaults, $actions );
    }

    public function contribute_to_dashboard( array $module, DashboardRegistry $registry, $plugin ): void {
        unset( $module, $plugin );

        $settings = $this->plugin->settings->get_module_settings( 'subscriber_dashboard' );
        $pages    = get_posts(
            [
                'post_type'              => 'page',
                'post_status'            => 'publish',
                'posts_per_page'         => 5,
                'no_found_rows'          => true,
                'ignore_sticky_posts'    => true,
                'cache_results'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'lazy_load_term_meta'    => false,
                's'                      => 'subscriptionpro_account_dashboard',
            ]
        );

        $portal_pages = array_values(
            array_filter(
                $pages,
                static fn( $post ): bool => $post instanceof \WP_Post && has_shortcode( (string) $post->post_content, 'subscriptionpro_account_dashboard' )
            )
        );

        $portal_enabled = empty( $settings['subscriber_dashboard_enabled'] ) ? false : true;
        $page_count     = count( $portal_pages );
        $billing_portal = empty( $settings['subscriber_dashboard_show_billing_portal'] ) ? 0 : 1;
        $license_keys   = empty( $settings['subscriber_dashboard_show_license_keys'] ) ? 0 : 1;

        do_action(
            'subscriptionpro_dashboard_register_status',
            [
                'id'       => 'subscriber-portal-readiness',
                'text'     => __( 'Subscriber Portal Readiness', 'subscriptionpro' ),
                'detail'   => sprintf(
                    /* translators: 1: number of published portal pages */
                    __( '%1$d published portal page(s) were detected with the account dashboard shortcode.', 'subscriptionpro' ),
                    $page_count
                ),
                'icon'     => 'fa-solid fa-id-card',
                'badge'    => [
                    'text'       => ( $portal_enabled && $page_count > 0 ) ? __( 'Ready', 'subscriptionpro' ) : __( 'Setup Needed', 'subscriptionpro' ),
                    'badge_type' => ( $portal_enabled && $page_count > 0 ) ? 'success' : 'warning',
                ],
                'priority' => 22,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_coverage',
            [
                'id'       => 'subscriber-portal-capabilities',
                'title'    => __( 'Portal Capabilities Enabled', 'subscriptionpro' ),
                'value'    => $billing_portal + $license_keys,
                'max'      => 2,
                'status'   => ( $billing_portal + $license_keys ) < 2 ? 'info' : 'success',
                'label'    => sprintf(
                    /* translators: 1: enabled capabilities, 2: total capabilities */
                    __( '%1$d of %2$d advanced self-service features are enabled.', 'subscriptionpro' ),
                    $billing_portal + $license_keys,
                    2
                ),
                'priority' => 22,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_tile',
            [
                'title'    => __( 'Subscriber Portal', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-id-card',
                'content'  => __( 'Review account-dashboard readiness, publishing status, and self-service visibility.', 'subscriptionpro' ),
                'footer'   => [
                    'label' => __( 'Open Portal', 'subscriptionpro' ),
                    'url'   => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=subscriber-portal-dashboard' ),
                ],
                'priority' => 26,
            ]
        );

        $registry->add_extra_card(
            [
                'span'      => 6,
                'priority'  => 26,
                'component' => [
                    'type'  => 'card',
                    'title' => __( 'Portal Checklist', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-list-check',
                    'data'  => [
                        [
                            'type'    => 'list',
                            'items'   => [
                                [
                                    'title'       => __( 'Portal Enabled', 'subscriptionpro' ),
                                    'description' => $portal_enabled ? __( 'Customer account dashboard is enabled in settings.', 'subscriptionpro' ) : __( 'Enable the portal settings before sending customers to it.', 'subscriptionpro' ),
                                    'icon'        => 'fa-solid fa-power-off',
                                ],
                                [
                                    'title'       => __( 'Published Pages', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d published page(s) currently contain the dashboard shortcode.', 'subscriptionpro' ), $page_count ),
                                    'icon'        => 'fa-solid fa-file-lines',
                                ],
                                [
                                    'title'       => __( 'Advanced Self-Service', 'subscriptionpro' ),
                                    'description' => sprintf( __( 'Billing portal and license visibility toggles account for %d enabled features.', 'subscriptionpro' ), $billing_portal + $license_keys ),
                                    'icon'        => 'fa-solid fa-sliders',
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

        if ( ! $portal_enabled || 0 === $page_count ) {
            do_action(
                'subscriptionpro_dashboard_register_recommendation',
                [
                    'title'        => __( 'Publish the Account Dashboard', 'subscriptionpro' ),
                    'description'  => __( 'The subscriber portal module is active, but customers will not see it until the dashboard is enabled and the shortcode is published on a page.', 'subscriptionpro' ),
                    'priority'     => 'high',
                    'action'       => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=subscriber-portal-dashboard' ),
                    'action_label' => __( 'Review Portal Setup', 'subscriptionpro' ),
                ]
            );
        }
    }

    public function get_shortcode(): SubscriberDashboardShortcode {
        if ( null === $this->shortcode ) {
            $this->shortcode = new SubscriberDashboardShortcode( $this->plugin );
        }

        return $this->shortcode;
    }

    private function dashboard_page(): SubscriberDashboardAdminPage {
        if ( null === $this->dashboard_page ) {
            $this->dashboard_page = new SubscriberDashboardAdminPage( $this->plugin );
        }

        return $this->dashboard_page;
    }

    private function settings_page(): SubscriberDashboardSettingsPage {
        if ( null === $this->settings_page ) {
            $this->settings_page = new SubscriberDashboardSettingsPage( $this->plugin );
        }

        return $this->settings_page;
    }

    private function get_settings_schema(): array {
        return [
            'subscriber_dashboard_enabled'                 => [ 'type' => 'bool', 'default' => true ],
            'subscriber_dashboard_show_usage_summary'      => [ 'type' => 'bool', 'default' => true ],
            'subscriber_dashboard_show_billing_portal'     => [ 'type' => 'bool', 'default' => true ],
            'subscriber_dashboard_show_license_keys'       => [ 'type' => 'bool', 'default' => true ],
            'subscriber_dashboard_allow_pause_requests'    => [ 'type' => 'bool', 'default' => true ],
            'subscriber_dashboard_allow_cancel_requests'   => [ 'type' => 'bool', 'default' => true ],
            'subscriber_dashboard_allow_plan_changes'      => [ 'type' => 'bool', 'default' => true ],
            'subscriber_dashboard_enable_retention_offers' => [ 'type' => 'bool', 'default' => true ],
        ];
    }
}
