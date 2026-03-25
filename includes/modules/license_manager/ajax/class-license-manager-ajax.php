<?php
/**
 * License manager AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\license_manager\db\LicenseKeysTable;
use SubscriptionPro\modules\license_manager\db\LicenseProductsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseManagerAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_license_save_settings' => [ $this, 'handle_save_settings' ],
                'subscriptionpro_license_save_product'  => [ $this, 'handle_save_product' ],
                'subscriptionpro_license_key_action'    => [ $this, 'handle_key_action' ],
            ]
        );
    }

    public function handle_save_settings(): void {
        $data = $this->sanitize_fields(
            (array) wp_unslash( $_POST ),
            [
                'license_default_activation_limit'   => [ 'type' => 'number', 'default' => 1 ],
                'license_key_prefix'                 => [ 'type' => 'text', 'default' => '' ],
                'license_group_count'                => [ 'type' => 'number', 'default' => 4 ],
                'license_group_length'               => [ 'type' => 'number', 'default' => 6 ],
                'license_auto_generate_on_purchase'  => [ 'type' => 'bool', 'default' => true ],
            ]
        );

        $data['license_default_activation_limit']  = max( 0, (int) ( $data['license_default_activation_limit'] ?? 1 ) );
        $data['license_group_count']               = max( 1, (int) ( $data['license_group_count'] ?? 4 ) );
        $data['license_group_length']              = max( 4, (int) ( $data['license_group_length'] ?? 6 ) );
        $data['license_auto_generate_on_purchase'] = ! empty( $data['license_auto_generate_on_purchase'] );

        $ok = $this->plugin->settings->save_module_settings( 'license', $data );
        if ( ! $ok ) {
            $this->send_error( __( 'Failed to save license settings.', 'subscriptionpro' ), 500, 'save_failed' );
        }

        $this->send_success(
            [
                'message'       => __( 'License settings saved.', 'subscriptionpro' ),
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:license-settings-saved',
                        'detail' => [ 'module' => 'license_manager' ],
                    ],
                ],
            ]
        );
    }

    public function handle_save_product(): void {
        $product_id = isset( $_POST['license_product_id'] ) ? absint( wp_unslash( (string) $_POST['license_product_id'] ) ) : 0;
        $products   = new LicenseProductsTable();
        $data       = [
            'name'          => isset( $_POST['license_product_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['license_product_name'] ) ) : '',
            'slug'          => isset( $_POST['license_product_slug'] ) ? sanitize_title( wp_unslash( (string) $_POST['license_product_slug'] ) ) : '',
            'version'       => isset( $_POST['license_product_version'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['license_product_version'] ) ) : '',
            'download_url'  => isset( $_POST['license_product_download_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['license_product_download_url'] ) ) : '',
            'changelog_url' => isset( $_POST['license_product_changelog_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['license_product_changelog_url'] ) ) : '',
            'icon_url'      => isset( $_POST['license_product_icon_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['license_product_icon_url'] ) ) : '',
            'requires'      => isset( $_POST['license_product_requires'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['license_product_requires'] ) ) : '',
            'tested'        => isset( $_POST['license_product_tested'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['license_product_tested'] ) ) : '',
        ];

        if ( '' === $data['name'] || '' === $data['version'] ) {
            $this->send_error( __( 'Name and version are required.', 'subscriptionpro' ), 422, 'validation_failed' );
        }

        $data['slug'] = $this->generate_product_slug( $products, (string) $data['name'], (string) $data['slug'], $product_id );

        if ( ! empty( $_FILES['license_product_zip']['name'] ) && ! empty( $_FILES['license_product_zip']['tmp_name'] ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';

            $upload = wp_handle_upload( $_FILES['license_product_zip'], [ 'test_form' => false ] );
            if ( ! empty( $upload['error'] ) ) {
                $this->send_error( sanitize_text_field( (string) $upload['error'] ), 400, 'upload_failed' );
            }

            if ( ! empty( $upload['url'] ) ) {
                $data['download_url'] = esc_url_raw( (string) $upload['url'] );
            }
        }

        if ( $product_id > 0 ) {
            $products->update( $product_id, $data );
            $message = __( 'License product updated.', 'subscriptionpro' );
        } else {
            $product_id = (int) $products->insert( $data );
            $message    = __( 'License product created.', 'subscriptionpro' );
        }

        $this->send_success(
            [
                'message'  => $message,
                'redirect' => add_query_arg(
                    [
                        'page'       => 'subscriptionpro-dashboard',
                        'ug_page'    => 'license-products',
                        'product_id' => $product_id,
                    ],
                    admin_url( 'admin.php' )
                ),
            ]
        );
    }

    private function generate_product_slug( LicenseProductsTable $products, string $name, string $requested_slug, int $product_id ): string {
        $base_slug = sanitize_title( '' !== trim( $requested_slug ) ? $requested_slug : $name );
        $base_slug = '' !== $base_slug ? $base_slug : 'product';
        $slug      = $base_slug;
        $suffix    = 2;

        while ( $this->product_slug_exists_for_other_product( $products, $slug, $product_id ) ) {
            $slug = $base_slug . '-' . $suffix;
            ++$suffix;
        }

        return $slug;
    }

    private function product_slug_exists_for_other_product( LicenseProductsTable $products, string $slug, int $product_id ): bool {
        $matches = $products->find_where( [ 'slug' => $slug ], 5, 0 );

        foreach ( $matches as $match ) {
            if ( (int) ( $match['id'] ?? 0 ) !== $product_id ) {
                return true;
            }
        }

        return false;
    }

    public function handle_key_action(): void {
        $action   = isset( $_POST['license_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['license_action'] ) ) : '';
        $key_id   = isset( $_POST['license_id'] ) ? absint( wp_unslash( (string) $_POST['license_id'] ) ) : 0;
        $keys     = new LicenseKeysTable();
        $license  = $keys->find( $key_id );

        if ( ! $license ) {
            $this->send_error( __( 'License key not found.', 'subscriptionpro' ), 404, 'license_not_found' );
        }

        if ( 'suspend' === $action ) {
            $keys->update( $key_id, [ 'status' => 'suspended' ] );
            $this->send_success(
                [
                    'message' => __( 'License key suspended.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        if ( 'activate' === $action ) {
            $keys->update( $key_id, [ 'status' => 'active' ] );
            $this->send_success(
                [
                    'message' => __( 'License key activated.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        if ( 'revoke' === $action ) {
            $keys->update(
                $key_id,
                [
                    'status'     => 'revoked',
                    'expires_at' => current_time( 'mysql' ),
                ]
            );

            $this->send_success(
                [
                    'message' => __( 'License key revoked.', 'subscriptionpro' ),
                    'reload'  => 150,
                ]
            );
        }

        $this->send_error( __( 'Unsupported license action.', 'subscriptionpro' ), 400, 'unsupported_license_action' );
    }
}
