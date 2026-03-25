<?php
/**
 * AbstractAjaxHandler — Reusable base class for all module AJAX classes.
 *
 * Provides the same verified, working patterns used by LoginLimiterAjax
 * as a reusable base so every module AJAX class gets consistent security,
 * table access, and response handling without repeating boilerplate.
 *
 * ## Usage
 *
 *   class MyModuleAjax extends AbstractAjaxHandler {
 *
 *       // 1. Declare the nonce action used by all handlers in this class.
 *       protected const NONCE = 'subscriptionpro_admin_nonce';
 *
 *       // 2. Register actions — use register_actions() for the full config API.
 *       public function register(): void {
 *
 *           // Option A — via AjaxManager (central logging, rate-limiting, filters):
 *           $this->register_actions( [
 *               // Logged-in only (default)
 *               'subscriptionpro_mymodule_save'   => [ $this, 'handle_save'   ],
 *               // Public (guest + admin), no cap check
 *               'subscriptionpro_mymodule_verify' => [
 *                   'handler' => [ $this, 'handle_verify' ],
 *                   'public'  => true,
 *                   'cap'     => '',
 *               ],
 *               // Guest-only endpoint
 *               'subscriptionpro_mymodule_otp' => [
 *                   'handler'     => [ $this, 'handle_otp' ],
 *                   'nopriv_only' => true,
 *                   'cap'         => '',
 *               ],
 *           ] );
 *
 *           // Option B — direct WordPress hooks (bypasses AjaxManager):
 *           $this->add_priv_action(   'subscriptionpro_mymodule_list',   [ $this, 'handle_list' ] );
 *           $this->add_public_action( 'subscriptionpro_mymodule_search', [ $this, 'handle_search' ] );
 *       }
 *
 *       public function handle_save(): void {
 *           $this->verify();              // nonce + login check
 *           $t = $this->t( 'my_table' ); // fresh DB table lookup
 *           // ... do work ...
 *           wp_send_json_success( [ 'message' => 'Saved.' ] );
 *       }
 *
 *       public function handle_verify(): void {
 *           $this->verify_nonce_only();   // nonce only — no login required
 *           // ...
 *       }
 *   }
 *
 * ## What this provides
 *
 *  verify()            — check_ajax_referer( NONCE ) + is_user_logged_in()
 *  verify_nonce_only() — check_ajax_referer( NONCE ) only (guest-safe)
 *  verify_cap( $cap )  — nonce + specific capability check
 *  t( $key )           — fresh DB table lookup (no static cache)
 *  send_success()      — wp_send_json_success() wrapper
 *  send_error()        — wp_send_json_error() wrapper + wp_die()
 *  save_export()       — write file to uploads and return URL (same as LL)
 *  sanitize_fields()   — from ModuleAjaxSettingsTrait
 *
 * @package SubscriptionPro\modules\core
 */

namespace SubscriptionPro\modules\core;

use SubscriptionPro\Plugin;
use SubscriptionPro\support\AjaxResponseBuilder;
use SubscriptionPro\support\LicenseInfo;
use SubscriptionPro\support\UpgradeManager;

if ( ! defined( 'ABSPATH' ) ) { exit; }

abstract class AbstractAjaxHandler {

    use ModuleAjaxSettingsTrait;

    /**
     * The nonce action string for all handlers in this class.
     * Override in subclass: protected const NONCE = 'subscriptionpro_admin_nonce';
     */
    protected const NONCE = 'subscriptionpro_admin_nonce';

    /** @var Plugin */
    protected Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    // ── Registration helpers ──────────────────────────────────────────────────

    /**
     * Register a map of actions via AjaxManager.
     *
     * Each entry is either:
     *   'action_name' => callable                   — admin-only, default nonce
     *   'action_name' => [                          — full config
     *       'handler'     => callable,              (required)
     *       'nonce'       => string,                (default: static::NONCE)
     *       'public'      => bool,                  (default: false)
     *       'nopriv_only' => bool,                  (default: false)
     *       'cap'         => string,                (default: 'manage_options')
     *       'rate_limit'  => int,                   (default: -1 = filter default)
     *   ]
     *
     * @param array $map  action => callable|config-array pairs.
     */
    protected function register_actions( array $map ): void {
        $ajax = $this->plugin->ajax;
        foreach ( $map as $action => $entry ) {
            if ( is_callable( $entry ) ) {
                // Simple callable — admin-only, module nonce.
                $ajax->register_action( $action, $entry, [
                    'nonce' => static::NONCE,
                    'cap'   => 'manage_options',
                ] );
            } else {
                // Config array — extract handler and forward the rest.
                $handler = $entry['handler'] ?? null;
                if ( ! $handler || ! is_callable( $handler ) ) {
                    continue;
                }
                $cfg = array_merge( [
                    'nonce'       => static::NONCE,
                    'cap'         => 'manage_options',
                    'public'      => false,
                    'nopriv_only' => false,
                    'rate_limit'  => -1,
                ], array_diff_key( $entry, [ 'handler' => true ] ) );

                $ajax->register_action( $action, $handler, $cfg );
            }
        }
    }

    /**
     * Register a logged-in-only action directly via add_action (bypasses AjaxManager).
     * Use this when you need to avoid AjaxManager's nonce + rate-limit pipeline
     * and handle security entirely in the handler (e.g. LoginLimiterAjax pattern).
     */
    protected function add_priv_action( string $action, callable $handler ): void {
        add_action( 'wp_ajax_' . $action, $handler );
    }

    /**
     * Register an action for both logged-in and guest users directly.
     */
    protected function add_public_action( string $action, callable $handler ): void {
        add_action( 'wp_ajax_'        . $action, $handler );
        add_action( 'wp_ajax_nopriv_' . $action, $handler );
    }

    /**
     * Register an action for guest users only directly.
     */
    protected function add_nopriv_action( string $action, callable $handler ): void {
        add_action( 'wp_ajax_nopriv_' . $action, $handler );
    }

    // ── Security helpers ──────────────────────────────────────────────────────

    /**
     * Verify nonce AND require the user to be logged in.
     * Suitable for any credential-management or settings handler.
     * Sends a 403 JSON error and dies on failure.
     */
    protected function verify(): void {
        if ( ! $this->is_valid_ajax_nonce( static::NONCE ) ) {
            $this->send_security_error( __( 'Security check failed.', 'subscriptionpro' ), 'nonce_failed' );
        }
        if ( ! is_user_logged_in() ) {
            $this->send_security_error( __( 'Permission denied.', 'subscriptionpro' ), 'permission_denied' );
        }
    }

    /**
     * Verify nonce only — does NOT require login.
     * Use for handlers called from the login page (auth, recovery-code flows).
     */
    protected function verify_nonce_only(): void {
        if ( ! $this->is_valid_ajax_nonce( static::NONCE ) ) {
            $this->send_security_error( __( 'Security check failed.', 'subscriptionpro' ), 'nonce_failed' );
        }
    }

    /**
     * Verify nonce AND a specific WordPress capability.
     * Use when the required capability differs from 'manage_options'.
     *
     * @param string $cap  WordPress capability string.
     */
    protected function verify_cap( string $cap = 'manage_options' ): void {
        $this->verify_nonce_only();
        if ( ! current_user_can( $cap ) ) {
            $this->send_security_error( __( 'Insufficient permissions.', 'subscriptionpro' ), 'permission_denied' );
        }
    }

    /**
     * Send a standardized permission/nonce failure response.
     *
     * @param string $message Human-readable error.
     * @param string $code    Machine-readable code.
     * @return void
     */
    protected function send_security_error( string $message, string $code ): void {
        AjaxResponseBuilder::make()
            ->error( $message, $code )
            ->addNotification( $message, 'error' )
            ->send( 403 );
    }

    /**
     * Accept the new SubscriptionPro admin nonce while preserving the copied
     * SubscriptionPro admin nonce as a compatibility alias for existing JS.
     *
     * @param string $nonce_action Primary nonce action to verify.
     * @return bool
     */
    protected function is_valid_ajax_nonce( string $nonce_action ): bool {
        $nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';

        if ( '' === $nonce ) {
            return false;
        }

        $valid_actions = array_unique(
            array_filter(
                [
                    $nonce_action,
                    'subscriptionpro_admin_nonce',
                ]
            )
        );

        foreach ( $valid_actions as $action ) {
            if ( wp_verify_nonce( $nonce, $action ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return a consistent Pro upgrade response for paid actions.
     */
    protected function require_pro_feature( string $feature_key, string $action_description = '' ): void {
        if ( LicenseInfo::instance()->isPro() ) {
            return;
        }

        UpgradeManager::soft_gate_response( $feature_key, $action_description );
    }

    /**
     * Soft-block mutating actions for premium modules on the free tier.
     *
     * Read-only dashboard/listing endpoints should remain available. Mutating
     * actions such as save/create/update/delete/test/process should call this
     * helper after capability verification and before performing writes.
     *
     * @param string $module_id           Registered module slug.
     * @param string $module_name         Human-readable module name.
     * @param string $action_description  Human-readable action summary.
     * @return void
     */
    protected function require_module_write_access( string $module_id, string $module_name, string $action_description ): void {
        $manager = $this->plugin->modules->get_module_manager();

        if ( ! $manager ) {
            return;
        }

        $modules = $manager->get_all_modules( true );
        $module  = $modules[ $module_id ] ?? null;

        if ( ! is_array( $module ) ) {
            return;
        }

        $license_required = (string) ( $module['license_required'] ?? 'free' );
        $license_ok       = (bool) ( $module['license_ok'] ?? true );

        if ( 'free' === $license_required || $license_ok ) {
            return;
        }

        $message = sprintf(
            /* translators: 1: action description, 2: module name, 3: required tier */
            __( 'To %1$s in %2$s, you need the %3$s plan. This module is soft-gated on free, so you can view data but not save changes.', 'subscriptionpro' ),
            $action_description,
            $module_name,
            strtoupper( $license_required )
        );

        AjaxResponseBuilder::make()
            ->error( $message, 'upgrade_required' )
            ->addData( 'module_id', $module_id )
            ->addData( 'module_name', $module_name )
            ->addData( 'license_required', $license_required )
            ->addData( 'upgrade_url', $manager->get_upgrade_url() )
            ->addNotification( $message, 'warning', 7000 )
            ->send( 200 );
    }

    // ── Database helpers ──────────────────────────────────────────────────────

    /**
     * Retrieve a registered DB table by its short key.
     *
     * Calls get_db_tables() fresh on every invocation — no static cache —
     * matching the pattern used by LoginLimiterAjax which is known to work
     * reliably across all request types including AJAX.
     *
     * @param  string $key  Short key registered in the module schema (e.g. 'passkeys').
     * @return \SubscriptionPro\db\BaseTable|null
     */
    protected function t( string $key ) {
        $db = $this->plugin->modules->get_db_tables();
        return $db ? $db->get_table( $key ) : null;
    }

    // ── Response helpers ──────────────────────────────────────────────────────

    /**
     * Send a JSON success response.
     *
     * @param array $data  Payload merged into the `data` key.
     */
    protected function send_success( array $data = [] ): void {
        $message = isset( $data['message'] ) ? sanitize_text_field( (string) $data['message'] ) : '';
        $builder = AjaxResponseBuilder::make()->success( $message, $data );

        if ( $message ) {
            $builder->addNotification( $message, 'success' );
        }

        if ( ! empty( $data['download_url'] ) && is_string( $data['download_url'] ) ) {
            $builder->download( $data['download_url'] );
        }

        if ( ! empty( $data['redirect'] ) && is_string( $data['redirect'] ) ) {
            $builder->addRedirect( $data['redirect'] );
        }

        if ( array_key_exists( 'reload', $data ) ) {
            $delay = true === $data['reload'] ? 300 : max( 0, (int) $data['reload'] );
            $builder->addReload( $delay );
        }

        foreach ( $this->normalize_scalar_list( $data['reset_form'] ?? $data['reset_forms'] ?? [] ) as $form_id ) {
            $builder->resetForm( $form_id );
        }

        foreach ( $this->normalize_scalar_list( $data['enable_form'] ?? $data['enable_forms'] ?? [] ) as $form_id ) {
            $builder->enableForm( $form_id );
        }

        foreach ( $this->normalize_scalar_list( $data['disable_form'] ?? $data['disable_forms'] ?? [] ) as $form_id ) {
            $builder->disableForm( $form_id );
        }

        foreach ( $this->normalize_named_payloads( $data['populate_form'] ?? $data['populate_forms'] ?? [] ) as $payload ) {
            $builder->populateForm(
                (string) $payload['id'],
                is_array( $payload['data'] ?? null ) ? $payload['data'] : []
            );
        }

        foreach ( $this->normalize_scalar_list( $data['refresh_widget'] ?? $data['refresh_widgets'] ?? [] ) as $widget_id ) {
            $builder->refreshWidget( $widget_id );
        }

        foreach ( $this->normalize_scalar_list( $data['reload_table'] ?? $data['reload_tables'] ?? [] ) as $table_id ) {
            $builder->reloadDataTable( $table_id );
        }

        foreach ( $this->normalize_selector_actions( $data['update_target'] ?? $data['update_targets'] ?? [] ) as $action ) {
            $builder->addUpdate( (string) $action['selector'], (string) $action['content'], (string) ( $action['method'] ?? 'html' ) );
        }

        foreach ( $this->normalize_selector_actions( $data['replace_target'] ?? $data['replace_targets'] ?? [] ) as $action ) {
            $builder->addReplace( (string) $action['selector'], (string) $action['content'], (bool) ( $action['animate'] ?? true ) );
        }

        foreach ( $this->normalize_selector_actions( $data['append_target'] ?? $data['append_targets'] ?? [] ) as $action ) {
            $builder->addAppend( (string) $action['selector'], (string) $action['content'], (bool) ( $action['animate'] ?? true ) );
        }

        foreach ( $this->normalize_selector_actions( $data['prepend_target'] ?? $data['prepend_targets'] ?? [] ) as $action ) {
            $builder->addPrepend( (string) $action['selector'], (string) $action['content'], (bool) ( $action['animate'] ?? true ) );
        }

        foreach ( $this->normalize_scalar_list( $data['remove_selector'] ?? $data['remove_selectors'] ?? [] ) as $selector ) {
            $builder->addRemove( $selector );
        }

        if ( ! empty( $data['focus_selector'] ) && is_string( $data['focus_selector'] ) ) {
            $builder->focusElement( $data['focus_selector'], ! empty( $data['focus_select'] ), max( 0, (int) ( $data['focus_delay'] ?? 0 ) ) );
        }

        foreach ( $this->normalize_trigger_actions( $data['trigger_event'] ?? $data['trigger_events'] ?? [] ) as $action ) {
            $builder->triggerEvent(
                (string) $action['event'],
                isset( $action['selector'] ) ? (string) $action['selector'] : null,
                $action['data'] ?? null
            );
        }

        $builder->send( 200 );
    }

    /**
     * Send a JSON error response and terminate the request.
     *
     * @param string $message  Human-readable error message.
     * @param int    $status   HTTP status code (default 400).
     * @param string $code     Machine-readable error code (default 'error').
     */
    protected function send_error( string $message, int $status = 400, string $code = 'error' ): void {
        AjaxResponseBuilder::make()
            ->error( $message, $code )
            ->addNotification( $message, 'error' )
            ->send( $status );
    }

    // ── Export helper ─────────────────────────────────────────────────────────

    /**
     * Write $content to a file in the plugin's private exports directory and
     * return the public URL.  Matches the save_export() pattern in LoginLimiterAjax.
     *
     * @param string $filename  Filename only (no path separators).
     * @param string $content   File content.
     * @return string  Public URL for the exported file.
     */
    protected function save_export( string $filename, string $content ): string {
        $upload  = wp_upload_dir();
        $dir     = trailingslashit( $upload['basedir'] ) . 'subscriptionpro/exports/';
        wp_mkdir_p( $dir );

        if ( ! file_exists( $dir . 'index.php' ) ) {
            file_put_contents( $dir . 'index.php', '<?php // Silence is golden.' );
        }

        $htaccess = $dir . '.htaccess';
        if ( ! file_exists( $htaccess ) ) {
            file_put_contents( $htaccess, "Deny from all\nOptions -Indexes\n" );
        }

        $webconfig = $dir . 'web.config';
        if ( ! file_exists( $webconfig ) ) {
            file_put_contents( $webconfig, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <authorization>\n      <remove users=\"*\" roles=\"\" verbs=\"\" />\n      <add accessType=\"Deny\" users=\"*\" />\n    </authorization>\n  </system.webServer>\n</configuration>\n" );
        }

        file_put_contents( $dir . sanitize_file_name( $filename ), $content );

        return trailingslashit( $upload['baseurl'] ) . 'subscriptionpro/exports/' . sanitize_file_name( $filename );
    }

    /**
     * Normalize scalar or array values into a clean string list.
     *
     * @param mixed $value Source value.
     * @return array<int, string>
     */
    private function normalize_scalar_list( $value ): array {
        if ( null === $value || '' === $value ) {
            return [];
        }

        $values = is_array( $value ) ? $value : [ $value ];

        return array_values(
            array_filter(
                array_map(
                    static fn( $item ): string => is_scalar( $item ) ? trim( (string) $item ) : '',
                    $values
                ),
                static fn( string $item ): bool => '' !== $item
            )
        );
    }

    /**
     * Normalize form payload configs.
     *
     * @param mixed $value Source value.
     * @return array<int, array{id:string,data:array}>
     */
    private function normalize_named_payloads( $value ): array {
        if ( empty( $value ) ) {
            return [];
        }

        $items = isset( $value['id'] ) ? [ $value ] : ( is_array( $value ) ? $value : [] );

        return array_values(
            array_filter(
                array_map(
                    static function ( $item ): ?array {
                        if ( ! is_array( $item ) || empty( $item['id'] ) ) {
                            return null;
                        }

                        return [
                            'id'   => trim( (string) $item['id'] ),
                            'data' => isset( $item['data'] ) && is_array( $item['data'] ) ? $item['data'] : [],
                        ];
                    },
                    $items
                )
            )
        );
    }

    /**
     * Normalize selector-based DOM actions.
     *
     * @param mixed $value Source value.
     * @return array<int, array<string, mixed>>
     */
    private function normalize_selector_actions( $value ): array {
        if ( empty( $value ) ) {
            return [];
        }

        $items = isset( $value['selector'] ) ? [ $value ] : ( is_array( $value ) ? $value : [] );

        return array_values(
            array_filter(
                array_map(
                    static function ( $item ): ?array {
                        if ( ! is_array( $item ) || empty( $item['selector'] ) ) {
                            return null;
                        }

                        return $item;
                    },
                    $items
                )
            )
        );
    }

    /**
     * Normalize trigger action payloads.
     *
     * @param mixed $value Source value.
     * @return array<int, array<string, mixed>>
     */
    private function normalize_trigger_actions( $value ): array {
        if ( empty( $value ) ) {
            return [];
        }

        if ( is_string( $value ) ) {
            return [ [ 'event' => $value ] ];
        }

        $items = isset( $value['event'] ) ? [ $value ] : ( is_array( $value ) ? $value : [] );

        return array_values(
            array_filter(
                array_map(
                    static function ( $item ): ?array {
                        if ( is_string( $item ) ) {
                            return [ 'event' => $item ];
                        }

                        if ( ! is_array( $item ) || empty( $item['event'] ) ) {
                            return null;
                        }

                        return $item;
                    },
                    $items
                )
            )
        );
    }
}
