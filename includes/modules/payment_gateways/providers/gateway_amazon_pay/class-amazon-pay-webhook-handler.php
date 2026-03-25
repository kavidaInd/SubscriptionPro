<?php
/**
 * Amazon Pay webhook handler.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_amazon_pay;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\BillingEngine;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AmazonPayWebhookHandler {

	private Plugin $plugin;

	private AmazonPayGatewayClient $client;

	private BillingEngine $engine;

	private SubscriptionsTable $subscriptions;

	public function __construct( Plugin $plugin, AmazonPayGatewayClient $client ) {
		$this->plugin        = $plugin;
		$this->client        = $client;
		$this->engine        = new BillingEngine( $plugin );
		$this->subscriptions = new SubscriptionsTable();
	}

	public function handle( array $event ): void {
		$object_type   = (string) ( $event['ObjectType'] ?? $event['objectType'] ?? '' );
		$object_id     = (string) ( $event['ObjectId'] ?? $event['objectId'] ?? '' );
		$notification  = strtolower( (string) ( $event['NotificationType'] ?? $event['notificationType'] ?? '' ) );
		$subscription  = $this->find_subscription( $object_id );

		if ( ! $subscription ) {
			return;
		}

		if ( 'charge' === strtolower( $object_type ) && in_array( $notification, [ 'capture', 'authorize', 'update' ], true ) ) {
			$charge   = $this->client->get_charge( $object_id );
			$status   = strtoupper( (string) ( $charge['statusDetails']['state'] ?? $charge['statusDetails']['reasonCode'] ?? '' ) );
			$amount   = (float) ( $charge['chargeAmount']['amount'] ?? 0 );
			$currency = strtoupper( (string) ( $charge['chargeAmount']['currencyCode'] ?? $subscription['currency'] ?? 'USD' ) );

			if ( in_array( $status, [ 'CAPTURED', 'AUTHORIZED', 'COMPLETED' ], true ) ) {
				$this->engine->record_payment(
					(int) $subscription['id'],
					[
						'gateway'                   => 'amazon_pay',
						'gateway_invoice_id'        => (string) ( $charge['chargeId'] ?? $object_id ),
						'gateway_payment_intent_id' => (string) ( $charge['chargeId'] ?? $object_id ),
						'amount'                    => $amount,
						'currency'                  => $currency,
						'paid_at'                   => gmdate( 'Y-m-d H:i:s' ),
						'items'                     => [
							[
								'description' => __( 'Amazon Pay payment', 'subscriptionpro' ),
								'quantity'    => 1,
								'amount'      => $amount,
								'item_type'   => 'renewal',
							],
						],
					]
				);

				return;
			}

			if ( in_array( $status, [ 'DECLINED', 'CANCELED', 'FAILED' ], true ) ) {
				$this->subscriptions->update(
					(int) $subscription['id'],
					[
						'status' => 'past_due',
					]
				);

				do_action( BillingCoreModule::HOOK_INVOICE_FAILED, (int) $subscription['id'], $this->subscriptions->find( (int) $subscription['id'] ), $charge );
			}
		}
	}

	private function find_subscription( string $reference ): ?array {
		if ( '' === $reference ) {
			return null;
		}

		$rows = $this->subscriptions->find_where(
			[
				'gateway'                 => 'amazon_pay',
				'gateway_subscription_id' => $reference,
			],
			1,
			0
		);

		if ( ! empty( $rows[0] ) ) {
			return $rows[0];
		}

		$rows = $this->subscriptions->find_where(
			[
				'gateway' => 'amazon_pay',
			],
			50,
			0
		);

		foreach ( $rows as $row ) {
			$metadata = is_array( $row['metadata'] ?? null ) ? $row['metadata'] : [];

			if ( $reference === (string) ( $metadata['amazon_pay_checkout_session_id'] ?? '' ) ) {
				return $row;
			}
		}

		return null;
	}
}
