<?php
/**
 * Coupons admin page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\coupon_discounts\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\coupon_discounts\db\CouponsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CouponsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $coupons_table       = new CouponsTable();
        $plans_table         = new PlansTable();
        $coupons             = $coupons_table->find_where( [], 200, 0 );
        $plans               = $plans_table->find_where( [ 'is_active' => 1 ], 200, 0 );
        $selected_coupon_id  = isset( $_GET['coupon_id'] ) ? absint( wp_unslash( (string) $_GET['coupon_id'] ) ) : 0;
        $selected_coupon     = $selected_coupon_id > 0 ? $coupons_table->find( $selected_coupon_id ) : null;

        if ( ! $selected_coupon ) {
            $selected_coupon = [
                'id'             => 0,
                'code'           => '',
                'name'           => '',
                'description'    => '',
                'coupon_type'    => 'percentage',
                'discount_value' => 0,
                'minimum_amount' => 0,
                'usage_limit'    => 0,
                'user_limit'     => 0,
                'starts_at'      => '',
                'expires_at'     => '',
                'is_active'      => true,
                'plan_ids'       => [],
                'metadata'       => [
                    'free_trial_days'  => 0,
                    'free_months'      => 0,
                    'setup_fee_waiver' => false,
                    'first_purchase_only' => false,
                    'allow_stacking'      => false,
                ],
            ];
        }

        $plan_options = [];
        foreach ( $plans as $plan ) {
            $plan_options[] = [
                'value' => (string) (int) $plan['id'],
                'label' => (string) $plan['name'],
            ];
        }

        $rows = [];
        foreach ( $coupons as $coupon ) {
            $rows[] = [
                'code'        => esc_html( (string) $coupon['code'] ),
                'type'        => esc_html( ucfirst( str_replace( '_', ' ', (string) $coupon['coupon_type'] ) ) ),
                'value'       => esc_html( (string) $coupon['discount_value'] ),
                'usage'       => esc_html( (string) (int) $coupon['usage_count'] . '/' . ( (int) ( $coupon['usage_limit'] ?? 0 ) > 0 ? (int) $coupon['usage_limit'] : __( 'Unlimited', 'subscriptionpro' ) ) ),
                'status'      => [
                    'content' => ! empty( $coupon['is_active'] ) ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ),
                    'class'   => ! empty( $coupon['is_active'] ) ? 'success' : 'warning',
                ],
                'actions'     => $this->build_coupon_actions( (int) $coupon['id'], ! empty( $coupon['is_active'] ) ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-coupons-dashboard',
            'page_slug' => 'coupons-dashboard',
            'class'     => 'subscriptionpro-coupon-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Coupons', 'subscriptionpro' ),
                'subtitle' => __( 'Create promotional codes, configure value and plan restrictions, and track how each coupon is performing inside your billing flow.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-ticket',
                'actions'  => [
                    $this->create_url_button( __( 'Usage Log', 'subscriptionpro' ), $this->get_page_url( 'coupon-usage' ), 'secondary', 'fa-solid fa-chart-line' ),
                ],
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'editor' => [
                            'title' => __( 'Coupon Editor', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-pen-to-square',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Coupon Configuration', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-sliders',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Discount Rules', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-tag',
                                            'data'  => [
                                                [ 'type' => 'html', 'content' => '<input type="hidden" name="coupon_id" value="' . esc_attr( (string) (int) $selected_coupon['id'] ) . '">' ],
                                                [ 'type' => 'text', 'name' => 'code', 'label' => __( 'Coupon Code', 'subscriptionpro' ), 'value' => (string) $selected_coupon['code'], 'required' => true ],
                                                [ 'type' => 'text', 'name' => 'name', 'label' => __( 'Internal Name', 'subscriptionpro' ), 'value' => (string) $selected_coupon['name'] ],
                                                [ 'type' => 'textarea', 'name' => 'description', 'label' => __( 'Description', 'subscriptionpro' ), 'value' => (string) $selected_coupon['description'], 'rows' => 3 ],
                                                [ 'type' => 'radio', 'name' => 'coupon_type', 'label' => __( 'Coupon Type', 'subscriptionpro' ), 'value' => (string) $selected_coupon['coupon_type'], 'inline' => true, 'options' => [ [ 'value' => 'percentage', 'label' => __( 'Percentage', 'subscriptionpro' ) ], [ 'value' => 'flat_amount', 'label' => __( 'Flat Amount', 'subscriptionpro' ) ], [ 'value' => 'free_trial_extension', 'label' => __( 'Free Trial Extension', 'subscriptionpro' ) ], [ 'value' => 'free_months', 'label' => __( 'Free Months', 'subscriptionpro' ) ], [ 'value' => 'setup_fee_waiver', 'label' => __( 'Setup Fee Waiver', 'subscriptionpro' ) ] ] ],
                                                [ 'type' => 'number', 'name' => 'discount_value', 'label' => __( 'Discount Value', 'subscriptionpro' ), 'value' => (float) $selected_coupon['discount_value'], 'min' => 0, 'step' => 0.01 ],
                                                [ 'type' => 'number', 'name' => 'minimum_amount', 'label' => __( 'Minimum Amount', 'subscriptionpro' ), 'value' => (float) $selected_coupon['minimum_amount'], 'min' => 0, 'step' => 0.01 ],
                                                [ 'type' => 'number', 'name' => 'usage_limit', 'label' => __( 'Global Usage Limit', 'subscriptionpro' ), 'value' => (int) $selected_coupon['usage_limit'], 'min' => 0, 'step' => 1 ],
                                                [ 'type' => 'number', 'name' => 'user_limit', 'label' => __( 'Per User Limit', 'subscriptionpro' ), 'value' => (int) $selected_coupon['user_limit'], 'min' => 0, 'step' => 1 ],
                                                [ 'type' => 'text', 'name' => 'starts_at', 'label' => __( 'Starts At', 'subscriptionpro' ), 'value' => (string) $selected_coupon['starts_at'], 'description' => __( 'Use MySQL datetime format: YYYY-MM-DD HH:MM:SS', 'subscriptionpro' ) ],
                                                [ 'type' => 'text', 'name' => 'expires_at', 'label' => __( 'Expires At', 'subscriptionpro' ), 'value' => (string) $selected_coupon['expires_at'], 'description' => __( 'Leave blank for no expiry.', 'subscriptionpro' ) ],
                                                [ 'type' => 'select', 'name' => 'plan_ids', 'label' => __( 'Applicable Plans', 'subscriptionpro' ), 'value' => array_map( 'strval', (array) ( $selected_coupon['plan_ids'] ?? [] ) ), 'options' => $plan_options, 'multiple' => true, 'size' => max( 4, min( 8, count( $plan_options ) ) ) ],
                                                [ 'type' => 'number', 'name' => 'free_trial_days', 'label' => __( 'Free Trial Days', 'subscriptionpro' ), 'value' => (int) ( $selected_coupon['metadata']['free_trial_days'] ?? 0 ), 'min' => 0, 'step' => 1 ],
                                                [ 'type' => 'number', 'name' => 'free_months', 'label' => __( 'Free Months', 'subscriptionpro' ), 'value' => (int) ( $selected_coupon['metadata']['free_months'] ?? 0 ), 'min' => 0, 'step' => 1 ],
                                                [ 'type' => 'toggle', 'name' => 'setup_fee_waiver', 'label' => __( 'Setup Fee Waiver', 'subscriptionpro' ), 'value' => ! empty( $selected_coupon['metadata']['setup_fee_waiver'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'first_purchase_only', 'label' => __( 'First Purchase Only', 'subscriptionpro' ), 'value' => ! empty( $selected_coupon['metadata']['first_purchase_only'] ), 'description' => __( 'Only allow this coupon when the customer has no previous paid invoices.', 'subscriptionpro' ) ],
                                                [ 'type' => 'toggle', 'name' => 'allow_stacking', 'label' => __( 'Allow Stacking', 'subscriptionpro' ), 'value' => ! empty( $selected_coupon['metadata']['allow_stacking'] ), 'description' => __( 'Allow this coupon to be combined with an existing subscription-level discount.', 'subscriptionpro' ) ],
                                                [ 'type' => 'toggle', 'name' => 'is_active', 'label' => __( 'Coupon Active', 'subscriptionpro' ), 'value' => ! empty( $selected_coupon['is_active'] ) ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'registry' => [
                            'title' => __( 'Coupon Registry', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'All Coupons', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-ticket',
                                    'data'  => [
                                        [
                                            'type'       => 'data-table',
                                            'id'         => 'subscriptionpro-coupons-table',
                                            'columns'    => [
                                                'code'    => [ 'title' => __( 'Code', 'subscriptionpro' ) ],
                                                'type'    => [ 'title' => __( 'Type', 'subscriptionpro' ) ],
                                                'value'   => [ 'title' => __( 'Value', 'subscriptionpro' ) ],
                                                'usage'   => [ 'title' => __( 'Usage', 'subscriptionpro' ) ],
                                                'status'  => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'actions' => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $rows,
                                            'searchable' => false,
                                            'pagination' => [ 'enabled' => false ],
                                            'empty_state'=> [ 'title' => __( 'No coupons have been created yet.', 'subscriptionpro' ) ],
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
                'id'     => 'subscriptionpro-coupon-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_coupon',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Coupon', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }

    private function build_coupon_actions( int $coupon_id, bool $is_active ): array {
        $toggle_label = $is_active ? __( 'Deactivate', 'subscriptionpro' ) : __( 'Activate', 'subscriptionpro' );

        return $this->row_actions(
            [
                $this->create_url_button(
                    __( 'Edit', 'subscriptionpro' ),
                    $this->get_page_url( 'coupons-dashboard', [ 'coupon_id' => $coupon_id ] ),
                    'secondary',
                    'fa-solid fa-pen-to-square'
                ),
                $this->create_ajax_button(
                    $toggle_label,
                    'subscriptionpro_toggle_coupon',
                    [ 'coupon_id' => $coupon_id ],
                    'secondary',
                    'fa-solid fa-toggle-on'
                ),
            ]
        );
    }
}
