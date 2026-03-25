<?php
/**
 * Affiliate click tracking and attribution.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\affiliate_system\db\AffiliateClicksTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliatesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliateTracker {

    private const COOKIE_NAME = 'plugin_affiliate_ref';

    private Plugin $plugin;

    private AffiliatesTable $affiliates_table;

    private AffiliateClicksTable $clicks_table;

    public function __construct( Plugin $plugin ) {
        $this->plugin           = $plugin;
        $this->affiliates_table = new AffiliatesTable();
        $this->clicks_table     = new AffiliateClicksTable();
    }

    public function maybe_track_click(): void {
        if ( empty( $_GET['ref'] ) || is_admin() ) {
            return;
        }

        $referral_code = strtoupper( sanitize_text_field( wp_unslash( (string) $_GET['ref'] ) ) );
        $affiliate     = $this->find_affiliate_by_code( $referral_code );

        if ( ! $affiliate ) {
            return;
        }

        $ip_address      = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
        $user_agent      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '';
        $landing_url     = home_url( add_query_arg( [] ) );
        $cookie_days     = (int) ( $affiliate['cookie_days'] ?? $this->plugin->settings->get_option( 'affiliate_cookie_days', 30 ) );

        $this->clicks_table->insert(
            [
                'affiliate_id'    => (int) $affiliate['id'],
                'referral_code'   => $referral_code,
                'landing_url'     => $landing_url,
                'ip_hash'         => hash( 'sha256', $ip_address ),
                'user_agent_hash' => hash( 'sha256', $user_agent ),
                'created_at'      => current_time( 'mysql' ),
            ]
        );

        $this->set_referral_cookie( $referral_code, $cookie_days );
    }

    public function get_referral_from_cookie(): ?string {
        if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) ) {
            return null;
        }

        $referral_code = strtoupper( sanitize_text_field( wp_unslash( (string) $_COOKIE[ self::COOKIE_NAME ] ) ) );

        return '' !== $referral_code ? $referral_code : null;
    }

    public function attribute_referral( int $user_id, string $referral_code ): bool {
        $affiliate = $this->find_affiliate_by_code( $referral_code );

        if ( ! $affiliate || $user_id <= 0 ) {
            return false;
        }

        update_user_meta( $user_id, 'plugin_affiliate_id', (int) $affiliate['id'] );
        update_user_meta( $user_id, 'plugin_affiliate_referral_code', $referral_code );

        $recent_clicks = $this->clicks_table->find_where(
            [
                'referral_code' => $referral_code,
            ],
            5,
            0
        );

        foreach ( $recent_clicks as $click ) {
            if ( empty( $click['converted_user_id'] ) ) {
                $this->clicks_table->update(
                    (int) $click['id'],
                    [
                        'converted_user_id' => $user_id,
                    ]
                );
                break;
            }
        }

        return true;
    }

    private function find_affiliate_by_code( string $referral_code ): ?array {
        $rows = $this->affiliates_table->find_where(
            [
                'referral_code' => strtoupper( $referral_code ),
            ],
            1,
            0
        );

        return $rows[0] ?? null;
    }

    private function set_referral_cookie( string $referral_code, int $cookie_days ): void {
        $expires = time() + max( 1, $cookie_days ) * DAY_IN_SECONDS;

        setcookie(
            self::COOKIE_NAME,
            $referral_code,
            [
                'expires'  => $expires,
                'path'     => COOKIEPATH ? COOKIEPATH : '/',
                'domain'   => COOKIE_DOMAIN,
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]
        );

        $_COOKIE[ self::COOKIE_NAME ] = $referral_code;
    }
}
