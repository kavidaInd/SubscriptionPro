<?php
/**
 * License REST API routes.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager;

use SubscriptionPro\modules\license_manager\db\LicenseActivationsTable;
use SubscriptionPro\modules\license_manager\db\LicenseKeysTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseRestApi {

    private LicenseValidator $validator;

    private LicenseKeysTable $keys;

    private LicenseActivationsTable $activations;

    private SoftwareUpdateServer $update_server;

    public function __construct( LicenseValidator $validator, SoftwareUpdateServer $update_server ) {
        $this->validator      = $validator;
        $this->update_server  = $update_server;
        $this->keys           = new LicenseKeysTable();
        $this->activations    = new LicenseActivationsTable();
    }

    public function register_routes(): void {
        register_rest_route(
            'subscriptionpro/v1',
            '/license/activate',
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'activate' ],
                'permission_callback' => '__return_true',
            ]
        );
        register_rest_route(
            'subscriptionpro/v1',
            '/license/deactivate',
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'deactivate' ],
                'permission_callback' => '__return_true',
            ]
        );
        register_rest_route(
            'subscriptionpro/v1',
            '/license/validate',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'validate' ],
                'permission_callback' => '__return_true',
            ]
        );
        register_rest_route(
            'subscriptionpro/v1',
            '/license/update-check',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'update_check' ],
                'permission_callback' => '__return_true',
            ]
        );
        register_rest_route(
            'subscriptionpro/v1',
            '/updates/(?P<product_slug>[a-z0-9\\-]+)',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'product_update' ],
                'permission_callback' => '__return_true',
            ]
        );
    }

    public function activate( \WP_REST_Request $request ): \WP_REST_Response {
        $key        = (string) $request->get_param( 'key' );
        $domain     = (string) $request->get_param( 'domain' );
        $ip         = (string) $request->get_param( 'ip' );
        $site_name  = (string) $request->get_param( 'site_name' );
        $wp_version = (string) $request->get_param( 'wp_version' );
        $plugin_ver = (string) $request->get_param( 'plugin_version' );
        $result     = $this->validator->validate( $key, $domain, $ip );

        if ( empty( $result['valid'] ) ) {
            return new \WP_REST_Response( $result, 400 );
        }

        $license = $result['license'];
        $existing = $this->activations->find_where(
            [
                'license_id' => (int) $license['id'],
                'domain'     => $domain,
                'is_active'  => 1,
            ],
            1,
            0
        );

        if ( empty( $existing ) ) {
            $this->activations->insert(
                [
                    'license_id'     => (int) $license['id'],
                    'domain'         => $domain,
                    'ip_address'     => $ip,
                    'site_name'      => $site_name,
                    'wp_version'     => $wp_version,
                    'plugin_version' => $plugin_ver,
                    'is_active'      => 1,
                    'activated_at'   => gmdate( 'Y-m-d H:i:s' ),
                ]
            );

            $this->keys->update(
                (int) $license['id'],
                [
                    'activations_used' => (int) $license['activations_used'] + 1,
                ]
            );
        }

        return new \WP_REST_Response(
            [
                'success' => true,
                'message' => __( 'License activated.', 'subscriptionpro' ),
            ]
        );
    }

    public function deactivate( \WP_REST_Request $request ): \WP_REST_Response {
        $key     = strtoupper( sanitize_text_field( (string) $request->get_param( 'key' ) ) );
        $domain  = sanitize_text_field( (string) $request->get_param( 'domain' ) );
        $license = $this->keys->find_by_key( $key );

        if ( ! $license ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => __( 'License not found.', 'subscriptionpro' ) ], 404 );
        }

        $rows = $this->activations->find_where(
            [
                'license_id' => (int) $license['id'],
                'domain'     => $domain,
                'is_active'  => 1,
            ],
            1,
            0
        );

        $activation = $rows[0] ?? null;

        if ( ! $activation ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => __( 'Activation not found.', 'subscriptionpro' ) ], 404 );
        }

        $this->activations->update(
            (int) $activation['id'],
            [
                'is_active'      => 0,
                'deactivated_at' => gmdate( 'Y-m-d H:i:s' ),
            ]
        );
        $this->keys->update(
            (int) $license['id'],
            [
                'activations_used' => max( 0, (int) $license['activations_used'] - 1 ),
            ]
        );

        return new \WP_REST_Response( [ 'success' => true, 'message' => __( 'License deactivated.', 'subscriptionpro' ) ] );
    }

    public function validate( \WP_REST_Request $request ): \WP_REST_Response {
        $result = $this->validator->validate(
            (string) $request->get_param( 'key' ),
            (string) $request->get_param( 'domain' ),
            ''
        );

        return new \WP_REST_Response( $result, empty( $result['valid'] ) ? 400 : 200 );
    }

    public function update_check( \WP_REST_Request $request ): \WP_REST_Response {
        $payload = $this->update_server->get_product_update(
            (string) $request->get_param( 'slug' ),
            (string) $request->get_param( 'key' ),
            (string) $request->get_param( 'domain' )
        );

        return new \WP_REST_Response( $payload, empty( $payload['valid'] ) ? 400 : 200 );
    }

    public function product_update( \WP_REST_Request $request ): \WP_REST_Response {
        $payload = $this->update_server->get_product_update(
            (string) $request['product_slug'],
            (string) $request->get_param( 'key' ),
            (string) $request->get_param( 'domain' )
        );

        return new \WP_REST_Response( $payload, empty( $payload['valid'] ) ? 400 : 200 );
    }
}
