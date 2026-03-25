<?php
/**
 * Subscription admin module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin;

use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\subscription_admin\ajax\SubscriptionAdminAjax;
use SubscriptionPro\modules\subscription_admin\pages\AdminActionLogPage;
use SubscriptionPro\modules\subscription_admin\pages\AdminToolsPage;
use SubscriptionPro\modules\subscription_admin\pages\CreateSubscriptionPage;
use SubscriptionPro\modules\subscription_admin\pages\ImportPage;
use SubscriptionPro\modules\subscription_admin\schema\SubscriptionAdminSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriptionAdminModule extends AbstractModule {

    public const IMPORT_CRON_HOOK = 'subscriptionpro_import_subscriptions';

    private ?ManualSubscriptionCreator $creator = null;

    private ?CreditNoteManager $credit_manager = null;

    private ?SubscriptionImporter $importer = null;

    private ?AdminToolsPage $tools_page = null;

    private ?CreateSubscriptionPage $create_page = null;

    private ?ImportPage $import_page = null;

    private ?AdminActionLogPage $log_page = null;

    public function get_id(): string {
        return 'subscription_admin';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new SubscriptionAdminSchema() );
        }

        add_action( self::IMPORT_CRON_HOOK, [ $this, 'process_import_job' ], 10, 1 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 260, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );

        ( new SubscriptionAdminAjax( $this->plugin ) )->register();
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'subscription-admin-tools',
                'page_title'      => __( 'Subscription Admin Tools', 'subscriptionpro' ),
                'menu_title'      => __( 'Admin Tools', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->tools_page(), 'get_scheme' ],
                'parent_id'       => 'billing-dashboard',
                'priority'        => 260,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-user-gear',
            ],
            [
                'id'              => 'create-subscription',
                'page_title'      => __( 'Create Subscription', 'subscriptionpro' ),
                'menu_title'      => __( 'Create Subscription', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->create_page(), 'get_scheme' ],
                'parent_id'       => 'subscription-admin-tools',
                'priority'        => 261,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-user-plus',
            ],
            [
                'id'              => 'subscription-import',
                'page_title'      => __( 'Import Subscriptions', 'subscriptionpro' ),
                'menu_title'      => __( 'Import', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->import_page(), 'get_scheme' ],
                'parent_id'       => 'subscription-admin-tools',
                'priority'        => 262,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-file-import',
            ],
            [
                'id'              => 'subscription-admin-log',
                'page_title'      => __( 'Admin Action Log', 'subscriptionpro' ),
                'menu_title'      => __( 'Action Log', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->log_page(), 'get_scheme' ],
                'parent_id'       => 'subscription-admin-tools',
                'priority'        => 263,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-list-check',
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

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'subscription-admin-tools', 'create-subscription', 'subscription-import', 'subscription-admin-log' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-subscription-admin',
            $module_url . 'assets/css/subscription-admin.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-subscription-admin',
            $module_url . 'assets/js/subscription-admin.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-subscription-admin',
            'subscriptionproSubscriptionAdmin',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
            ]
        );
    }

    public function process_import_job( string $token ): void {
        $job = $this->importer()->process_job( $token, 50 );

        if ( isset( $job['status'] ) && 'processing' === $job['status'] ) {
            wp_schedule_single_event( time() + 10, self::IMPORT_CRON_HOOK, [ $token ] );
        }
    }

    public function creator(): ManualSubscriptionCreator {
        if ( null === $this->creator ) {
            $this->creator = new ManualSubscriptionCreator( $this->plugin );
        }

        return $this->creator;
    }

    public function credit_manager(): CreditNoteManager {
        if ( null === $this->credit_manager ) {
            $this->credit_manager = new CreditNoteManager( $this->plugin );
        }

        return $this->credit_manager;
    }

    public function importer(): SubscriptionImporter {
        if ( null === $this->importer ) {
            $this->importer = new SubscriptionImporter( $this->plugin );
        }

        return $this->importer;
    }

    private function tools_page(): AdminToolsPage {
        if ( null === $this->tools_page ) {
            $this->tools_page = new AdminToolsPage( $this->plugin );
        }

        return $this->tools_page;
    }

    private function create_page(): CreateSubscriptionPage {
        if ( null === $this->create_page ) {
            $this->create_page = new CreateSubscriptionPage( $this->plugin );
        }

        return $this->create_page;
    }

    private function import_page(): ImportPage {
        if ( null === $this->import_page ) {
            $this->import_page = new ImportPage( $this->plugin );
        }

        return $this->import_page;
    }

    private function log_page(): AdminActionLogPage {
        if ( null === $this->log_page ) {
            $this->log_page = new AdminActionLogPage( $this->plugin );
        }

        return $this->log_page;
    }
}
