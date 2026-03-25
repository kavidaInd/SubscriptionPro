<?php
/**
 * Manual subscription creator.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\subscription_admin\db\AdminActionLogsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ManualSubscriptionCreator {

    private Plugin $plugin;

    private PlansTable $plans;

    private SubscriptionsTable $subscriptions;

    private AdminActionLogsTable $logs;

    public function __construct( Plugin $plugin ) {
        $this->plugin        = $plugin;
        $this->plans         = new PlansTable();
        $this->subscriptions = new SubscriptionsTable();
        $this->logs          = new AdminActionLogsTable();
    }

    public function create( array $data ): int {
        $user_id    = isset( $data['user_id'] ) ? absint( $data['user_id'] ) : 0;
        $plan_id    = isset( $data['plan_id'] ) ? absint( $data['plan_id'] ) : 0;
        $start_date = isset( $data['start_date'] ) ? sanitize_text_field( (string) $data['start_date'] ) : '';
        $end_date   = isset( $data['end_date'] ) ? sanitize_text_field( (string) $data['end_date'] ) : '';
        $status     = isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : 'active';
        $notes      = isset( $data['internal_notes'] ) ? sanitize_textarea_field( (string) $data['internal_notes'] ) : '';

        $user = get_userdata( $user_id );
        $plan = $this->plans->find( $plan_id );

        if ( ! $user || ! $plan ) {
            return 0;
        }

        $valid_statuses = [ 'incomplete', 'trialing', 'active', 'past_due', 'paused', 'cancelled' ];

        if ( ! in_array( $status, $valid_statuses, true ) ) {
            $status = 'active';
        }

        $start = $this->normalize_datetime( $start_date ) ?: gmdate( 'Y-m-d 00:00:00' );
        $end   = $this->normalize_datetime( $end_date );

        if ( $end && strtotime( $end ) < strtotime( $start ) ) {
            return 0;
        }

        $metadata = [
            'created_via'      => 'admin_manual',
            'internal_notes'   => $notes,
            'created_by_admin' => get_current_user_id(),
            'pending_plan_id'  => 0,
        ];

        $subscription_id = $this->subscriptions->insert(
            [
                'user_id'                 => $user_id,
                'plan_id'                 => $plan_id,
                'status'                  => $status,
                'gateway'                 => 'manual',
                'gateway_customer_id'     => 'admin-user-' . $user_id,
                'gateway_subscription_id' => 'admin-created-' . uniqid( '', true ),
                'discount_id'             => 0,
                'amount'                  => (float) ( $plan['price'] ?? 0 ),
                'currency'                => (string) ( $plan['currency'] ?? 'USD' ),
                'current_period_start'    => $start,
                'current_period_end'      => $end,
                'trial_start'             => 'trialing' === $status ? $start : null,
                'trial_end'               => 'trialing' === $status ? $end : null,
                'cancel_at_period_end'    => 0,
                'metadata'                => $metadata,
                'created_at'              => current_time( 'mysql' ),
                'updated_at'              => current_time( 'mysql' ),
            ]
        );

        if ( $subscription_id <= 0 ) {
            return 0;
        }

        $subscription = $this->subscriptions->find( $subscription_id );

        if ( $subscription ) {
            do_action( BillingCoreModule::HOOK_SUBSCRIPTION_CREATED, $subscription_id, $subscription );
        }

        $this->log_action(
            'manual_subscription_created',
            'subscription',
            $subscription_id,
            [
                'user_id'        => $user_id,
                'plan_id'        => $plan_id,
                'status'         => $status,
                'start_date'     => $start,
                'end_date'       => $end,
                'internal_notes' => $notes,
            ]
        );

        return $subscription_id;
    }

    private function normalize_datetime( string $date ): ?string {
        if ( '' === trim( $date ) ) {
            return null;
        }

        $timestamp = strtotime( $date );

        if ( false === $timestamp ) {
            return null;
        }

        return gmdate( 'Y-m-d H:i:s', $timestamp );
    }

    private function log_action( string $action_type, string $target_type, int $target_id, array $details ): void {
        $now = current_time( 'mysql' );

        $this->logs->insert(
            [
                'admin_user_id' => get_current_user_id(),
                'action_type'   => $action_type,
                'target_type'   => $target_type,
                'target_id'     => $target_id,
                'details'       => $details,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]
        );
    }
}
