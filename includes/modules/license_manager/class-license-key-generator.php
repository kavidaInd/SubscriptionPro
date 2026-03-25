<?php
/**
 * License key generator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager;

use SubscriptionPro\modules\license_manager\db\LicenseKeysTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseKeyGenerator {

    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function generate( string $prefix = '', int $groups = 4, int $group_length = 6, string $separator = '-' ): string {
        $groups       = max( 1, $groups );
        $group_length = max( 4, $group_length );
        $separator    = '' !== $separator ? $separator : '-';
        $table        = new LicenseKeysTable();

        for ( $attempt = 0; $attempt < 5; $attempt++ ) {
            $parts = [];

            for ( $group = 0; $group < $groups; $group++ ) {
                $parts[] = $this->random_chunk( $group_length );
            }

            $license_key = implode( $separator, $parts );

            if ( '' !== $prefix ) {
                $license_key = strtoupper( sanitize_key( $prefix ) ) . $separator . $license_key;
            }

            if ( ! $table->find_by_key( $license_key ) ) {
                return $license_key;
            }
        }

        throw new \RuntimeException( __( 'A unique license key could not be generated after multiple attempts.', 'subscriptionpro' ) );
    }

    private function random_chunk( int $length ): string {
        $alphabet = self::ALPHABET;
        $max      = strlen( $alphabet ) - 1;
        $chunk    = '';

        while ( strlen( $chunk ) < $length ) {
            $byte  = ord( random_bytes( 1 ) );
            $chunk .= $alphabet[ $byte % ( $max + 1 ) ];
        }

        return $chunk;
    }
}
