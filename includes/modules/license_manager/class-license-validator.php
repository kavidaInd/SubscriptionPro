<?php
/**
 * License validator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager;

use SubscriptionPro\modules\license_manager\db\LicenseActivationsTable;
use SubscriptionPro\modules\license_manager\db\LicenseKeysTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseValidator {

    private LicenseKeysTable $keys;

    private LicenseActivationsTable $activations;

    public function __construct() {
        $this->keys        = new LicenseKeysTable();
        $this->activations = new LicenseActivationsTable();
    }

    public function validate( string $key, string $domain, string $ip ): array {
        $key     = strtoupper( sanitize_text_field( $key ) );
        $domain  = strtolower( sanitize_text_field( $domain ) );
        $ip      = sanitize_text_field( $ip );
        $license = $this->keys->find_by_key( $key );

        if ( ! $license ) {
            return $this->result( false, 'not_found', __( 'License key was not found.', 'subscriptionpro' ), null );
        }

        if ( 'active' !== (string) ( $license['status'] ?? '' ) ) {
            return $this->result( false, 'inactive', __( 'License key is not active.', 'subscriptionpro' ), $license );
        }

        if ( ! empty( $license['expires_at'] ) && strtotime( (string) $license['expires_at'] ) < time() ) {
            return $this->result( false, 'expired', __( 'License key has expired.', 'subscriptionpro' ), $license );
        }

        $active_activations = $this->activations->find_where(
            [
                'license_id' => (int) $license['id'],
                'is_active'  => 1,
            ],
            100,
            0
        );

        foreach ( $active_activations as $activation ) {
            if ( $domain && strtolower( (string) $activation['domain'] ) === $domain ) {
                return $this->result( true, 'active', __( 'License is valid for this domain.', 'subscriptionpro' ), $license );
            }
        }

        $limit = (int) ( $license['activations_limit'] ?? 0 );
        $used  = (int) ( $license['activations_used'] ?? 0 );

        if ( $limit > 0 && $used >= $limit ) {
            return $this->result( false, 'activation_limit_reached', __( 'Activation limit has been reached.', 'subscriptionpro' ), $license );
        }

        return $this->result( true, 'active', __( 'License is valid.', 'subscriptionpro' ), $license + [ 'request_ip' => $ip ] );
    }

    private function result( bool $valid, string $status, string $message, ?array $license ): array {
        return [
            'valid'   => $valid,
            'status'  => $status,
            'message' => $message,
            'license' => $license ?? [],
        ];
    }
}
