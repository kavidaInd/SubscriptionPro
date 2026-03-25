<?php
/**
 * Usage metering AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\usage_metering\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\usage_metering\db\UsageLimitsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UsageMeteringAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_save_usage_limit' => [ 'handler' => [ $this, 'handle_save_usage_limit' ], 'cap' => 'manage_options' ],
            ]
        );
    }

    public function handle_save_usage_limit(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'usage_metering', __( 'Usage Metering', 'subscriptionpro' ), __( 'save usage limits', 'subscriptionpro' ) );

        $limit_id = isset( $_POST['usage_limit_id'] ) ? absint( wp_unslash( (string) $_POST['usage_limit_id'] ) ) : 0;
        $data     = [
            'plan_id'            => isset( $_POST['plan_id'] ) ? absint( wp_unslash( (string) $_POST['plan_id'] ) ) : 0,
            'metric_key'         => isset( $_POST['metric_key'] ) ? sanitize_key( wp_unslash( (string) $_POST['metric_key'] ) ) : '',
            'included_quantity'  => isset( $_POST['included_quantity'] ) ? (int) wp_unslash( (string) $_POST['included_quantity'] ) : 0,
            'overage_unit_price' => isset( $_POST['overage_unit_price'] ) ? (float) wp_unslash( (string) $_POST['overage_unit_price'] ) : 0,
            'hard_limit'         => isset( $_POST['hard_limit'] ) ? (int) wp_unslash( (string) $_POST['hard_limit'] ) : 0,
            'soft_limit'         => isset( $_POST['soft_limit'] ) ? (int) wp_unslash( (string) $_POST['soft_limit'] ) : 0,
            'reset_interval'     => isset( $_POST['reset_interval'] ) ? sanitize_key( wp_unslash( (string) $_POST['reset_interval'] ) ) : 'billing_period',
            'updated_at'         => current_time( 'mysql' ),
        ];

        $table = new UsageLimitsTable();

        if ( $limit_id > 0 ) {
            $table->update( $limit_id, $data );
        } else {
            $data['created_at'] = current_time( 'mysql' );
            $limit_id           = (int) $table->insert( $data );
        }

        $this->send_success(
            [
                'message'  => __( 'Usage limit saved.', 'subscriptionpro' ),
                'limit_id' => $limit_id,
                'redirect' => add_query_arg(
                    [
                        'page'           => 'subscriptionpro-dashboard',
                        'ug_page'        => 'usage-limits',
                        'usage_limit_id' => $limit_id,
                    ],
                    admin_url( 'admin.php' )
                ),
            ]
        );
    }
}
