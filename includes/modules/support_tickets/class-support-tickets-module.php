<?php
/**
 * Support tickets module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets;

use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\dashboard\DashboardRegistry;
use SubscriptionPro\modules\support_tickets\ajax\TicketAjax;
use SubscriptionPro\modules\support_tickets\db\TicketCategoriesTable;
use SubscriptionPro\modules\support_tickets\db\TicketsTable;
use SubscriptionPro\modules\support_tickets\pages\TicketCategoriesPage;
use SubscriptionPro\modules\support_tickets\pages\TicketDetailPage;
use SubscriptionPro\modules\support_tickets\pages\TicketQueuePage;
use SubscriptionPro\modules\support_tickets\pages\TicketSettingsPage;
use SubscriptionPro\modules\support_tickets\pages\TicketsDashboard;
use SubscriptionPro\modules\support_tickets\schema\SupportTicketsSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SupportTicketsModule extends AbstractModule {

    private ?TicketManager $manager = null;

    private ?TicketFrontend $frontend = null;

    private ?TicketsDashboard $dashboard_page = null;

    private ?TicketQueuePage $queue_page = null;

    private ?TicketDetailPage $detail_page = null;

    private ?TicketCategoriesPage $categories_page = null;

    private ?TicketSettingsPage $settings_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'support_tickets_', 'support_tickets' );
    }

    public function get_id(): string {
        return 'support_tickets';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new SupportTicketsSchema() );
        }

        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'support_tickets', 'support_tickets_', $this->get_settings_schema() );
        }

        add_action( BillingCoreModule::HOOK_SUBSCRIPTION_CANCELLED, [ $this, 'handle_subscription_cancelled' ], 10, 1 );
        add_action( 'subscriptionpro/ticket/reply_added', [ $this, 'handle_staff_reply_notification' ], 10, 3 );
        add_action( BillingCoreModule::CRON_HOOK, [ $this, 'handle_daily_maintenance' ] );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 180, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_assets' ] );
        add_filter( 'subscriptionpro/subscriber_dashboard/enabled_tabs', [ $this, 'register_dashboard_tab' ] );
        add_action( 'subscriptionpro_dashboard_module_contribute_support_tickets', [ $this, 'contribute_to_dashboard' ], 10, 3 );

        ( new TicketAjax( $this->plugin ) )->register();
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'support-tickets-dashboard',
                'page_title'      => __( 'Support Tickets', 'subscriptionpro' ),
                'menu_title'      => __( 'Support Tickets', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->dashboard_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 185,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-life-ring',
            ],
            [
                'id'              => 'ticket-queue',
                'page_title'      => __( 'Ticket Queue', 'subscriptionpro' ),
                'menu_title'      => __( 'Queue', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->queue_page(), 'get_scheme' ],
                'parent_id'       => 'support-tickets-dashboard',
                'priority'        => 186,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-inbox',
            ],
            [
                'id'              => 'ticket-detail',
                'page_title'      => __( 'Ticket Detail', 'subscriptionpro' ),
                'menu_title'      => __( 'Detail', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->detail_page(), 'get_scheme' ],
                'parent_id'       => 'support-tickets-dashboard',
                'priority'        => 187,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-comments',
            ],
            [
                'id'              => 'ticket-categories',
                'page_title'      => __( 'Ticket Categories', 'subscriptionpro' ),
                'menu_title'      => __( 'Categories', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->categories_page(), 'get_scheme' ],
                'parent_id'       => 'support-tickets-dashboard',
                'priority'        => 188,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-tags',
            ],
            [
                'id'              => 'ticket-settings',
                'page_title'      => __( 'Ticket Settings', 'subscriptionpro' ),
                'menu_title'      => __( 'Settings', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->settings_page(), 'get_scheme' ],
                'parent_id'       => 'support-tickets-dashboard',
                'priority'        => 189,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-sliders',
            ],
        ];

        foreach ( $pages as $page ) {
            $admin->register_page( $page );
        }
    }

    public function enqueue_admin_assets(): void {
        // Admin styling is handled by the framework's global admin CSS.
        // Admin interactions (reply, update ticket) are driven by the renderer core JS.
        // No custom stylesheet or script needed.
    }

    public function enqueue_frontend_assets(): void {
        if ( is_admin() || ! is_singular() ) {
            return;
        }

        $post = get_post();

        if ( ! $post || ! has_shortcode( (string) $post->post_content, 'subscriptionpro_account_dashboard' ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        // Portal JS only — CSS is covered entirely by the subscriber-dashboard stylesheet.
        wp_enqueue_script(
            'subscriptionpro-support-tickets-portal',
            $module_url . 'assets/js/support-tickets-portal.js',
            [ 'jquery', 'subscriptionpro-subscriber-dashboard' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
    }

    public function register_dashboard_tab( $tabs ): array {
        $tabs = is_array( $tabs ) ? $tabs : [];

        $tabs['support_tickets'] = [
            'title'       => __( 'Support Tickets', 'subscriptionpro' ),
            'icon'        => 'fa-solid fa-life-ring',
            'ajax_action' => 'subscriptionpro_ticket_get_portal',
            'description' => __( 'Create new requests, follow staff replies, upload attachments, and review the status of your active support conversations.', 'subscriptionpro' ),
        ];

        return $tabs;
    }

    public function contribute_to_dashboard( array $module, DashboardRegistry $registry, $plugin ): void {
        unset( $module, $plugin );

        $tickets_table    = new TicketsTable();
        $categories_table = new TicketCategoriesTable();

        $open_tickets     = $tickets_table->count( [ 'status' => 'open' ] );
        $resolved_tickets = $tickets_table->count( [ 'status' => 'resolved' ] );
        $closed_tickets   = $tickets_table->count( [ 'status' => 'closed' ] );
        $categories_count = $categories_table->count();
        $high_priority    = $tickets_table->count( [ 'priority' => 'high' ] );
        $urgent_priority  = $tickets_table->count( [ 'priority' => 'urgent' ] );

        do_action(
            'subscriptionpro_dashboard_register_stat',
            [
                'id'       => 'support-open-tickets',
                'title'    => __( 'Open Tickets', 'subscriptionpro' ),
                'value'    => $open_tickets,
                'format'   => 'number',
                'icon'     => 'fa-solid fa-life-ring',
                'class'    => $open_tickets > 0 ? 'warning' : 'success',
                'priority' => 40,
                'span'     => 3,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_status',
            [
                'id'       => 'support-response-pressure',
                'text'     => __( 'Support Queue Pressure', 'subscriptionpro' ),
                'detail'   => sprintf(
                    /* translators: 1: high-priority count, 2: urgent count */
                    __( '%1$d high-priority and %2$d urgent conversations need review.', 'subscriptionpro' ),
                    $high_priority,
                    $urgent_priority
                ),
                'icon'     => 'fa-solid fa-headset',
                'badge'    => [
                    'text'       => ( $high_priority + $urgent_priority ) > 0 ? __( 'Action Needed', 'subscriptionpro' ) : __( 'Under Control', 'subscriptionpro' ),
                    'badge_type' => ( $high_priority + $urgent_priority ) > 0 ? 'warning' : 'success',
                ],
                'priority' => 25,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_coverage',
            [
                'id'       => 'support-resolution-ratio',
                'title'    => __( 'Ticket Resolution', 'subscriptionpro' ),
                'value'    => $resolved_tickets + $closed_tickets,
                'max'      => max( 1, $open_tickets + $resolved_tickets + $closed_tickets ),
                'status'   => $open_tickets > ( $resolved_tickets + $closed_tickets ) ? 'warning' : 'success',
                'label'    => sprintf(
                    /* translators: 1: resolved count, 2: closed count, 3: open count */
                    __( '%1$d resolved, %2$d closed, %3$d still open', 'subscriptionpro' ),
                    $resolved_tickets,
                    $closed_tickets,
                    $open_tickets
                ),
                'priority' => 25,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_tile',
            [
                'title'    => __( 'Support Desk', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-life-ring',
                'content'  => __( 'Review queue health, categories, and customer reply flow.', 'subscriptionpro' ),
                'footer'   => [
                    'label' => __( 'Open Support', 'subscriptionpro' ),
                    'url'   => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=support-tickets-dashboard' ),
                ],
                'priority' => 38,
            ]
        );

        $registry->add_extra_card(
            [
                'span'      => 6,
                'priority'  => 40,
                'component' => [
                    'type'  => 'card',
                    'title' => __( 'Support Operations', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-comments',
                    'data'  => [
                        [
                            'type'    => 'list',
                            'items'   => [
                                [
                                    'title'       => __( 'Open Queue', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d tickets are currently waiting for progress or reply.', 'subscriptionpro' ), $open_tickets ),
                                    'icon'        => 'fa-solid fa-inbox',
                                ],
                                [
                                    'title'       => __( 'Resolved Flow', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d tickets have already been resolved or closed.', 'subscriptionpro' ), $resolved_tickets + $closed_tickets ),
                                    'icon'        => 'fa-solid fa-circle-check',
                                ],
                                [
                                    'title'       => __( 'Support Categories', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%d categories are available to route incoming requests.', 'subscriptionpro' ), $categories_count ),
                                    'icon'        => 'fa-solid fa-tags',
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

        if ( 0 === $categories_count ) {
            do_action(
                'subscriptionpro_dashboard_register_recommendation',
                [
                    'title'        => __( 'Set Up Ticket Categories', 'subscriptionpro' ),
                    'description'  => __( 'Support Tickets is active, but there are no categories yet. Categories help route requests and power admin reporting.', 'subscriptionpro' ),
                    'priority'     => 'medium',
                    'action'       => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=ticket-categories' ),
                    'action_label' => __( 'Open Categories', 'subscriptionpro' ),
                ]
            );
        }
    }

    public function handle_subscription_cancelled( $subscription ): void {
        $subscription = is_array( $subscription ) ? $subscription : [];
        $user_id      = isset( $subscription['user_id'] ) ? (int) $subscription['user_id'] : 0;

        if ( $user_id <= 0 ) {
            return;
        }

        $open_tickets = $this->get_manager()->get_user_tickets( $user_id, [ 'open', 'waiting_on_customer', 'waiting_on_staff' ] );

        foreach ( $open_tickets as $ticket ) {
            $this->get_manager()->add_reply(
                (int) $ticket['id'],
                0,
                __( 'A related subscription was cancelled. Please review the account before continuing troubleshooting or commercial follow-up.', 'subscriptionpro' ),
                true,
                true
            );
        }
    }

    public function handle_staff_reply_notification( int $ticket_id, int $user_id, array $reply ): void {
        if ( $user_id <= 0 ) {
            return;
        }

        do_action(
            'subscriptionpro/mail/send',
            'ticket_reply_received',
            $user_id,
            [
                'ticket_number'  => (string) ( $reply['ticket_number'] ?? '' ),
                'ticket_subject' => (string) ( $reply['ticket_subject'] ?? '' ),
                'dashboard_url'  => $this->get_frontend()->get_dashboard_link(),
            ]
        );
    }

    public function handle_daily_maintenance(): void {
        if ( ! $this->plugin->settings->get_option( 'support_tickets_auto_close_enabled', true ) ) {
            return;
        }

        $days = max( 1, (int) $this->plugin->settings->get_option( 'support_tickets_auto_close_days', 7 ) );
        $this->get_manager()->auto_close_resolved_tickets( $days );
    }

    public function get_manager(): TicketManager {
        if ( null === $this->manager ) {
            $this->manager = new TicketManager( $this->plugin );
        }

        return $this->manager;
    }

    public function get_frontend(): TicketFrontend {
        if ( null === $this->frontend ) {
            $this->frontend = new TicketFrontend( $this->plugin, $this->get_manager() );
        }

        return $this->frontend;
    }

    private function dashboard_page(): TicketsDashboard {
        if ( null === $this->dashboard_page ) {
            $this->dashboard_page = new TicketsDashboard( $this->plugin );
        }

        return $this->dashboard_page;
    }

    private function queue_page(): TicketQueuePage {
        if ( null === $this->queue_page ) {
            $this->queue_page = new TicketQueuePage( $this->plugin );
        }

        return $this->queue_page;
    }

    private function detail_page(): TicketDetailPage {
        if ( null === $this->detail_page ) {
            $this->detail_page = new TicketDetailPage( $this->plugin );
        }

        return $this->detail_page;
    }

    private function categories_page(): TicketCategoriesPage {
        if ( null === $this->categories_page ) {
            $this->categories_page = new TicketCategoriesPage( $this->plugin );
        }

        return $this->categories_page;
    }

    private function settings_page(): TicketSettingsPage {
        if ( null === $this->settings_page ) {
            $this->settings_page = new TicketSettingsPage( $this->plugin );
        }

        return $this->settings_page;
    }

    private function get_settings_schema(): array {
        return [
            'support_tickets_auto_close_enabled'     => [ 'type' => 'bool', 'default' => true ],
            'support_tickets_auto_close_days'        => [ 'type' => 'int', 'default' => 7 ],
            'support_tickets_satisfaction_enabled'   => [ 'type' => 'bool', 'default' => true ],
            'support_tickets_notification_recipients'=> [ 'type' => 'string', 'default' => (string) get_option( 'admin_email', '' ) ],
        ];
    }
}
