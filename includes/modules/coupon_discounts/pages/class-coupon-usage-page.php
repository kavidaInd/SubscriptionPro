<?php
/**
 * Coupon usage page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\coupon_discounts\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\InvoicesTable;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\coupon_discounts\db\CouponUsageTable;
use SubscriptionPro\modules\coupon_discounts\db\CouponsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CouponUsagePage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $usage_table    = new CouponUsageTable();
        $coupons_table  = new CouponsTable();
        $invoices_table = new InvoicesTable();
        $usage_rows     = $usage_table->find_where( [], 500, 0 );
        $rows           = [];
        $total_uses     = count( $usage_rows );
        $total_discount = 0.0;
        $coupon_counts  = [];

        foreach ( $usage_rows as $usage ) {
            $coupon_id      = (int) $usage['coupon_id'];
            $invoice_id     = (int) $usage['invoice_id'];
            $subscription_id= (int) $usage['subscription_id'];
            $user_id        = (int) $usage['user_id'];
            $coupon         = $coupons_table->find( $coupon_id );
            $invoice        = $invoice_id > 0 ? $invoices_table->find( $invoice_id ) : null;
            $user           = $user_id > 0 ? get_userdata( $user_id ) : false;
            $discount       = (float) ( $usage['discount_amount'] ?? 0 );
            $coupon_code    = (string) ( $coupon['code'] ?? '#' . $coupon_id );

            $total_discount += $discount;
            $coupon_counts[ $coupon_code ] = (int) ( $coupon_counts[ $coupon_code ] ?? 0 ) + 1;

            $rows[] = [
                'coupon'       => [
                    'content' => esc_html( $coupon_code ),
                    'meta'    => esc_html( ucfirst( str_replace( '_', ' ', (string) ( $coupon['coupon_type'] ?? 'unknown' ) ) ) ),
                ],
                'customer'     => [
                    'content' => esc_html( $user instanceof \WP_User ? (string) $user->display_name : __( 'Unknown user', 'subscriptionpro' ) ),
                    'meta'    => esc_html( $user instanceof \WP_User ? (string) $user->user_email : '' ),
                ],
                'subscription' => esc_html( '#' . $subscription_id ),
                'invoice'      => esc_html( (string) ( $invoice['invoice_number'] ?? '#' . $invoice_id ) ),
                'discount'     => esc_html( '$' . number_format_i18n( $discount, 2 ) ),
                'used_at'      => esc_html( (string) ( $usage['created_at'] ?? '' ) ),
                'actions'      => $this->row_actions(
                    [
                        $this->create_url_button(
                            __( 'View Coupon', 'subscriptionpro' ),
                            $this->get_page_url( 'coupons-dashboard', [ 'coupon_id' => $coupon_id ] ),
                            'secondary',
                            'fa-solid fa-eye'
                        ),
                    ]
                ),
            ];
        }

        arsort( $coupon_counts );
        $top_code = (string) key( $coupon_counts );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-coupon-usage',
            'page_slug' => 'coupon-usage',
            'class'     => 'subscriptionpro-coupon-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Coupon Usage', 'subscriptionpro' ),
                'subtitle' => __( 'Review every applied coupon, track redeemed value, and jump back into the editor when a discount needs to be tuned.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-chart-line',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Coupons', 'subscriptionpro' ), $this->get_page_url( 'coupons-dashboard' ), 'secondary', 'fa-solid fa-arrow-left' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Redemption Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-gauge-high',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'stat-card',
                                        'title' => __( 'Total Uses', 'subscriptionpro' ),
                                        'value' => (string) $total_uses,
                                        'icon'  => 'fa-solid fa-ticket',
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'stat-card',
                                        'title' => __( 'Discount Given', 'subscriptionpro' ),
                                        'value' => '$' . number_format_i18n( $total_discount, 2 ),
                                        'icon'  => 'fa-solid fa-sack-dollar',
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'stat-card',
                                        'title' => __( 'Top Coupon', 'subscriptionpro' ),
                                        'value' => '' !== $top_code ? $top_code : __( 'No redemptions yet', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-ranking-star',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Usage Ledger', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-table-list',
                    'data'  => [
                        [
                            'type'       => 'data-table',
                            'id'         => 'subscriptionpro-coupon-usage-table',
                            'columns'    => [
                                'coupon'       => [ 'title' => __( 'Coupon', 'subscriptionpro' ) ],
                                'customer'     => [ 'title' => __( 'Customer', 'subscriptionpro' ) ],
                                'subscription' => [ 'title' => __( 'Subscription', 'subscriptionpro' ) ],
                                'invoice'      => [ 'title' => __( 'Invoice', 'subscriptionpro' ) ],
                                'discount'     => [ 'title' => __( 'Discount', 'subscriptionpro' ) ],
                                'used_at'      => [ 'title' => __( 'Used At', 'subscriptionpro' ) ],
                                'actions'      => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                            ],
                            'data'       => $rows,
                            'searchable' => false,
                            'pagination' => [ 'enabled' => false ],
                            'empty_state'=> [ 'title' => __( 'Coupons have not been redeemed yet.', 'subscriptionpro' ) ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
