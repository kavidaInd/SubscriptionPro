<?php
/**
 * Tax calculator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\tax_engine;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\tax_engine\db\CustomerTaxInfoTable;
use SubscriptionPro\modules\tax_engine\db\TaxRatesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TaxCalculator {

    private Plugin $plugin;

    private TaxRatesTable $tax_rates;

    private CustomerTaxInfoTable $customer_tax_info;

    private const EU_COUNTRIES = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE',
        'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT',
        'RO', 'SK', 'SI', 'ES', 'SE',
    ];

    public function __construct( Plugin $plugin ) {
        $this->plugin            = $plugin;
        $this->tax_rates         = new TaxRatesTable();
        $this->customer_tax_info = new CustomerTaxInfoTable();
    }

    public function calculate( float $amount, int $user_id, int $plan_id ): array {
        $amount = max( 0, $amount );

        if ( $amount <= 0 || empty( $this->plugin->settings->get_option( 'billing_tax_enabled', false ) ) ) {
            return $this->empty_result();
        }

        $customer = $this->customer_tax_info->find_by_user_id( $user_id );

        if ( ! $customer ) {
            return $this->empty_result();
        }

        $country_code = strtoupper( (string) ( $customer['country_code'] ?? '' ) );
        $state_code   = strtoupper( (string) ( $customer['state_code'] ?? '' ) );
        $seller_country = strtoupper( (string) $this->plugin->settings->get_option( 'tax_seller_country', 'IN' ) );

        if ( $this->is_reverse_charge_applicable( $customer, $seller_country ) ) {
            return [
                'tax_amount'    => 0.0,
                'tax_rate'      => 0.0,
                'tax_name'      => 'Reverse Charge',
                'tax_inclusive' => false,
                'tax_rate_id'   => 0,
                'country_code'  => $country_code,
                'state_code'    => $state_code,
                'source'        => 'reverse_charge',
            ];
        }

        $stripe_enabled = ! empty( $this->plugin->settings->get_option( 'tax_stripe_delegate_enabled', false ) )
            && ! empty( $this->plugin->settings->get_option( 'stripe_tax_enabled', false ) );

        if ( $stripe_enabled ) {
            $stripe_tax = $this->calculate_via_stripe( $amount, $customer, $plan_id );

            if ( ! empty( $stripe_tax['source'] ) ) {
                return $stripe_tax;
            }
        }

        $rate = $this->tax_rates->find_matching_rate( $country_code, $state_code );

        if ( ! $rate ) {
            return $this->empty_result(
                [
                    'country_code' => $country_code,
                    'state_code'   => $state_code,
                ]
            );
        }

        $tax_rate      = (float) ( $rate['tax_rate'] ?? 0 );
        $tax_inclusive = ! empty( $rate['tax_inclusive'] );
        $tax_amount    = $tax_inclusive
            ? $this->calculate_inclusive_tax_amount( $amount, $tax_rate )
            : round( $amount * ( $tax_rate / 100 ), 2 );

        return [
            'tax_amount'    => $tax_amount,
            'tax_rate'      => $tax_rate,
            'tax_name'      => (string) ( $rate['tax_name'] ?? $this->plugin->settings->get_option( 'tax_default_name', 'Sales Tax' ) ),
            'tax_inclusive' => $tax_inclusive,
            'tax_rate_id'   => (int) ( $rate['id'] ?? 0 ),
            'country_code'  => $country_code,
            'state_code'    => $state_code,
            'source'        => 'local_rate',
        ];
    }

    private function is_reverse_charge_applicable( array $customer, string $seller_country ): bool {
        $country_code = strtoupper( (string) ( $customer['country_code'] ?? '' ) );

        return ! empty( $customer['is_business'] )
            && ! empty( $customer['tax_id_verified'] )
            && in_array( $country_code, self::EU_COUNTRIES, true )
            && in_array( $seller_country, self::EU_COUNTRIES, true )
            && $country_code !== $seller_country;
    }

    private function calculate_via_stripe( float $amount, array $customer, int $plan_id ): array {
        $secret_key = (string) $this->plugin->settings->get_option( 'stripe_secret_key', '' );

        if ( '' === $secret_key ) {
            return $this->empty_result();
        }

        $body = [
            'currency' => strtolower( (string) $this->plugin->settings->get_option( 'billing_currency', 'usd' ) ),
            'customer_details' => [
                'address' => [
                    'country'     => strtoupper( (string) ( $customer['country_code'] ?? '' ) ),
                    'state'       => (string) ( $customer['state_code'] ?? '' ),
                    'postal_code' => (string) ( $customer['postal_code'] ?? '' ),
                ],
                'address_source' => 'billing',
                'taxability_override' => 'none',
            ],
            'line_items' => [
                [
                    'amount' => (string) $this->to_stripe_minor_amount( $amount, (string) $this->plugin->settings->get_option( 'billing_currency', 'USD' ) ),
                    'reference' => 'plan-' . $plan_id,
                ],
            ],
        ];

        if ( ! empty( $customer['tax_id'] ) ) {
            $body['customer_details']['tax_ids'] = [
                [
                    'type'  => 'eu_vat',
                    'value' => (string) $customer['tax_id'],
                ],
            ];
        }

        $response = wp_remote_post(
            'https://api.stripe.com/v1/tax/calculations',
            [
                'timeout' => 30,
                'headers' => [
                    'Authorization' => 'Bearer ' . $secret_key,
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                ],
                'body'    => $this->flatten_body( $body ),
            ]
        );

        if ( is_wp_error( $response ) ) {
            return $this->empty_result();
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        $data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $data   = is_array( $data ) ? $data : [];

        if ( $status < 200 || $status >= 300 ) {
            return $this->empty_result();
        }

        $tax_amount = isset( $data['tax_amount_exclusive'] )
            ? $this->from_stripe_minor_amount( (int) $data['tax_amount_exclusive'], (string) $this->plugin->settings->get_option( 'billing_currency', 'USD' ) )
            : 0.0;

        $line_item = is_array( $data['line_items']['data'][0] ?? null ) ? $data['line_items']['data'][0] : [];
        $tax_rate  = isset( $line_item['tax_rate_details']['percentage_decimal'] ) ? (float) $line_item['tax_rate_details']['percentage_decimal'] : 0.0;

        return [
            'tax_amount'    => $tax_amount,
            'tax_rate'      => $tax_rate,
            'tax_name'      => (string) ( $line_item['tax_rate_details']['display_name'] ?? 'Stripe Tax' ),
            'tax_inclusive' => false,
            'tax_rate_id'   => 0,
            'country_code'  => strtoupper( (string) ( $customer['country_code'] ?? '' ) ),
            'state_code'    => strtoupper( (string) ( $customer['state_code'] ?? '' ) ),
            'source'        => 'stripe_tax',
        ];
    }

    private function calculate_inclusive_tax_amount( float $amount, float $tax_rate ): float {
        if ( $tax_rate <= 0 ) {
            return 0.0;
        }

        $exclusive = $amount / ( 1 + ( $tax_rate / 100 ) );

        return round( $amount - $exclusive, 2 );
    }

    private function to_stripe_minor_amount( float $amount, string $currency ): int {
        $zero_decimal = [ 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' ];

        if ( in_array( strtolower( $currency ), $zero_decimal, true ) ) {
            return max( 0, (int) round( $amount ) );
        }

        return max( 0, (int) round( $amount * 100 ) );
    }

    private function from_stripe_minor_amount( int $amount, string $currency ): float {
        $zero_decimal = [ 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' ];

        if ( in_array( strtolower( $currency ), $zero_decimal, true ) ) {
            return (float) $amount;
        }

        return round( $amount / 100, 2 );
    }

    private function flatten_body( array $data, string $prefix = '' ): array {
        $flattened = [];

        foreach ( $data as $key => $value ) {
            $key = '' === $prefix ? (string) $key : $prefix . '[' . $key . ']';

            if ( is_array( $value ) ) {
                $flattened = array_merge( $flattened, $this->flatten_body( $value, $key ) );
                continue;
            }

            if ( null === $value ) {
                continue;
            }

            $flattened[ $key ] = is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value;
        }

        return $flattened;
    }

    private function empty_result( array $extra = [] ): array {
        return array_merge(
            [
                'tax_amount'    => 0.0,
                'tax_rate'      => 0.0,
                'tax_name'      => (string) $this->plugin->settings->get_option( 'tax_default_name', 'Sales Tax' ),
                'tax_inclusive' => false,
                'tax_rate_id'   => 0,
                'country_code'  => '',
                'state_code'    => '',
                'source'        => '',
            ],
            $extra
        );
    }
}
