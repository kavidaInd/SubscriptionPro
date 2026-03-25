<?php
/**
 * Software update server responder.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager;

use SubscriptionPro\modules\license_manager\db\LicenseProductsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SoftwareUpdateServer {

    private LicenseValidator $validator;

    private LicenseProductsTable $products;

    public function __construct( LicenseValidator $validator ) {
        $this->validator = $validator;
        $this->products  = new LicenseProductsTable();
    }

    public function get_product_update( string $product_slug, string $license_key, string $domain = '' ): array {
        $validation = $this->validator->validate( $license_key, $domain, '' );

        if ( empty( $validation['valid'] ) ) {
            return [
                'valid'   => false,
                'message' => $validation['message'],
            ];
        }

        $rows    = $this->products->find_where( [ 'slug' => sanitize_title( $product_slug ) ], 1, 0 );
        $product = $rows[0] ?? null;

        if ( ! $product ) {
            return [
                'valid'   => false,
                'message' => __( 'Product not found.', 'subscriptionpro' ),
            ];
        }

        return [
            'valid'         => true,
            'slug'          => (string) $product['slug'],
            'version'       => (string) $product['version'],
            'download_link' => (string) $product['download_url'],
            'requires'      => (string) $product['requires'],
            'tested'        => (string) $product['tested'],
            'changelog_url' => (string) $product['changelog_url'],
            'icons'         => [
                'default' => (string) $product['icon_url'],
            ],
        ];
    }
}
