<?php
/**
 * VAT ID validator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\tax_engine;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VatIdValidator {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function validate_eu_vat( string $vat_number, string $country_code ): array {
        $country_code = strtoupper( sanitize_text_field( $country_code ) );
        $vat_number   = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $vat_number ) );
        $cache_key    = 'subscriptionpro_vies_' . md5( $country_code . ':' . $vat_number );
        $cached       = get_transient( $cache_key );

        if ( is_array( $cached ) ) {
            return $cached;
        }

        $envelope = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:urn="urn:ec.europa.eu:taxud:vies:services:checkVat:types">'
            . '<soap:Body>'
            . '<urn:checkVat>'
            . '<urn:countryCode>' . esc_html( $country_code ) . '</urn:countryCode>'
            . '<urn:vatNumber>' . esc_html( $vat_number ) . '</urn:vatNumber>'
            . '</urn:checkVat>'
            . '</soap:Body>'
            . '</soap:Envelope>';

        $response = wp_remote_post(
            'https://ec.europa.eu/taxation_customs/vies/services/checkVatService',
            [
                'timeout' => 30,
                'headers' => [
                    'Content-Type' => 'text/xml; charset=utf-8',
                    'SOAPAction'   => '',
                ],
                'body'    => $envelope,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return [
                'valid'   => false,
                'message' => $response->get_error_message(),
                'source'  => 'vies',
            ];
        }

        $body   = (string) wp_remote_retrieve_body( $response );
        $status = (int) wp_remote_retrieve_response_code( $response );

        if ( $status < 200 || $status >= 300 || '' === $body ) {
            return [
                'valid'   => false,
                'message' => __( 'VIES validation request failed.', 'subscriptionpro' ),
                'source'  => 'vies',
            ];
        }

        $xml = simplexml_load_string( $body );

        if ( false === $xml ) {
            return [
                'valid'   => false,
                'message' => __( 'Unable to parse the VIES response.', 'subscriptionpro' ),
                'source'  => 'vies',
            ];
        }

        $namespaces = $xml->getNamespaces( true );
        $body_node  = isset( $namespaces['soap'] ) ? $xml->children( $namespaces['soap'] )->Body : $xml;
        $response_node = $body_node;

        foreach ( $response_node->children() as $child ) {
            $response_node = $child;
            break;
        }

        $result = [
            'valid'        => filter_var( (string) ( $response_node->valid ?? 'false' ), FILTER_VALIDATE_BOOLEAN ),
            'country_code' => (string) ( $response_node->countryCode ?? $country_code ),
            'vat_number'   => (string) ( $response_node->vatNumber ?? $vat_number ),
            'name'         => trim( (string) ( $response_node->name ?? '' ) ),
            'address'      => trim( preg_replace( '/\s+/', ' ', (string) ( $response_node->address ?? '' ) ) ),
            'message'      => '',
            'source'       => 'vies',
        ];

        $result['message'] = $result['valid']
            ? __( 'VAT number is valid.', 'subscriptionpro' )
            : __( 'VAT number could not be validated.', 'subscriptionpro' );

        set_transient( $cache_key, $result, 30 * DAY_IN_SECONDS );

        return $result;
    }

    public function validate_gb_vat( string $vat_number ): array {
        $vat_number = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $vat_number ) );
        $cache_key  = 'subscriptionpro_hmrc_' . md5( $vat_number );
        $cached     = get_transient( $cache_key );

        if ( is_array( $cached ) ) {
            return $cached;
        }

        $response = wp_remote_get(
            'https://api.service.hmrc.gov.uk/organisations/vat/check-vat-number/lookup/' . rawurlencode( $vat_number ),
            [
                'timeout' => 30,
                'headers' => [
                    'Accept' => 'application/vnd.hmrc.1.0+json',
                ],
            ]
        );

        if ( is_wp_error( $response ) ) {
            return [
                'valid'   => false,
                'message' => $response->get_error_message(),
                'source'  => 'hmrc',
            ];
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        $data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $data   = is_array( $data ) ? $data : [];

        if ( $status < 200 || $status >= 300 ) {
            return [
                'valid'   => false,
                'message' => (string) ( $data['message'] ?? __( 'HMRC validation request failed.', 'subscriptionpro' ) ),
                'source'  => 'hmrc',
            ];
        }

        $result = [
            'valid'      => ! empty( $data['target']['vatNumber'] ),
            'vat_number' => (string) ( $data['target']['vatNumber'] ?? $vat_number ),
            'name'       => (string) ( $data['target']['name'] ?? '' ),
            'address'    => trim(
                implode(
                    ', ',
                    array_filter(
                        [
                            $data['target']['address']['line1'] ?? '',
                            $data['target']['address']['line2'] ?? '',
                            $data['target']['address']['postcode'] ?? '',
                        ]
                    )
                )
            ),
            'message'    => ! empty( $data['target']['vatNumber'] ) ? __( 'VAT number is valid.', 'subscriptionpro' ) : __( 'VAT number could not be validated.', 'subscriptionpro' ),
            'source'     => 'hmrc',
        ];

        set_transient( $cache_key, $result, 30 * DAY_IN_SECONDS );

        return $result;
    }
}
