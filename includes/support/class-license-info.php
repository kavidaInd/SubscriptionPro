<?php
/**
 * Generic local license and subscription state manager.
 *
 * The original SubscriptionPro implementation bundled remote security feeds,
 * signatures, IP reputation, and firewall synchronization. The framework base
 * only needs a clean subscription identity layer, so this class keeps the
 * familiar fluent API while storing a neutral local license state.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\support;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class LicenseInfo {

    public const OPTION_KEY = 'subscriptionpro_license_key';
    public const OPTION_EMAIL = 'subscriptionpro_license_email';
    public const OPTION_DATA = 'subscriptionpro_license_data';
    public const OPTION_INSTALLATION = 'subscriptionpro_installation_time';
    public const TRANSIENT_STATUS = 'subscriptionpro_license_status';
    public const FREE_UPDATE_DELAY = 0;

    private static $instance = null;

    private $license_key = '';

    private $license_email = '';

    private $payload = [];

    private $meta = [];

    private $result = [];

    private $error = null;

    private $forced = false;

    private $timeout = 15;

    private $success_callbacks = [];

    private $error_callbacks = [];

    private $store = [];

    public static function make(): self {
        return new self();
    }

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {
        $this->ensure_credentials_loaded();
    }

    private function __clone() {}

    public function withKey( string $key ): self {
        $this->license_key = trim( $key );
        return $this;
    }

    public function withEmail( string $email ): self {
        $this->license_email = sanitize_email( $email );
        return $this;
    }

    public function withData( array $data ): self {
        $this->payload = array_merge( $this->payload, $data );
        return $this;
    }

    public function with( string $key, $value ): self {
        $this->payload[ $key ] = $value;
        return $this;
    }

    public function withMeta( array $meta ): self {
        $this->meta = array_merge( $this->meta, $meta );
        return $this;
    }

    public function meta( string $key, $value ): self {
        $this->meta[ $key ] = $value;
        return $this;
    }

    public function withStats( array $stats ): self {
        return $this->withMeta( [ 'stats' => $stats ] );
    }

    public function stat( string $key, $value ): self {
        $stats         = (array) ( $this->meta['stats'] ?? [] );
        $stats[ $key ] = $value;
        $this->meta['stats'] = $stats;
        return $this;
    }

    public function withTimeout( int $seconds ): self {
        $this->timeout = max( 1, $seconds );
        return $this;
    }

    public function force( bool $force = true ): self {
        $this->forced = $force;
        return $this;
    }

    public function noCache(): self {
        return $this->force( true );
    }

    public function async( bool $async = true ): self {
        unset( $async );
        return $this;
    }

    public function batch( bool $batch = true ): self {
        unset( $batch );
        return $this;
    }

    public function onSuccess( callable $callback ): self {
        $this->success_callbacks[] = $callback;
        return $this;
    }

    public function onError( callable $callback ): self {
        $this->error_callbacks[] = $callback;
        return $this;
    }

    public function then( callable $callback ): self {
        return $this->onSuccess( $callback );
    }

    public function catch( callable $callback ): self {
        return $this->onError( $callback );
    }

    public function when( bool $condition, callable $callback ): self {
        if ( $condition ) {
            $callback( $this );
        }

        return $this;
    }

    public function otherwise( callable $callback ): self {
        if ( $this->failed() ) {
            $callback( $this );
        }

        return $this;
    }

    public function map( callable $callback ) {
        return $callback( $this->result ?: $this->getStatus() );
    }

    public function tap( callable $callback ): self {
        $callback( $this );
        return $this;
    }

    public function store( string $key, $value ): self {
        $this->store[ $key ] = $value;
        return $this;
    }

    public function recall( string $key, $default = null ) {
        return $this->store[ $key ] ?? $default;
    }

    public function reset(): self {
        $this->payload = [];
        $this->meta = [];
        $this->result = [];
        $this->error = null;
        $this->forced = false;
        return $this;
    }

    public function isPro(): bool {
        $status = $this->getStatus();
        return ! empty( $status['is_pro'] );
    }

    public function isValid(): bool {
        $status = $this->getStatus();
        return ! empty( $status['is_valid'] );
    }

    public function getUpdateDelay(): int {
        $status = $this->getStatus();
        return (int) ( $status['update_delay'] ?? self::FREE_UPDATE_DELAY );
    }

    public function validate(): self {
        $status = $this->build_status();

        if ( '' !== $status['license_key'] && ! $status['is_valid'] ) {
            $this->handle_error(
                new \WP_Error(
                    'invalid_license',
                    __( 'The stored license information is incomplete or invalid.', 'subscriptionpro' )
                )
            );
            return $this;
        }

        $this->handle_success( $status );
        return $this;
    }

    public function activate(): self {
        $key = '' !== $this->license_key ? $this->license_key : (string) get_option( self::OPTION_KEY, '' );

        if ( '' === $key ) {
            $this->handle_error(
                new \WP_Error(
                    'missing_license_key',
                    __( 'A license key is required to activate this site.', 'subscriptionpro' )
                )
            );
            return $this;
        }

        $email = '' !== $this->license_email ? $this->license_email : (string) get_option( self::OPTION_EMAIL, '' );
        $data  = $this->build_license_data(
            $key,
            $email,
            array_merge(
                (array) get_option( self::OPTION_DATA, [] ),
                $this->payload,
                $this->meta
            )
        );

        update_option( self::OPTION_KEY, $key, false );
        update_option( self::OPTION_EMAIL, $email, false );
        update_option( self::OPTION_DATA, $data, false );
        update_option( self::OPTION_INSTALLATION, get_option( self::OPTION_INSTALLATION, current_time( 'mysql' ) ), false );
        delete_transient( self::TRANSIENT_STATUS );

        $this->license_key   = $key;
        $this->license_email = $email;

        $status = $this->build_status( $data );
        $this->handle_success( $status );

        do_action( 'subscriptionpro/license_activated', $status );
        do_action( 'subscriptionpro/license_activated', $status );

        return $this;
    }

    public function deactivate(): self {
        $status = $this->build_status();

        delete_option( self::OPTION_KEY );
        delete_option( self::OPTION_EMAIL );
        update_option(
            self::OPTION_DATA,
            [
                'plan'           => 'free',
                'plan_label'     => __( 'Free', 'subscriptionpro' ),
                'status'         => 'free',
                'is_pro'         => false,
                'is_valid'       => true,
                'deactivated_at' => current_time( 'mysql' ),
                'site_url'       => home_url(),
            ],
            false
        );
        delete_transient( self::TRANSIENT_STATUS );

        $status['plan']       = 'free';
        $status['plan_label'] = __( 'Free', 'subscriptionpro' );
        $status['status']     = 'free';
        $status['is_pro']     = false;
        $status['is_valid']   = true;
        $status['license_key'] = '';
        $status['email']      = '';

        $this->license_key   = '';
        $this->license_email = '';

        $this->handle_success( $status );

        do_action( 'subscriptionpro/license_deactivated', $status );
        do_action( 'subscriptionpro/license_deactivated', $status );

        return $this;
    }

    public function getStatus(): array {
        if ( ! $this->forced ) {
            $cached = get_transient( self::TRANSIENT_STATUS );
            if ( is_array( $cached ) ) {
                $this->result = $cached;
                return $cached;
            }
        }

        $status = $this->build_status();

        set_transient( self::TRANSIENT_STATUS, $status, HOUR_IN_SECONDS );
        $this->result = $status;

        return $status;
    }

    public function heartbeat(): self {
        $status = $this->build_status();
        $status['checked_at'] = current_time( 'mysql' );
        $this->handle_success( $status );
        delete_transient( self::TRANSIENT_STATUS );
        return $this;
    }

    public function getResult(): array {
        return is_array( $this->result ) ? $this->result : [];
    }

    public function getError(): ?\WP_Error {
        return $this->error instanceof \WP_Error ? $this->error : null;
    }

    public function succeeded(): bool {
        return ! $this->failed();
    }

    public function failed(): bool {
        return $this->error instanceof \WP_Error;
    }

    public function send(): self {
        return $this;
    }

    public function getCommunicationStats(): array {
        return [
            'timeout'    => $this->timeout,
            'forced'     => $this->forced,
            'checked_at' => current_time( 'mysql' ),
            'status'     => $this->getStatus()['status'] ?? 'free',
        ];
    }

    private function ensure_credentials_loaded(): void {
        $this->license_key   = (string) get_option( self::OPTION_KEY, '' );
        $this->license_email = (string) get_option( self::OPTION_EMAIL, '' );
    }

    private function build_license_data( string $key, string $email, array $data ): array {
        $plan       = sanitize_key( (string) ( $data['plan'] ?? $data['tier'] ?? 'pro' ) );
        $plan_label = (string) ( $data['plan_label'] ?? ucfirst( $plan ) );

        return array_merge(
            [
                'status'       => 'active',
                'plan'         => $plan ?: 'pro',
                'plan_label'   => $plan_label ?: __( 'Pro', 'subscriptionpro' ),
                'is_pro'       => 'free' !== $plan,
                'is_valid'     => true,
                'key_masked'   => $this->mask_key( $key ),
                'site_url'     => home_url(),
                'activated_at' => current_time( 'mysql' ),
                'email'        => $email,
                'manage_url'   => (string) ( $data['manage_url'] ?? '' ),
                'upgrade_url'  => (string) ( $data['upgrade_url'] ?? UpgradeManager::external_upgrade_url() ),
                'expires_at'   => (string) ( $data['expires_at'] ?? '' ),
            ],
            $data
        );
    }

    private function build_status( array $data = null ): array {
        $this->ensure_credentials_loaded();

        if ( null === $data ) {
            $data = get_option( self::OPTION_DATA, null );
            if ( ! is_array( $data ) ) {
                $data = [];
            }
        }

        $key   = '' !== $this->license_key ? $this->license_key : (string) get_option( self::OPTION_KEY, '' );
        $email = '' !== $this->license_email ? $this->license_email : (string) get_option( self::OPTION_EMAIL, '' );
        $plan  = sanitize_key( (string) ( $data['plan'] ?? ( '' !== $key ? 'pro' : 'free' ) ) );

        $is_valid = ( '' === $key ) || ( ! empty( $data['is_valid'] ) || ! empty( $data['activated_at'] ) );
        $is_pro   = '' !== $key && 'free' !== $plan && $is_valid;
        $status   = (string) ( $data['status'] ?? ( $is_pro ? 'active' : 'free' ) );

        if ( '' !== $key && ! $is_valid ) {
            $status = 'invalid';
        }

        return [
            'status'       => $status,
            'plan'         => $plan ?: 'free',
            'plan_label'   => (string) ( $data['plan_label'] ?? ucfirst( $plan ?: 'free' ) ),
            'is_pro'       => $is_pro,
            'is_valid'     => $is_valid,
            'license_key'  => $key,
            'email'        => $email,
            'expires_at'   => (string) ( $data['expires_at'] ?? '' ),
            'manage_url'   => (string) ( $data['manage_url'] ?? '' ),
            'upgrade_url'  => (string) ( $data['upgrade_url'] ?? UpgradeManager::external_upgrade_url() ),
            'update_delay' => (int) ( $data['update_delay'] ?? self::FREE_UPDATE_DELAY ),
            'data'         => $data,
        ];
    }

    private function handle_success( array $result ): void {
        $this->result = $result;
        $this->error  = null;

        foreach ( $this->success_callbacks as $callback ) {
            $callback( $result );
        }
    }

    private function handle_error( \WP_Error $error ): self {
        $this->error = $error;

        foreach ( $this->error_callbacks as $callback ) {
            $callback( $error );
        }

        return $this;
    }

    private function mask_key( string $key ): string {
        $length = strlen( $key );

        if ( $length <= 8 ) {
            return str_repeat( '*', $length );
        }

        return substr( $key, 0, 4 ) . str_repeat( '*', max( 0, $length - 8 ) ) . substr( $key, -4 );
    }
}
