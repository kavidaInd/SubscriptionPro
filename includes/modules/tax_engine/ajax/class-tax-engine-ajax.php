<?php
/**
 * Tax engine AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\tax_engine\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\tax_engine\db\CustomerTaxInfoTable;
use SubscriptionPro\modules\tax_engine\db\TaxRatesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TaxEngineAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_save_tax_rate'      => [ 'handler' => [ $this, 'handle_save_tax_rate' ], 'cap' => 'manage_options' ],
                'subscriptionpro_toggle_tax_rate'    => [ 'handler' => [ $this, 'handle_toggle_tax_rate' ], 'cap' => 'manage_options' ],
                'subscriptionpro_import_eu_vat_rates'=> [ 'handler' => [ $this, 'handle_import_eu_vat_rates' ], 'cap' => 'manage_options' ],
                'subscriptionpro_validate_vat_id'    => [ 'handler' => [ $this, 'handle_validate_vat_id' ], 'cap' => 'manage_options' ],
                'subscriptionpro_save_customer_tax'  => [ 'handler' => [ $this, 'handle_save_customer_tax' ], 'cap' => 'read' ],
            ]
        );
    }

    public function handle_save_tax_rate(): void {
        $this->verify_cap( 'manage_options' );

        $table      = new TaxRatesTable();
        $tax_rate_id= isset( $_POST['tax_rate_id'] ) ? absint( wp_unslash( (string) $_POST['tax_rate_id'] ) ) : 0;
        $data       = [
            'country_code'  => isset( $_POST['country_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['country_code'] ) ) : '',
            'state_code'    => isset( $_POST['state_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['state_code'] ) ) : '',
            'tax_name'      => isset( $_POST['tax_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['tax_name'] ) ) : '',
            'tax_rate'      => isset( $_POST['tax_rate'] ) ? (float) wp_unslash( (string) $_POST['tax_rate'] ) : 0,
            'priority'      => isset( $_POST['priority'] ) ? absint( wp_unslash( (string) $_POST['priority'] ) ) : 10,
            'tax_inclusive' => ! empty( $_POST['tax_inclusive'] ),
            'is_active'     => ! empty( $_POST['is_active'] ),
            'metadata'      => [],
            'updated_at'    => current_time( 'mysql' ),
        ];

        if ( $tax_rate_id > 0 ) {
            $table->update( $tax_rate_id, $data );
        } else {
            $data['created_at'] = current_time( 'mysql' );
            $tax_rate_id        = (int) $table->insert( $data );
        }

        $this->send_success(
            [
                'message'     => __( 'Tax rate saved.', 'subscriptionpro' ),
                'tax_rate_id' => $tax_rate_id,
                'redirect'    => $this->get_admin_page_url( 'tax-rates', [ 'tax_rate_id' => $tax_rate_id ] ),
            ]
        );
    }

    public function handle_toggle_tax_rate(): void {
        $this->verify_cap( 'manage_options' );

        $table      = new TaxRatesTable();
        $tax_rate_id= isset( $_POST['tax_rate_id'] ) ? absint( wp_unslash( (string) $_POST['tax_rate_id'] ) ) : 0;
        $rate       = $table->find( $tax_rate_id );

        if ( ! $rate ) {
            $this->send_error( __( 'Tax rate not found.', 'subscriptionpro' ), 404, 'tax_rate_not_found' );
        }

        $active = empty( $rate['is_active'] ) ? 1 : 0;

        $table->update(
            $tax_rate_id,
            [
                'is_active'  => $active,
                'updated_at' => current_time( 'mysql' ),
            ]
        );

        $this->send_success(
            [
                'message' => __( 'Tax rate status updated.', 'subscriptionpro' ),
                'active'  => (bool) $active,
                'reload'  => 150,
            ]
        );
    }

    public function handle_import_eu_vat_rates(): void {
        $this->verify_cap( 'manage_options' );

        $table = new TaxRatesTable();
        $rates = [
            'AT' => 20.0, 'BE' => 21.0, 'BG' => 20.0, 'HR' => 25.0, 'CY' => 19.0,
            'CZ' => 21.0, 'DK' => 25.0, 'EE' => 22.0, 'FI' => 25.5, 'FR' => 20.0,
            'DE' => 19.0, 'GR' => 24.0, 'HU' => 27.0, 'IE' => 23.0, 'IT' => 22.0,
            'LV' => 21.0, 'LT' => 21.0, 'LU' => 17.0, 'MT' => 18.0, 'NL' => 21.0,
            'PL' => 23.0, 'PT' => 23.0, 'RO' => 19.0, 'SK' => 23.0, 'SI' => 22.0,
            'ES' => 21.0, 'SE' => 25.0,
        ];

        $count = 0;

        foreach ( $rates as $country_code => $tax_rate ) {
            $existing = $table->find_matching_rate( $country_code, '' );
            $data     = [
                'country_code'  => $country_code,
                'state_code'    => '',
                'tax_name'      => __( 'VAT', 'subscriptionpro' ),
                'tax_rate'      => $tax_rate,
                'priority'      => 10,
                'tax_inclusive' => 0,
                'is_active'     => 1,
                'updated_at'    => current_time( 'mysql' ),
            ];

            if ( $existing ) {
                $table->update( (int) $existing['id'], $data );
            } else {
                $data['created_at'] = current_time( 'mysql' );
                $table->insert( $data );
            }

            $count++;
        }

        $this->send_success(
            [
                'message' => sprintf(
                    /* translators: %d: number of imported VAT rates */
                    __( 'Imported %d EU VAT rates.', 'subscriptionpro' ),
                    $count
                ),
                'count'   => $count,
                'reload'  => 150,
            ]
        );
    }

    public function handle_validate_vat_id(): void {
        $this->verify_cap( 'manage_options' );

        $vat_number   = isset( $_POST['vat_number'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['vat_number'] ) ) : '';
        $country_code = isset( $_POST['country_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['country_code'] ) ) : '';
        $validator    = $this->plugin->modules->get( 'tax_engine' )->get_vat_validator();

        if ( 'GB' === strtoupper( $country_code ) ) {
            $result = $validator->validate_gb_vat( $vat_number );
        } else {
            $result = $validator->validate_eu_vat( $vat_number, $country_code );
        }

        if ( empty( $result['valid'] ) ) {
            $this->send_error( (string) ( $result['message'] ?? __( 'VAT ID could not be validated.', 'subscriptionpro' ) ), 400, 'vat_invalid' );
        }

        $this->send_success(
            [
                'message' => (string) ( $result['message'] ?? __( 'VAT ID is valid.', 'subscriptionpro' ) ),
                'result'  => $result,
            ]
        );
    }

    public function handle_save_customer_tax(): void {
        $this->verify();

        $table   = new CustomerTaxInfoTable();
        $user_id = get_current_user_id();
        $current = $table->find_by_user_id( $user_id );
        $data    = [
            'user_id'         => $user_id,
            'country_code'    => isset( $_POST['country_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['country_code'] ) ) : '',
            'state_code'      => isset( $_POST['state_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['state_code'] ) ) : '',
            'city'            => isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['city'] ) ) : '',
            'postal_code'     => isset( $_POST['postal_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['postal_code'] ) ) : '',
            'company_name'    => isset( $_POST['company_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['company_name'] ) ) : '',
            'tax_id'          => isset( $_POST['tax_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['tax_id'] ) ) : '',
            'tax_id_verified' => ! empty( $_POST['tax_id_verified'] ),
            'is_business'     => ! empty( $_POST['is_business'] ),
            'metadata'        => [],
            'updated_at'      => current_time( 'mysql' ),
        ];

        if ( $current ) {
            $table->update( (int) $current['id'], $data );
        } else {
            $table->insert( $data );
        }

        $this->send_success(
            [
                'message' => __( 'Customer tax profile saved.', 'subscriptionpro' ),
            ]
        );
    }

    private function get_admin_page_url( string $page, array $params = [] ): string {
        return add_query_arg(
            array_merge( [ 'page' => 'subscriptionpro-dashboard', 'ug_page' => $page ], $params ),
            admin_url( 'admin.php' )
        );
    }
}
