<?php
/**
 * Coupon AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\coupon_discounts\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\coupon_discounts\db\CouponsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CouponAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_save_coupon'   => [ 'handler' => [ $this, 'handle_save_coupon' ], 'cap' => 'manage_options' ],
                'subscriptionpro_toggle_coupon' => [ 'handler' => [ $this, 'handle_toggle_coupon' ], 'cap' => 'manage_options' ],
            ]
        );

        $this->add_public_action( 'subscriptionpro_validate_coupon', [ $this, 'handle_validate_coupon' ] );
    }

    public function handle_save_coupon(): void {
        $this->verify_cap( 'manage_options' );

        $table     = new CouponsTable();
        $coupon_id = isset( $_POST['coupon_id'] ) ? absint( wp_unslash( (string) $_POST['coupon_id'] ) ) : 0;
        $plan_ids  = isset( $_POST['plan_ids'] ) ? wp_unslash( $_POST['plan_ids'] ) : [];

        if ( is_string( $plan_ids ) ) {
            $plan_ids = preg_split( '/[\s,]+/', $plan_ids );
        }

        $data = [
            'code'           => isset( $_POST['code'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_POST['code'] ) ) ) : '',
            'name'           => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '',
            'description'    => isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( (string) $_POST['description'] ) ) : '',
            'coupon_type'    => isset( $_POST['coupon_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['coupon_type'] ) ) : 'percentage',
            'discount_value' => isset( $_POST['discount_value'] ) ? (float) wp_unslash( (string) $_POST['discount_value'] ) : 0,
            'minimum_amount' => isset( $_POST['minimum_amount'] ) ? (float) wp_unslash( (string) $_POST['minimum_amount'] ) : 0,
            'usage_limit'    => isset( $_POST['usage_limit'] ) ? absint( wp_unslash( (string) $_POST['usage_limit'] ) ) : 0,
            'user_limit'     => isset( $_POST['user_limit'] ) ? absint( wp_unslash( (string) $_POST['user_limit'] ) ) : 0,
            'starts_at'      => isset( $_POST['starts_at'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['starts_at'] ) ) : '',
            'expires_at'     => isset( $_POST['expires_at'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['expires_at'] ) ) : '',
            'is_active'      => ! empty( $_POST['is_active'] ),
            'plan_ids'       => array_values( array_filter( array_map( 'absint', (array) $plan_ids ) ) ),
            'metadata'       => [
                'free_trial_days' => isset( $_POST['free_trial_days'] ) ? absint( wp_unslash( (string) $_POST['free_trial_days'] ) ) : 0,
                'free_months'     => isset( $_POST['free_months'] ) ? absint( wp_unslash( (string) $_POST['free_months'] ) ) : 0,
                'setup_fee_waiver'=> ! empty( $_POST['setup_fee_waiver'] ),
                'first_purchase_only' => ! empty( $_POST['first_purchase_only'] ),
                'allow_stacking'      => ! empty( $_POST['allow_stacking'] ),
            ],
            'updated_at'     => current_time( 'mysql' ),
        ];

        if ( $coupon_id > 0 ) {
            $table->update( $coupon_id, $data );
        } else {
            $data['created_at'] = current_time( 'mysql' );
            $coupon_id          = (int) $table->insert( $data );
        }

        $this->send_success(
            [
                'message'   => __( 'Coupon saved.', 'subscriptionpro' ),
                'coupon_id' => $coupon_id,
                'redirect'  => add_query_arg(
                    [
                        'page'      => 'subscriptionpro-dashboard',
                        'ug_page'   => 'coupons-dashboard',
                        'coupon_id' => $coupon_id,
                    ],
                    admin_url( 'admin.php' )
                ),
            ]
        );
    }

    public function handle_toggle_coupon(): void {
        $this->verify_cap( 'manage_options' );

        $table     = new CouponsTable();
        $coupon_id = isset( $_POST['coupon_id'] ) ? absint( wp_unslash( (string) $_POST['coupon_id'] ) ) : 0;
        $coupon    = $table->find( $coupon_id );

        if ( ! $coupon ) {
            $this->send_error( __( 'Coupon not found.', 'subscriptionpro' ), 404, 'coupon_not_found' );
        }

        $active = empty( $coupon['is_active'] ) ? 1 : 0;

        $table->update(
            $coupon_id,
            [
                'is_active'  => $active,
                'updated_at' => current_time( 'mysql' ),
            ]
        );

        $this->send_success(
            [
                'message' => __( 'Coupon status updated.', 'subscriptionpro' ),
                'active'  => (bool) $active,
                'reload'  => 150,
            ]
        );
    }

    public function handle_validate_coupon(): void {
        $this->verify_nonce_only();

        $code    = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['code'] ) ) : '';
        $user_id = get_current_user_id();
        $plan_id = isset( $_POST['plan_id'] ) ? absint( wp_unslash( (string) $_POST['plan_id'] ) ) : 0;
        $amount  = isset( $_POST['amount'] ) ? (float) wp_unslash( (string) $_POST['amount'] ) : 0;
        $result  = $this->plugin->modules->get( 'coupon_discounts' )->get_validator()->validate( $code, $user_id, $plan_id, $amount );

        if ( empty( $result['valid'] ) ) {
            $this->send_error(
                $this->map_error_code_to_message( (string) ( $result['error_code'] ?? 'not_found' ) ),
                400,
                (string) ( $result['error_code'] ?? 'not_found' )
            );
        }

        $coupon = is_array( $result['coupon'] ?? null ) ? $result['coupon'] : [];

        $this->send_success(
            [
                'message'         => __( 'Coupon applied successfully.', 'subscriptionpro' ),
                'coupon'          => [
                    'id'            => (int) ( $coupon['id'] ?? 0 ),
                    'code'          => (string) ( $coupon['code'] ?? '' ),
                    'coupon_type'   => (string) ( $coupon['coupon_type'] ?? '' ),
                    'discount_value'=> (float) ( $coupon['discount_value'] ?? 0 ),
                ],
                'discount_amount' => (float) ( $result['discount_amount'] ?? 0 ),
            ]
        );
    }

    private function map_error_code_to_message( string $error_code ): string {
        return match ( $error_code ) {
            'inactive'             => __( 'This coupon is not active right now.', 'subscriptionpro' ),
            'expired'              => __( 'This coupon has expired.', 'subscriptionpro' ),
            'usage_limit_reached'  => __( 'This coupon has already reached its total usage limit.', 'subscriptionpro' ),
            'user_limit_reached'   => __( 'You have already used this coupon the maximum number of times.', 'subscriptionpro' ),
            'plan_not_applicable'  => __( 'This coupon is not available for the selected plan.', 'subscriptionpro' ),
            'below_minimum_amount' => __( 'Your order total is below the minimum amount required for this coupon.', 'subscriptionpro' ),
            'first_purchase_only'  => __( 'This coupon is only available on a customer’s first paid purchase.', 'subscriptionpro' ),
            'stacking_not_allowed' => __( 'This coupon cannot be combined with an existing subscription discount.', 'subscriptionpro' ),
            default                => __( 'Coupon could not be validated.', 'subscriptionpro' ),
        };
    }
}
