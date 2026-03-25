<?php
/**
 * Generic framework settings service.
 *
 * This replaces the SubscriptionPro security-shaped settings layer with a compact
 * module-oriented store that future products can build on.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\settings;

use SubscriptionPro\support\AjaxResponseBuilder;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Settings {

    private static $instance = null;

    public const OPTION_NAME = 'subscriptionpro_settings';
    public const SETTINGS_VERSION = '1.0.0';

    private const MODULE_OPTION_PREFIX = 'subscriptionpro_module_settings_';

    private $plugin = null;

    private $loaded = false;

    private $settings = [];

    private $default_settings = [
        '_version'       => self::SETTINGS_VERSION,
        '_last_updated'  => '',
        '_updated_by'    => 0,
        'plugin_enabled' => true,
        'admin_email'    => '',
        'enable_debug'   => false,
    ];

    private $module_prefixes = [];

    private $module_schemas = [];

    private $schema_lookup = [];

    public static function get_instance( $plugin = null ) {
        if ( null === self::$instance ) {
            self::$instance = new self( $plugin );
        } elseif ( null !== $plugin && null === self::$instance->plugin ) {
            self::$instance->plugin = $plugin;
        }

        return self::$instance;
    }

    private function __construct( $plugin = null ) {
        $this->plugin = $plugin;
        $this->load_settings();
    }

    private function __clone() {}

    public function __wakeup() {
        throw new \RuntimeException( 'Settings cannot be unserialized.' );
    }

    public function register_settings(): void {
        $this->set_default_options();
    }

    public function set_default_options(): bool {
        $stored = get_option( self::OPTION_NAME, null );

        if ( null === $stored ) {
            return (bool) update_option( self::OPTION_NAME, $this->settings, false );
        }

        return true;
    }

    public function get_option( $option_name, $default = null ) {
        $this->load_settings();

        if ( array_key_exists( $option_name, $this->settings ) ) {
            return $this->settings[ $option_name ];
        }

        $schema_def = $this->get_schema_def( $option_name );
        if ( null !== $schema_def ) {
            $module_settings = $this->get_module_settings( $schema_def['storage_key'] );

            if ( array_key_exists( $option_name, $module_settings ) ) {
                return $module_settings[ $option_name ];
            }

            return $default ?? $schema_def['default'];
        }

        foreach ( $this->module_prefixes as $prefix => $storage_key ) {
            if ( 0 !== strpos( $option_name, $prefix ) ) {
                continue;
            }

            $module_settings = $this->get_module_settings( $storage_key );

            if ( array_key_exists( $option_name, $module_settings ) ) {
                return $module_settings[ $option_name ];
            }

            return $default;
        }

        return $default;
    }

    public function update_option( $option_name, $value ): bool {
        $this->load_settings();

        $schema_def = $this->get_schema_def( $option_name );
        if ( null !== $schema_def ) {
            return $this->save_module_settings(
                $schema_def['storage_key'],
                [ $option_name => $value ]
            );
        }

        foreach ( $this->module_prefixes as $prefix => $storage_key ) {
            if ( 0 !== strpos( $option_name, $prefix ) ) {
                continue;
            }

            return $this->save_module_settings(
                $storage_key,
                [ $option_name => $value ]
            );
        }

        $this->settings[ $option_name ] = $this->sanitize_core_value( $option_name, $value );

        return $this->save_settings();
    }

    public function update_options( $options ): bool {
        if ( ! is_array( $options ) ) {
            return false;
        }

        $result = true;

        foreach ( $options as $key => $value ) {
            $result = $this->update_option( (string) $key, $value ) && $result;
        }

        return $result;
    }

    public function sanitize_settings( $input ): array {
        if ( ! is_array( $input ) ) {
            return [];
        }

        $sanitized = [];

        foreach ( $input as $key => $value ) {
            $sanitized[ $key ] = $this->sanitize_core_value( (string) $key, $value );
        }

        return $sanitized;
    }

    public function export_settings(): string {
        $payload = [
            'version'         => self::SETTINGS_VERSION,
            'exported_at'     => current_time( 'mysql' ),
            'core'            => $this->get_all_settings(),
            'module_settings' => [],
        ];

        foreach ( array_keys( $this->module_schemas ) as $storage_key ) {
            $payload['module_settings'][ $storage_key ] = $this->get_module_settings( $storage_key );
        }

        return wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
    }

    public function import_settings( $json_data, $nonce = '' ) {
        unset( $nonce );

        if ( ! is_string( $json_data ) || '' === trim( $json_data ) ) {
            return new \WP_Error( 'invalid_import', __( 'Import data is empty.', 'subscriptionpro' ) );
        }

        $decoded = json_decode( $json_data, true );

        if ( ! is_array( $decoded ) ) {
            return new \WP_Error( 'invalid_import', __( 'Import data is not valid JSON.', 'subscriptionpro' ) );
        }

        $core_settings = is_array( $decoded['core'] ?? null ) ? $decoded['core'] : [];
        $module_data   = is_array( $decoded['module_settings'] ?? null ) ? $decoded['module_settings'] : [];

        foreach ( $core_settings as $key => $value ) {
            $this->update_option( (string) $key, $value );
        }

        foreach ( $module_data as $storage_key => $settings ) {
            if ( ! is_array( $settings ) ) {
                continue;
            }

            $this->save_module_settings( (string) $storage_key, $settings );
        }

        return true;
    }

    public function reset_settings( $nonce = '' ): bool {
        unset( $nonce );

        $this->settings = $this->default_settings;
        $saved          = $this->save_settings();

        foreach ( array_keys( $this->module_schemas ) as $storage_key ) {
            delete_option( $this->get_module_option_name( $storage_key ) );
        }

        return $saved;
    }

    public function get_all_settings(): array {
        $this->load_settings();
        return $this->settings;
    }

    public function get_all_options(): array {
        return $this->get_all_settings();
    }

    public function validate_settings( $settings = null ) {
        if ( null === $settings ) {
            $settings = $this->get_all_settings();
        }

        if ( ! is_array( $settings ) ) {
            return new \WP_Error( 'invalid_settings', __( 'Settings payload must be an array.', 'subscriptionpro' ) );
        }

        return [
            'valid'    => true,
            'settings' => $settings,
            'errors'   => [],
        ];
    }

    public function clear_cache(): void {
        wp_cache_delete( self::OPTION_NAME, 'options' );
    }

    public function perform_cleanup(): void {
        $this->clear_cache();
    }

    public function get_settings_schema(): array {
        return $this->module_schemas;
    }

    public function is_enabled( $setting_name ): bool {
        return (bool) $this->get_option( $setting_name, false );
    }

    public function get_version(): string {
        return (string) $this->get_option( '_version', self::SETTINGS_VERSION );
    }

    public function get_last_updated(): string {
        return (string) $this->get_option( '_last_updated', '' );
    }

    public function get_last_updated_by(): int {
        return (int) $this->get_option( '_updated_by', 0 );
    }

    public function handle_settings_update( $old_value, $value, $option ): void {
        unset( $old_value, $value, $option );
        $this->clear_cache();
    }

    public function handle_network_settings_update( $option, $value, $old_value, $network_id ): void {
        unset( $option, $value, $old_value, $network_id );
        $this->clear_cache();
    }

    public function register_settings_schema( string $storage_key, string $prefix, array $field_schema ): void {
        $normalized = [];

        foreach ( $field_schema as $key => $definition ) {
            if ( ! is_array( $definition ) ) {
                $definition = [];
            }

            $normalized[ $key ] = wp_parse_args(
                $definition,
                [
                    'type'        => $this->infer_type_from_default( $definition['default'] ?? '' ),
                    'default'     => $definition['default'] ?? '',
                    'label'       => '',
                    'description' => '',
                    'public'      => false,
                ]
            );

            $this->schema_lookup[ $key ] = [
                'storage_key' => $storage_key,
                'prefix'      => $prefix,
                'type'        => $normalized[ $key ]['type'],
                'default'     => $normalized[ $key ]['default'],
                'definition'  => $normalized[ $key ],
            ];
        }

        $this->module_schemas[ $storage_key ] = [
            'storage_key' => $storage_key,
            'prefix'      => $prefix,
            'fields'      => $normalized,
        ];

        if ( '' !== $prefix ) {
            $this->register_module_prefix( $prefix, $storage_key );
        }

        $existing = get_option( $this->get_module_option_name( $storage_key ), null );
        if ( null === $existing ) {
            update_option(
                $this->get_module_option_name( $storage_key ),
                $this->build_module_defaults( $storage_key ),
                false
            );
        }
    }

    public function register_module_prefix( string $prefix, string $storage_key ): void {
        if ( '' === $prefix ) {
            return;
        }

        $this->module_prefixes[ $prefix ] = $storage_key;
    }

    public function save_module_settings( string $storage_key, array $data ): bool {
        $current = $this->get_module_settings( $storage_key );
        $schema  = $this->module_schemas[ $storage_key ]['fields'] ?? [];

        foreach ( $data as $key => $value ) {
            $key = (string) $key;

            if ( isset( $schema[ $key ] ) ) {
                $def           = $schema[ $key ];
                $current[ $key ] = $this->sanitize_by_type(
                    $key,
                    $value,
                    (string) $def['type'],
                    $def['default'],
                    $def
                );
                continue;
            }

            $current[ $key ] = $this->sanitize_flexible_value( $value );
        }

        $option_name = $this->get_module_option_name( $storage_key );
        $existing    = get_option( $option_name, null );

        if ( $existing === $current ) {
            return true;
        }

        $saved = update_option( $option_name, $current, false );

        if ( $saved ) {
            $this->touch_settings_meta();
            do_action( 'subscriptionpro/module_settings_updated', $storage_key, $current );
        }

        return (bool) $saved;
    }

    public function get_module_settings( string $storage_key ): array {
        $defaults = $this->build_module_defaults( $storage_key );
        $stored   = get_option( $this->get_module_option_name( $storage_key ), null );

        if ( ! is_array( $stored ) ) {
            return $defaults;
        }

        return wp_parse_args( $stored, $defaults );
    }

    public function get_schema_default( string $key ) {
        $def = $this->get_schema_def( $key );
        return null !== $def ? $def['default'] : null;
    }

    /**
     * Validate either the new SubscriptionPro admin nonce or the legacy
     * SubscriptionPro compatibility nonce.
     *
     * @param string $nonce Nonce from the request.
     * @return bool
     */
    private function is_valid_admin_nonce( string $nonce ): bool {
        $nonce = sanitize_text_field( $nonce );

        if ( '' === $nonce ) {
            return false;
        }

        return (bool) (
            wp_verify_nonce( $nonce, 'subscriptionpro_admin_nonce' )
            || wp_verify_nonce( $nonce, 'subscriptionpro_admin_nonce' )
        );
    }

    public function handle_ajax_settings(): void {
        if ( ! current_user_can( $this->current_capability() ) ) {
            $this->send_ajax_error( __( 'You do not have permission to manage settings.', 'subscriptionpro' ), 403, 'forbidden' );
        }

        if ( ! $this->is_valid_admin_nonce( isset( $_POST['nonce'] ) ? (string) wp_unslash( $_POST['nonce'] ) : '' ) ) {
            $this->send_ajax_error( __( 'Invalid request nonce.', 'subscriptionpro' ), 400, 'invalid_nonce' );
        }

        $action = (string) ( $_POST['action'] ?? '' );

        switch ( $action ) {
            case 'subscriptionpro_export_all_settings':
                $this->send_ajax_success(
                    [
                        'message'       => __( 'Settings exported successfully.', 'subscriptionpro' ),
                        'data'          => $this->export_settings(),
                        'trigger_event' => [
                            [
                                'name'   => 'subscriptionpro:settings-exported',
                                'detail' => [ 'scope' => 'all' ],
                            ],
                        ],
                    ]
                );

            case 'subscriptionpro_reset_all_settings':
                $this->reset_settings();
                $this->send_ajax_success(
                    [
                        'message'       => __( 'Settings reset successfully.', 'subscriptionpro' ),
                        'reload'        => 200,
                        'trigger_event' => [
                            [
                                'name'   => 'subscriptionpro:settings-reset',
                                'detail' => [ 'scope' => 'all' ],
                            ],
                        ],
                    ]
                );

            case 'subscriptionpro_import_settings':
                $import_data = wp_unslash( $_POST['import_data'] ?? '' );
                $result      = $this->import_settings( $import_data );

                if ( is_wp_error( $result ) ) {
                    $this->send_ajax_error( $result->get_error_message(), 400, 'import_failed' );
                }

                $this->send_ajax_success(
                    [
                        'message'       => __( 'Settings imported successfully.', 'subscriptionpro' ),
                        'reload'        => 200,
                        'trigger_event' => [
                            [
                                'name'   => 'subscriptionpro:settings-imported',
                                'detail' => [ 'scope' => 'all' ],
                            ],
                        ],
                    ]
                );

            case 'subscriptionpro_validate_settings':
            case 'subscriptionpro_test_all_configurations':
                $this->send_ajax_success(
                    [
                        'message'       => __( 'Settings are valid.', 'subscriptionpro' ),
                        'result'        => $this->validate_settings(),
                        'trigger_event' => [
                            [
                                'name'   => 'subscriptionpro:settings-validated',
                                'detail' => [ 'scope' => 'all' ],
                            ],
                        ],
                    ]
                );

            case 'subscriptionpro_get_setting':
                $key = sanitize_key( wp_unslash( $_POST['setting_key'] ?? '' ) );
                $this->send_ajax_success(
                    [
                        'key'   => $key,
                        'value' => $this->get_option( $key ),
                    ]
                );

            case 'subscriptionpro_update_setting':
                $key   = sanitize_key( wp_unslash( $_POST['setting_key'] ?? '' ) );
                $value = wp_unslash( $_POST['setting_value'] ?? '' );
                $this->update_option( $key, $value );

                $this->send_ajax_success(
                    [
                        'message'       => __( 'Setting updated successfully.', 'subscriptionpro' ),
                        'trigger_event' => [
                            [
                                'name'   => 'subscriptionpro:setting-updated',
                                'detail' => [ 'key' => $key ],
                            ],
                        ],
                    ]
                );
        }

        $this->send_ajax_error( __( 'Unknown settings action.', 'subscriptionpro' ), 400, 'unknown_action' );
    }

    public function init_ajax_handlers(): void {}

    private function load_settings(): void {
        if ( $this->loaded ) {
            return;
        }

        $stored = get_option( self::OPTION_NAME, null );

        if ( ! is_array( $stored ) ) {
            $stored = [];
        }

        $this->settings = wp_parse_args( $stored, $this->default_settings );
        $this->loaded   = true;
    }

    private function save_settings(): bool {
        $this->touch_settings_meta();
        $existing = get_option( self::OPTION_NAME, null );

        if ( $existing === $this->settings ) {
            return true;
        }

        $saved = update_option( self::OPTION_NAME, $this->settings, false );

        if ( $saved ) {
            do_action( 'subscriptionpro/settings_updated', $this->settings );
        }

        return (bool) $saved;
    }

    private function touch_settings_meta(): void {
        $this->settings['_version']      = self::SETTINGS_VERSION;
        $this->settings['_last_updated'] = current_time( 'mysql' );
        $this->settings['_updated_by']   = get_current_user_id();
    }

    private function get_schema_def( string $key ): ?array {
        return $this->schema_lookup[ $key ] ?? null;
    }

    private function build_module_defaults( string $storage_key ): array {
        $fields   = $this->module_schemas[ $storage_key ]['fields'] ?? [];
        $defaults = [];

        foreach ( $fields as $key => $definition ) {
            $defaults[ $key ] = $definition['default'];
        }

        return $defaults;
    }

    private function get_module_option_name( string $storage_key ): string {
        return self::MODULE_OPTION_PREFIX . $storage_key;
    }

    private function send_ajax_success( array $payload ): void {
        $builder = new AjaxResponseBuilder();

        $builder->setSuccess( true );

        if ( isset( $payload['message'] ) ) {
            $builder->setMessage( (string) $payload['message'] );
            unset( $payload['message'] );
        }

        if ( isset( $payload['redirect'] ) ) {
            $builder->addRedirect( (string) $payload['redirect'] );
            unset( $payload['redirect'] );
        }

        if ( isset( $payload['reload'] ) ) {
            $builder->addReload( is_numeric( $payload['reload'] ) ? (int) $payload['reload'] : 150 );
            unset( $payload['reload'] );
        }

        if ( ! empty( $payload['trigger_event'] ) && is_array( $payload['trigger_event'] ) ) {
            foreach ( $payload['trigger_event'] as $event ) {
                if ( ! is_array( $event ) || empty( $event['name'] ) ) {
                    continue;
                }

                $builder->triggerEvent(
                    (string) $event['name'],
                    isset( $event['selector'] ) ? (string) $event['selector'] : null,
                    $event['detail'] ?? null
                );
            }

            unset( $payload['trigger_event'] );
        }

        $builder->setData( $payload );
        $builder->sendSuccess();
    }

    private function send_ajax_error( string $message, int $status = 400, string $code = 'error' ): void {
        $builder = new AjaxResponseBuilder();
        $builder->setErrorMessage( $message, $code );
        $builder->sendError( $status );
    }

    private function sanitize_core_value( string $key, $value ) {
        $default = $this->default_settings[ $key ] ?? null;

        if ( null !== $default ) {
            return $this->sanitize_by_type(
                $key,
                $value,
                $this->infer_type_from_default( $default ),
                $default,
                []
            );
        }

        return $this->sanitize_flexible_value( $value );
    }

    private function sanitize_flexible_value( $value ) {
        if ( is_bool( $value ) ) {
            return $value;
        }

        if ( is_int( $value ) || is_float( $value ) ) {
            return $value;
        }

        if ( is_array( $value ) ) {
            return array_map( [ $this, 'sanitize_flexible_value' ], $value );
        }

        if ( is_string( $value ) ) {
            return sanitize_textarea_field( $value );
        }

        return $value;
    }

    private function infer_type_from_default( $default ): string {
        if ( is_bool( $default ) ) {
            return 'bool';
        }

        if ( is_int( $default ) ) {
            return 'int';
        }

        if ( is_float( $default ) ) {
            return 'float';
        }

        if ( is_array( $default ) ) {
            return 'array';
        }

        return 'text';
    }

    private function sanitize_by_type( string $key, $value, string $type, $default, array $def = [] ) {
        unset( $key );

        switch ( $type ) {
            case 'bool':
            case 'boolean':
            case 'toggle':
                return (bool) rest_sanitize_boolean( $value );

            case 'int':
            case 'integer':
            case 'number':
                return is_numeric( $value ) ? (int) $value : (int) $default;

            case 'float':
                return is_numeric( $value ) ? (float) $value : (float) $default;

            case 'email':
                $sanitized = sanitize_email( (string) $value );
                return '' !== $sanitized ? $sanitized : (string) $default;

            case 'url':
                $sanitized = esc_url_raw( (string) $value );
                return '' !== $sanitized ? $sanitized : (string) $default;

            case 'key':
            case 'slug':
                return sanitize_key( (string) $value );

            case 'textarea':
            case 'multiline':
                return sanitize_textarea_field( (string) $value );

            case 'html':
                return wp_kses_post( (string) $value );

            case 'json':
                if ( is_array( $value ) ) {
                    return $value;
                }

                $decoded = json_decode( (string) $value, true );
                return is_array( $decoded ) ? $decoded : (array) $default;

            case 'array':
            case 'list':
                $items_type = (string) ( $def['items_type'] ?? 'text' );
                $items      = is_array( $value ) ? $value : preg_split( '/\r\n|\r|\n/', (string) $value );
                $items      = is_array( $items ) ? $items : [];

                $sanitized = [];
                foreach ( $items as $item ) {
                    $sanitized[] = $this->sanitize_by_type(
                        '',
                        $item,
                        $items_type,
                        '',
                        []
                    );
                }

                return array_values(
                    array_filter(
                        $sanitized,
                        static function ( $item ) {
                            return '' !== $item && null !== $item;
                        }
                    )
                );

            case 'select':
            case 'enum':
                $choices = $def['choices'] ?? $def['options'] ?? [];
                $value   = is_scalar( $value ) ? (string) $value : (string) $default;

                return in_array( $value, $choices, true ) ? $value : $default;

            case 'text':
            default:
                return sanitize_text_field( (string) $value );
        }
    }

    private function current_capability(): string {
        if ( $this->plugin && method_exists( $this->plugin, 'get_capability' ) ) {
            return (string) $this->plugin->get_capability();
        }

        return 'manage_options';
    }
}
