<?php
/**
 * Email preferences service.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\email_notifications;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailPreferences {

    private const META_KEY = 'subscriptionpro_email_prefs';

    private const CRITICAL_PREFIXES = [
        'dunning_',
    ];

    private const CRITICAL_TEMPLATES = [
        'invoice_paid',
        'invoice_failed',
        'subscription_cancelled',
        'subscription_renewal_reminder',
    ];

    public function can_send( int $user_id, string $template_key ): bool {
        if ( $user_id <= 0 ) {
            return true;
        }

        $template_key = sanitize_key( $template_key );

        if ( in_array( $template_key, self::CRITICAL_TEMPLATES, true ) ) {
            return true;
        }

        foreach ( self::CRITICAL_PREFIXES as $prefix ) {
            if ( 0 === strpos( $template_key, $prefix ) ) {
                return true;
            }
        }

        $prefs = get_user_meta( $user_id, self::META_KEY, true );
        $prefs = is_array( $prefs ) ? $prefs : [];

        if ( array_key_exists( $template_key, $prefs ) ) {
            return (bool) $prefs[ $template_key ];
        }

        return true;
    }

    public function update_preferences( int $user_id, array $prefs ): bool {
        if ( $user_id <= 0 ) {
            return false;
        }

        $normalized = [];

        foreach ( $prefs as $key => $value ) {
            $normalized[ sanitize_key( (string) $key ) ] = ! empty( $value );
        }

        return false !== update_user_meta( $user_id, self::META_KEY, $normalized );
    }

    public function get_preferences( int $user_id ): array {
        if ( $user_id <= 0 ) {
            return [];
        }

        $prefs = get_user_meta( $user_id, self::META_KEY, true );

        return is_array( $prefs ) ? $prefs : [];
    }
}
