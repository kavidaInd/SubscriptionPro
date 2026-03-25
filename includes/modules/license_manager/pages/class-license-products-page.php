<?php
/**
 * License products page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\license_manager\db\LicenseProductsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseProductsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $editing_id     = isset( $_GET['product_id'] ) ? absint( wp_unslash( (string) $_GET['product_id'] ) ) : 0;
        $products_table = new LicenseProductsTable();
        $products       = $products_table->find_where( [], 200, 0 );
        $editing        = $editing_id > 0 ? $products_table->find( $editing_id ) : null;
        $product_count  = count( $products );
        $with_downloads = 0;

        foreach ( $products as $product ) {
            if ( ! empty( $product['download_url'] ) ) {
                $with_downloads++;
            }
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-license-products',
            'page_slug' => 'license-products',
            'class'     => 'subscriptionpro-license-products subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'License Products', 'subscriptionpro' ),
                'subtitle' => __( 'Manage versioned downloadable products that can be served through the license-based update endpoints.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-box',
                'actions'  => [
                    $this->create_url_button( __( 'New Product', 'subscriptionpro' ), $this->get_page_url( 'license-products' ), 'primary', 'fa-solid fa-plus' ),
                    $this->create_url_button( __( 'License Keys', 'subscriptionpro' ), $this->get_page_url( 'license-keys' ), 'secondary', 'fa-solid fa-key' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Catalog Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Products', 'subscriptionpro' ), 'value' => $product_count, 'icon' => 'fa-solid fa-box', 'class' => 'info' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Downloadable', 'subscriptionpro' ), 'value' => $with_downloads, 'icon' => 'fa-solid fa-download', 'class' => 'success' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Missing Download URLs', 'subscriptionpro' ), 'value' => max( 0, $product_count - $with_downloads ), 'icon' => 'fa-solid fa-triangle-exclamation', 'class' => $product_count > $with_downloads ? 'warning' : 'success' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'editor'  => [
                            'title' => $editing ? __( 'Edit Product', 'subscriptionpro' ) : __( 'Create Product', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-pen-to-square',
                            'data'  => array_values(
                                array_filter(
                                    [
                                        $editing ? [
                                            'type'       => 'alert-box',
                                            'alert_type' => 'info',
                                            'title'      => __( 'Editing Existing Product', 'subscriptionpro' ),
                                            'message'    => sprintf(
                                                /* translators: %s: product name */
                                                __( 'You are updating %s. Save the form below to overwrite the current catalog record.', 'subscriptionpro' ),
                                                (string) ( $editing['name'] ?? __( 'product', 'subscriptionpro' ) )
                                            ),
                                        ] : null,
                                        [
                                            'type'  => 'section',
                                            'title' => __( 'Product Editor', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-box-open',
                                            'data'  => [
                                                [
                                                    'type'  => 'card',
                                                    'title' => __( 'Package Details', 'subscriptionpro' ),
                                                    'icon'  => 'fa-solid fa-box',
                                                    'data'  => [
                                                        [ 'type' => 'html', 'content' => sprintf( '<input type="hidden" name="subscriptionpro_license_action" value="save_product"><input type="hidden" name="license_product_id" value="%d">', (int) ( $editing['id'] ?? 0 ) ) ],
                                                        [ 'type' => 'text', 'name' => 'license_product_name', 'label' => __( 'Name', 'subscriptionpro' ), 'value' => (string) ( $editing['name'] ?? '' ), 'required' => true ],
                                                        [ 'type' => 'text', 'name' => 'license_product_slug', 'label' => __( 'Slug', 'subscriptionpro' ), 'value' => (string) ( $editing['slug'] ?? '' ), 'description' => __( 'Optional. Leave blank to generate the slug from the product name automatically.', 'subscriptionpro' ) ],
                                                        [ 'type' => 'text', 'name' => 'license_product_version', 'label' => __( 'Version', 'subscriptionpro' ), 'value' => (string) ( $editing['version'] ?? '' ), 'required' => true ],
                                                        [ 'type' => 'text', 'name' => 'license_product_requires', 'label' => __( 'Requires', 'subscriptionpro' ), 'value' => (string) ( $editing['requires'] ?? '' ) ],
                                                        [ 'type' => 'text', 'name' => 'license_product_tested', 'label' => __( 'Tested Up To', 'subscriptionpro' ), 'value' => (string) ( $editing['tested'] ?? '' ) ],
                                                        [ 'type' => 'text', 'name' => 'license_product_icon_url', 'label' => __( 'Icon URL', 'subscriptionpro' ), 'value' => (string) ( $editing['icon_url'] ?? '' ) ],
                                                        [ 'type' => 'text', 'name' => 'license_product_download_url', 'label' => __( 'Download URL', 'subscriptionpro' ), 'value' => (string) ( $editing['download_url'] ?? '' ), 'description' => __( 'Use a stable ZIP URL if you distribute packages from your own storage.', 'subscriptionpro' ) ],
                                                        [ 'type' => 'upload', 'name' => 'license_product_zip', 'label' => __( 'Upload ZIP', 'subscriptionpro' ), 'description' => __( 'Upload a ZIP package directly from the browser when preparing a new release.', 'subscriptionpro' ) ],
                                                        [ 'type' => 'text', 'name' => 'license_product_changelog_url', 'label' => __( 'Changelog URL', 'subscriptionpro' ), 'value' => (string) ( $editing['changelog_url'] ?? '' ) ],
                                                    ],
                                                ],
                                                [
                                                    'type'  => 'card',
                                                    'title' => __( 'Publishing Guide', 'subscriptionpro' ),
                                                    'icon'  => 'fa-solid fa-rocket',
                                                    'data'  => [
                                                        [
                                                            'type'  => 'list',
                                                            'items' => [
                                                                [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Each product slug becomes addressable through the update-check endpoints.', 'subscriptionpro' ) ],
                                                                [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Upload a ZIP or enter a download URL to make version delivery available.', 'subscriptionpro' ) ],
                                                                [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Keep version, requires, and tested fields aligned with the package you distribute.', 'subscriptionpro' ) ],
                                                            ],
                                                        ],
                                                        [
                                                            'type'       => 'alert-box',
                                                            'alert_type' => 'info',
                                                            'title'      => __( 'Release Tip', 'subscriptionpro' ),
                                                            'message'    => __( 'Use semantic versions so subscriber update checks can compare releases consistently.', 'subscriptionpro' ),
                                                        ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ]
                                )
                            ),
                        ],
                        'catalog' => [
                            'title' => __( 'Catalog', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-cells-large',
                            'badge' => $product_count,
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Product Library', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-boxes-stacked',
                                    'data'  => [ [
                                        'type'  => 'card',
                                        'title' => __( 'Published Products', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-boxes-stacked',
                                        'data'  => [ [
                                            'type'       => 'data-table',
                                            'id'         => 'subscriptionpro-license-products-table',
                                            'columns'    => [
                                                'name'     => [ 'title' => __( 'Product', 'subscriptionpro' ) ],
                                                'version'  => [ 'title' => __( 'Version', 'subscriptionpro' ) ],
                                                'requires' => [ 'title' => __( 'Compatibility', 'subscriptionpro' ) ],
                                                'download' => [ 'title' => __( 'Download', 'subscriptionpro' ) ],
                                                'actions'  => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $this->build_rows( $products ),
                                            'searchable' => true,
                                            'pagination' => [ 'enabled' => false ],
                                            'empty_state'=> [ 'title' => __( 'No license products have been added yet.', 'subscriptionpro' ) ],
                                        ] ],
                                    ] ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable'     => true,
                'id'         => 'subscriptionpro-license-product-form',
                'ajax'       => false,
                'submit'     => [
                    'text'         => $editing ? __( 'Update Product', 'subscriptionpro' ) : __( 'Save Product', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
                'attributes' => [
                    'method'  => 'post',
                    'enctype' => 'multipart/form-data',
                ],
            ],
        ];
    }

    private function build_rows( array $products ): array {
        $rows = [];

        foreach ( $products as $product ) {
            $rows[] = [
                'name'     => [
                    'content' => esc_html( (string) $product['name'] ) . '<br><small>' . esc_html( (string) $product['slug'] ) . '</small>',
                    'class'   => 'subscriptionpro-license-product-name',
                ],
                'version'  => esc_html( (string) ( $product['version'] ?? '' ) ),
                'requires' => esc_html(
                    sprintf(
                        /* translators: 1: required WordPress version, 2: tested up to version */
                        __( 'Requires %1$s · Tested %2$s', 'subscriptionpro' ),
                        (string) ( $product['requires'] ?: '—' ),
                        (string) ( $product['tested'] ?: '—' )
                    )
                ),
                'download' => ! empty( $product['download_url'] )
                    ? sprintf(
                        '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
                        esc_url( (string) $product['download_url'] ),
                        esc_html__( 'Download', 'subscriptionpro' )
                    )
                    : esc_html__( 'Not configured', 'subscriptionpro' ),
                'actions'  => $this->row_actions(
                    [
                        $this->create_url_button( __( 'Edit', 'subscriptionpro' ), $this->get_page_url( 'license-products', [ 'product_id' => (int) $product['id'] ] ), 'secondary', 'fa-solid fa-pen-to-square' ),
                    ]
                ),
            ];
        }

        return $rows;
    }
}
