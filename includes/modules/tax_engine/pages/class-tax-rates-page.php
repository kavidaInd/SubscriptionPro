<?php
/**
 * Tax rates page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\tax_engine\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\tax_engine\db\TaxRatesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TaxRatesPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $rates_table       = new TaxRatesTable();
        $rates             = $rates_table->find_where( [], 500, 0 );
        $selected_rate_id  = isset( $_GET['tax_rate_id'] ) ? absint( wp_unslash( (string) $_GET['tax_rate_id'] ) ) : 0;
        $selected_rate     = $selected_rate_id > 0 ? $rates_table->find( $selected_rate_id ) : null;

        if ( ! $selected_rate ) {
            $selected_rate = [
                'id'            => 0,
                'country_code'  => '',
                'state_code'    => '',
                'tax_name'      => 'VAT',
                'tax_rate'      => 0,
                'priority'      => 10,
                'tax_inclusive' => false,
                'is_active'     => true,
            ];
        }

        $rows = [];

        foreach ( $rates as $rate ) {
            $rows[] = [
                'region'   => esc_html( (string) $rate['country_code'] . ( ! empty( $rate['state_code'] ) ? ' / ' . (string) $rate['state_code'] : '' ) ),
                'name'     => esc_html( (string) $rate['tax_name'] ),
                'rate'     => esc_html( number_format_i18n( (float) $rate['tax_rate'], 2 ) . '%' ),
                'priority' => esc_html( (string) (int) $rate['priority'] ),
                'mode'     => esc_html( ! empty( $rate['tax_inclusive'] ) ? __( 'Inclusive', 'subscriptionpro' ) : __( 'Exclusive', 'subscriptionpro' ) ),
                'status'   => [
                    'content' => ! empty( $rate['is_active'] ) ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ),
                    'class'   => ! empty( $rate['is_active'] ) ? 'success' : 'warning',
                ],
                'actions'  => $this->build_actions( (int) $rate['id'], ! empty( $rate['is_active'] ) ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-tax-rates',
            'page_slug' => 'tax-rates',
            'class'     => 'subscriptionpro-tax-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Tax Rates', 'subscriptionpro' ),
                'subtitle' => __( 'Configure country and state-level tax rules, control inclusive versus exclusive handling, and seed EU VAT defaults when needed.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-percent',
                'actions'  => [
                    $this->create_ajax_button(
                        __( 'Import Standard EU VAT Rates', 'subscriptionpro' ),
                        'subscriptionpro_import_eu_vat_rates',
                        [],
                        'secondary',
                        'fa-solid fa-earth-europe',
                        '',
                        'subscriptionpro_admin_nonce'
                    ),
                ],
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'editor' => [
                            'title' => __( 'Rate Editor', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-pen-to-square',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Tax Rate Editor', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-sliders',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Regional Tax Rule', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-location-dot',
                                            'data'  => [
                                                [ 'type' => 'html', 'content' => '<input type="hidden" name="tax_rate_id" value="' . esc_attr( (string) (int) $selected_rate['id'] ) . '">' ],
                                                [ 'type' => 'text', 'name' => 'country_code', 'label' => __( 'Country Code', 'subscriptionpro' ), 'value' => (string) $selected_rate['country_code'], 'required' => true, 'description' => __( 'Use ISO-2 country codes like US, IN, DE, or FR.', 'subscriptionpro' ) ],
                                                [ 'type' => 'text', 'name' => 'state_code', 'label' => __( 'State / Region Code', 'subscriptionpro' ), 'value' => (string) $selected_rate['state_code'], 'description' => __( 'Optional. Leave blank to apply the rate across the full country.', 'subscriptionpro' ) ],
                                                [ 'type' => 'text', 'name' => 'tax_name', 'label' => __( 'Tax Name', 'subscriptionpro' ), 'value' => (string) $selected_rate['tax_name'], 'required' => true ],
                                                [ 'type' => 'number', 'name' => 'tax_rate', 'label' => __( 'Tax Rate (%)', 'subscriptionpro' ), 'value' => (float) $selected_rate['tax_rate'], 'min' => 0, 'step' => 0.01 ],
                                                [ 'type' => 'number', 'name' => 'priority', 'label' => __( 'Priority', 'subscriptionpro' ), 'value' => (int) $selected_rate['priority'], 'min' => 0, 'step' => 1 ],
                                                [ 'type' => 'toggle', 'name' => 'tax_inclusive', 'label' => __( 'Tax Inclusive Pricing', 'subscriptionpro' ), 'value' => ! empty( $selected_rate['tax_inclusive'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'is_active', 'label' => __( 'Rate Active', 'subscriptionpro' ), 'value' => ! empty( $selected_rate['is_active'] ) ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'registry' => [
                            'title' => __( 'Rate Registry', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Configured Tax Rates', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-list-check',
                                    'data'  => [
                                        [
                                            'type'       => 'data-table',
                                            'id'         => 'subscriptionpro-tax-rates-table',
                                            'title'      => __( 'Configured Tax Rates', 'subscriptionpro' ),
                                            'columns'    => [
                                                'region'   => [ 'title' => __( 'Region', 'subscriptionpro' ) ],
                                                'name'     => [ 'title' => __( 'Tax Name', 'subscriptionpro' ) ],
                                                'rate'     => [ 'title' => __( 'Rate', 'subscriptionpro' ) ],
                                                'priority' => [ 'title' => __( 'Priority', 'subscriptionpro' ) ],
                                                'mode'     => [ 'title' => __( 'Mode', 'subscriptionpro' ) ],
                                                'status'   => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'actions'  => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $rows,
                                            'searchable' => true,
                                            'search_placeholder' => __( 'Search regions, tax names, modes, or statuses…', 'subscriptionpro' ),
                                            'pagination' => [ 'enabled' => count( $rows ) > 12, 'page_size' => 12 ],
                                            'empty_state'=> [
                                                'title'       => __( 'No tax rates are configured yet.', 'subscriptionpro' ),
                                                'description' => __( 'Add a custom region rule or import the standard EU VAT set to populate this registry quickly.', 'subscriptionpro' ),
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-tax-rate-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_tax_rate',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Tax Rate', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }

    private function build_actions( int $tax_rate_id, bool $is_active ): array {
        $toggle_label = $is_active ? __( 'Deactivate', 'subscriptionpro' ) : __( 'Activate', 'subscriptionpro' );

        return $this->row_actions(
            [
                $this->create_url_button(
                    __( 'Edit', 'subscriptionpro' ),
                    $this->get_page_url( 'tax-rates', [ 'tax_rate_id' => $tax_rate_id ] ),
                    'secondary',
                    'fa-solid fa-pen-to-square'
                ),
                $this->create_ajax_button(
                    $toggle_label,
                    'subscriptionpro_toggle_tax_rate',
                    [ 'tax_rate_id' => $tax_rate_id ],
                    'secondary',
                    'fa-solid fa-toggle-on'
                ),
            ]
        );
    }
}
