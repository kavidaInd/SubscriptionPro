<?php
/**
 * Mollie gateway AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_mollie\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\gateway_mollie\MollieGatewayClient;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MollieGatewayAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    private ?MollieGatewayClient $client = null;

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_mollie_save_settings'   => [ $this, 'handle_save_settings' ],
                'subscriptionpro_mollie_test_connection' => [ $this, 'handle_test_connection' ],
            ]
        );
    }

    public function handle_save_settings(): void {
        $data = $this->sanitize_fields(
            (array) wp_unslash( $_POST ),
            [
                'mollie_api_key' => [ 'type' => 'text', 'default' => '' ],
            ]
        );

        if ( ! $this->plugin->settings->save_module_settings( 'mollie', $data ) ) {
            $this->send_error( __( 'Mollie settings could not be saved.', 'subscriptionpro' ), 500, 'save_failed' );
        }

        $this->send_success(
            [
                'message'       => __( 'Mollie settings saved.', 'subscriptionpro' ),
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:gateway-settings-saved',
                        'detail' => [ 'gateway' => 'mollie' ],
                    ],
                ],
            ]
        );
    }

    public function handle_test_connection(): void {
        try {
            $methods = $this->client()->list_payment_methods(
                [
                    'sequenceType' => 'first',
                ]
            );

            $this->send_success(
                [
                    'message'       => __( 'Mollie API connection succeeded.', 'subscriptionpro' ),
                    'data'          => $methods,
                    'trigger_event' => [
                        [
                            'name'   => 'subscriptionpro:gateway-connection-tested',
                            'detail' => [ 'gateway' => 'mollie', 'status' => 'success' ],
                        ],
                    ],
                ]
            );
        } catch ( \Throwable $throwable ) {
            $this->send_error( $throwable->getMessage(), 400, 'mollie_connection_failed' );
        }
    }

    private function client(): MollieGatewayClient {
        if ( null === $this->client ) {
            $this->client = new MollieGatewayClient( $this->plugin );
        }

        return $this->client;
    }
}
