<?php
/**
 * Onboarding module for the framework base plugin.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\onboarding;

use SubscriptionPro\modules\core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OnboardingModule extends AbstractModule {

    public const COMPLETE_OPTION = 'subscriptionpro_onboarding_complete';
    public const STEP_OPTION = 'subscriptionpro_onboarding_step';
    public const SITE_TYPE_OPTION = 'subscriptionpro_onboarding_site_type';
    public const SKIPPED_LICENSE_OPTION = 'subscriptionpro_onboarding_skipped_license';
    public const PAGE_SLUG = 'subscriptionpro-onboarding';
    public const NONCE_ACTION = 'subscriptionpro_admin_nonce';

    private const REDIRECT_TRANSIENT = 'subscriptionpro_activation_redirect';

    public function get_id(): string {
        return 'onboarding';
    }

    public function is_enabled(): bool {
        return true;
    }

    public function boot(): void {
        add_action( 'admin_menu', [ $this, 'register_wizard_page' ] );
        add_action( 'admin_init', [ $this, 'maybe_redirect_to_wizard' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_wizard_assets' ] );
        add_action( 'admin_footer-plugins.php', [ $this, 'render_deactivation_modal' ] );

        ( new \SubscriptionPro\modules\onboarding\ajax\OnboardingAjax( $this->plugin ) )->register();
        ( new \SubscriptionPro\modules\onboarding\ajax\DeactivationAjax( $this->plugin ) )->register();

        do_action( 'subscriptionpro/onboarding/booted', $this );
    }

    public function render_deactivation_modal(): void {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        ( new \SubscriptionPro\modules\onboarding\pages\DeactivationModal( $this->plugin ) )->render();
    }

    public function enqueue_wizard_assets( string $hook ): void {
        if ( 'admin_page_' . self::PAGE_SLUG !== $hook ) {
            return;
        }

        $url = defined( 'SUBSCRIPTIONPRO_URL' ) ? SUBSCRIPTIONPRO_URL : '';
        $ver = defined( 'SUBSCRIPTIONPRO_VERSION' ) ? SUBSCRIPTIONPRO_VERSION : '1.0.0';

        if ( '' === $url ) {
            return;
        }

        wp_enqueue_style( 'dashicons' );
        wp_enqueue_style( 'admin-base', $url . 'assets/css/admin-base.css', [], $ver );
        wp_enqueue_style( 'admin-components', $url . 'assets/css/admin-components.css', [ 'admin-base' ], $ver );
        wp_enqueue_style( 'admin-utilities', $url . 'assets/css/admin-utilities.css', [ 'admin-components' ], $ver );
        wp_enqueue_style( 'admin-theme', $url . 'assets/css/admin-theme.css', [ 'admin-components' ], $ver );
    }

    public function register_wizard_page(): void {
        add_submenu_page(
            '',
            __( 'SubscriptionPro Setup Wizard', 'subscriptionpro' ),
            __( 'Setup Wizard', 'subscriptionpro' ),
            'manage_options',
            self::PAGE_SLUG,
            [ $this, 'render_wizard' ]
        );
    }

    public function maybe_redirect_to_wizard(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( ! get_transient( self::REDIRECT_TRANSIENT ) ) {
            return;
        }

        if ( isset( $_GET['activate-multi'] ) ) {
            delete_transient( self::REDIRECT_TRANSIENT );
            return;
        }

        delete_transient( self::REDIRECT_TRANSIENT );

        if ( self::is_complete() ) {
            return;
        }

        $current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        if ( self::PAGE_SLUG === $current_page ) {
            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
        exit;
    }

    public function render_wizard(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'subscriptionpro' ) );
        }

        $page = new \SubscriptionPro\modules\onboarding\pages\OnboardingPage( $this->plugin );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $page->render();
    }

    public static function is_complete(): bool {
        return (bool) get_option( self::COMPLETE_OPTION, false );
    }

    public static function mark_complete(): void {
        update_option( self::COMPLETE_OPTION, true );
        update_option( self::STEP_OPTION, 5 );
    }
}
