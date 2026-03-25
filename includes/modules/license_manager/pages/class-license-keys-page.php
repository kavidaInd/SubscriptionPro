<?php
/**
 * License keys page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\license_manager\db\LicenseActivationsTable;
use SubscriptionPro\modules\license_manager\db\LicenseKeysTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseKeysPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $table       = new LicenseKeysTable();
        $activations = new LicenseActivationsTable();
        $search      = isset( $_GET['license_search'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['license_search'] ) ) : '';
        $status      = isset( $_GET['license_status'] ) ? sanitize_key( wp_unslash( (string) $_GET['license_status'] ) ) : '';
        $keys        = $table->find_where( $status ? [ 'status' => $status ] : [], 200, 0 );
        $active_count = 0;
        $suspended_count = 0;

        if ( '' !== $search ) {
            $keys = array_values(
                array_filter(
                    $keys,
                    static function ( array $row ) use ( $search ): bool {
                        return false !== stripos( (string) $row['license_key'], $search );
                    }
                )
            );
        }

        foreach ( $keys as $row ) {
            if ( 'active' === (string) $row['status'] ) {
                $active_count++;
            } else {
                $suspended_count++;
            }
        }

        $visible_label = '' !== $search
            ? sprintf(
                /* translators: %s: search query */
                __( 'Filtered by search: %s', 'subscriptionpro' ),
                $search
            )
            : __( 'Showing all available keys in the current registry view.', 'subscriptionpro' );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-license-keys',
            'page_slug' => 'license-keys',
            'class'     => 'subscriptionpro-license-keys subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'License Keys', 'subscriptionpro' ),
                'subtitle' => __( 'Search keys, review activation usage, and monitor key status across your installed products.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-key',
                'actions'  => [
                    $this->create_url_button( __( 'All', 'subscriptionpro' ), $this->get_page_url( 'license-keys' ), 'secondary', 'fa-solid fa-table-list' ),
                    $this->create_url_button( __( 'Active', 'subscriptionpro' ), $this->get_page_url( 'license-keys', [ 'license_status' => 'active' ] ), 'secondary', 'fa-solid fa-circle-check' ),
                    $this->create_url_button( __( 'Suspended', 'subscriptionpro' ), $this->get_page_url( 'license-keys', [ 'license_status' => 'suspended' ] ), 'secondary', 'fa-solid fa-circle-pause' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Registry Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Visible Keys', 'subscriptionpro' ), 'value' => count( $keys ), 'icon' => 'fa-solid fa-key', 'class' => 'info' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active', 'subscriptionpro' ), 'value' => $active_count, 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Suspended', 'subscriptionpro' ), 'value' => $suspended_count, 'icon' => 'fa-solid fa-circle-pause', 'class' => 'warning' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'registry'    => [
                            'title' => __( 'Registry', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table',
                            'badge' => count( $keys ),
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Key Registry', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-table',
                                    'data'  => [
                                        [
                                            'type'       => 'alert-box',
                                            'alert_type' => 'info',
                                            'title'      => __( 'Current View', 'subscriptionpro' ),
                                            'message'    => $visible_label,
                                        ],
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'License Key Register', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-key',
                                            'data'  => [ [
                                                'type'       => 'data-table',
                                                'id'         => 'subscriptionpro-license-keys-table',
                                                'title'      => __( 'License Key Register', 'subscriptionpro' ),
                                                'columns'    => [
                                                    'key'         => [ 'title' => __( 'Key', 'subscriptionpro' ) ],
                                                    'status'      => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                    'activations' => [ 'title' => __( 'Activations', 'subscriptionpro' ) ],
                                                    'expiry'      => [ 'title' => __( 'Expiry', 'subscriptionpro' ) ],
                                                ],
                                                'data'       => $this->build_rows( $keys, $activations ),
                                                'searchable' => true,
                                                'search_placeholder' => __( 'Search keys, statuses, activation usage, or expiry…', 'subscriptionpro' ),
                                                'pagination' => [ 'enabled' => count( $keys ) > 15, 'page_size' => 15 ],
                                                'empty_state'=> [
                                                    'title'       => __( 'No license keys match the current view.', 'subscriptionpro' ),
                                                    'description' => __( 'Generate or sync licenses from paid subscriptions to begin populating the registry.', 'subscriptionpro' ),
                                                ],
                                            ] ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'operations' => [
                            'title' => __( 'Operations', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-circle-info',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Operator Notes', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-circle-info',
                                    'data'  => [ [
                                        'type'  => 'card',
                                        'title' => __( 'Registry Guidance', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-book-open',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use the built-in table search to find a specific key quickly.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Header filters let you isolate suspended or active license pools.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Activation usage is shown against the limit configured on each key.', 'subscriptionpro' ) ],
                                                ],
                                            ],
                                        ],
                                    ] ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function build_rows( array $keys, LicenseActivationsTable $activations ): array {
        $rows = [];

        foreach ( $keys as $key ) {
            $count  = $activations->count( [ 'license_id' => (int) $key['id'], 'is_active' => 1 ] );
            $status = (string) ( $key['status'] ?? 'inactive' );

            $rows[] = [
                'key'         => esc_html( (string) $key['license_key'] ),
                'status'      => [
                    'content' => esc_html( ucfirst( $status ) ),
                    'class'   => 'active' === $status ? 'success' : ( 'suspended' === $status ? 'warning' : 'secondary' ),
                ],
                'activations' => esc_html( $count . ' / ' . (int) $key['activations_limit'] ),
                'expiry'      => esc_html( ! empty( $key['expires_at'] ) ? $this->format_date_time( (string) $key['expires_at'] ) : __( 'Never', 'subscriptionpro' ) ),
            ];
        }

        return $rows;
    }
}
