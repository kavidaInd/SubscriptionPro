<?php
/**
 * Refund dispatcher.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RefundDispatcher {

    private Plugin $plugin;

    /** @var object|null */
    private $stripe = null;

    /** @var object|null */
    private $paypal = null;

    /** @var object|null */
    private $paddle = null;

    /** @var object|null */
    private $razorpay = null;

    /** @var object|null */
    private $mollie = null;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function refund_invoice( array $invoice, float $amount ): array {
        $gateway  = sanitize_key( (string) ( $invoice['gateway'] ?? '' ) );
        $metadata = is_array( $invoice['metadata'] ?? null ) ? $invoice['metadata'] : [];
        $currency = strtoupper( (string) ( $invoice['currency'] ?? 'USD' ) );

        if ( $amount <= 0 ) {
            throw new \RuntimeException( __( 'Refund amount must be greater than zero.', 'subscriptionpro' ) );
        }

        if ( in_array( $gateway, [ '', 'manual', 'bank_transfer' ], true ) ) {
            return [
                'id'      => 'manual-refund-' . (int) ( $invoice['id'] ?? 0 ),
                'status'  => 'processed',
                'gateway' => $gateway ?: 'manual',
            ];
        }

        $response = apply_filters( 'subscriptionpro/billing/refund_gateway_response', null, $gateway, $invoice, $amount, $currency );

        if ( is_array( $response ) ) {
            return $response;
        }

        return match ( $gateway ) {
            'stripe'   => $this->refund_stripe( $invoice, $amount, $currency ),
            'paypal'   => $this->refund_paypal( $invoice, $amount, $currency, $metadata ),
            'paddle'   => $this->refund_paddle( $invoice, $amount, $currency, $metadata ),
            'razorpay' => $this->refund_razorpay( $invoice, $amount, $currency ),
            'mollie'   => $this->refund_mollie( $invoice, $amount, $currency ),
            default    => throw new \RuntimeException(
                sprintf(
                    /* translators: %s: gateway slug */
                    __( 'Refunds are not supported for the %s gateway yet.', 'subscriptionpro' ),
                    $gateway
                )
            )
        };
    }

    private function refund_stripe( array $invoice, float $amount, string $currency ): array {
        $payment_intent = (string) ( $invoice['gateway_payment_intent_id'] ?? '' );

        if ( '' === $payment_intent ) {
            throw new \RuntimeException( __( 'Stripe payment intent is missing for this invoice.', 'subscriptionpro' ) );
        }

        return $this->stripe()->create_refund(
            [
                'payment_intent' => $payment_intent,
                'amount'         => $this->to_smallest_currency_unit( $amount, $currency ),
                'metadata'       => [
                    'subscriptionpro_invoice_id' => (string) (int) ( $invoice['id'] ?? 0 ),
                    'subscriptionpro_invoice'    => (string) ( $invoice['invoice_number'] ?? '' ),
                ],
            ]
        );
    }

    private function refund_paypal( array $invoice, float $amount, string $currency, array $metadata ): array {
        $capture_id = (string) ( $metadata['paypal_capture_id'] ?? $invoice['gateway_payment_intent_id'] ?? '' );

        if ( '' === $capture_id ) {
            throw new \RuntimeException( __( 'PayPal capture reference is missing for this invoice.', 'subscriptionpro' ) );
        }

        return $this->paypal()->refund_capture(
            $capture_id,
            [
                'amount' => [
                    'currency_code' => $currency,
                    'value'         => number_format( $amount, 2, '.', '' ),
                ],
                'note_to_payer' => sprintf(
                    /* translators: %s: invoice number */
                    __( 'Refund for invoice %s', 'subscriptionpro' ),
                    (string) ( $invoice['invoice_number'] ?? '' )
                ),
            ]
        );
    }

    private function refund_paddle( array $invoice, float $amount, string $currency, array $metadata ): array {
        $transaction_id = (string) ( $metadata['paddle_transaction_id'] ?? $invoice['gateway_invoice_id'] ?? '' );

        if ( '' === $transaction_id ) {
            throw new \RuntimeException( __( 'Paddle transaction reference is missing for this invoice.', 'subscriptionpro' ) );
        }

        return $this->paddle()->issue_credit(
            [
                'action'         => 'refund',
                'transaction_id' => $transaction_id,
                'items'          => [
                    [
                        'type'   => 'custom',
                        'amount' => number_format( $amount, 2, '.', '' ),
                    ],
                ],
                'currency_code'  => $currency,
            ]
        );
    }

    private function refund_razorpay( array $invoice, float $amount, string $currency ): array {
        $payment_id = (string) ( $invoice['gateway_payment_intent_id'] ?? '' );

        if ( '' === $payment_id ) {
            throw new \RuntimeException( __( 'Razorpay payment reference is missing for this invoice.', 'subscriptionpro' ) );
        }

        return $this->razorpay()->create_refund(
            $payment_id,
            [
                'amount'  => $this->to_smallest_currency_unit( $amount, $currency ),
                'notes'   => [
                    'subscriptionpro_invoice_id' => (string) (int) ( $invoice['id'] ?? 0 ),
                    'subscriptionpro_invoice'    => (string) ( $invoice['invoice_number'] ?? '' ),
                ],
                'receipt' => (string) ( $invoice['invoice_number'] ?? '' ),
                'speed'   => 'normal',
            ]
        );
    }

    private function refund_mollie( array $invoice, float $amount, string $currency ): array {
        $payment_id = (string) ( $invoice['gateway_payment_intent_id'] ?? $invoice['gateway_invoice_id'] ?? '' );

        if ( '' === $payment_id ) {
            throw new \RuntimeException( __( 'Mollie payment reference is missing for this invoice.', 'subscriptionpro' ) );
        }

        return $this->mollie()->create_refund(
            $payment_id,
            [
                'amount'      => [
                    'currency' => $currency,
                    'value'    => number_format( $amount, 2, '.', '' ),
                ],
                'description' => sprintf(
                    /* translators: %s: invoice number */
                    __( 'Refund for invoice %s', 'subscriptionpro' ),
                    (string) ( $invoice['invoice_number'] ?? '' )
                ),
            ]
        );
    }

    private function to_smallest_currency_unit( float $amount, string $currency ): int {
        $zero_decimal = [ 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' ];
        $multiplier   = in_array( strtolower( $currency ), $zero_decimal, true ) ? 1 : 100;

        return (int) round( $amount * $multiplier );
    }

    private function stripe() {
        return $this->resolve_gateway_client(
            $this->stripe,
            \SubscriptionPro\modules\gateway_stripe\StripeGatewayClient::class,
            __( 'Stripe refunds are unavailable because the Stripe gateway module is not loaded.', 'subscriptionpro' )
        );
    }

    private function paypal() {
        return $this->resolve_gateway_client(
            $this->paypal,
            \SubscriptionPro\modules\gateway_paypal\PayPalGatewayClient::class,
            __( 'PayPal refunds are unavailable because the PayPal gateway module is not loaded.', 'subscriptionpro' )
        );
    }

    private function paddle() {
        return $this->resolve_gateway_client(
            $this->paddle,
            \SubscriptionPro\modules\gateway_paddle\PaddleGatewayClient::class,
            __( 'Paddle refunds are unavailable because the Paddle gateway module is not loaded.', 'subscriptionpro' )
        );
    }

    private function razorpay() {
        return $this->resolve_gateway_client(
            $this->razorpay,
            \SubscriptionPro\modules\gateway_razorpay\RazorpayGatewayClient::class,
            __( 'Razorpay refunds are unavailable because the Razorpay gateway module is not loaded.', 'subscriptionpro' )
        );
    }

    private function mollie() {
        return $this->resolve_gateway_client(
            $this->mollie,
            \SubscriptionPro\modules\gateway_mollie\MollieGatewayClient::class,
            __( 'Mollie refunds are unavailable because the Mollie gateway module is not loaded.', 'subscriptionpro' )
        );
    }

    private function resolve_gateway_client( &$property, string $class, string $missing_message ) {
        if ( null === $property ) {
            if ( ! class_exists( $class ) ) {
                throw new \RuntimeException( $missing_message );
            }

            $property = new $class( $this->plugin );
        }

        return $property;
    }
}
