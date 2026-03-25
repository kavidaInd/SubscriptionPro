<?php
/**
 * Coupon discounts module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\coupon_discounts;

use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\coupon_discounts\ajax\CouponAjax;
use SubscriptionPro\modules\coupon_discounts\pages\CouponUsagePage;
use SubscriptionPro\modules\coupon_discounts\pages\CouponsPage;
use SubscriptionPro\modules\coupon_discounts\schema\CouponDiscountsSchema;
use SubscriptionPro\modules\core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CouponDiscountsModule extends AbstractModule {

    private ?CouponValidator $validator = null;

    private ?CouponApplicator $applicator = null;

    private ?CouponsPage $coupons_page = null;

    private ?CouponUsagePage $usage_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'coupon_', 'coupon' );
    }

    public function get_id(): string {
        return 'coupon_discounts';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new CouponDiscountsSchema() );
        }

        add_filter( 'subscriptionpro/billing/pre_invoice_create', [ $this, 'apply_coupon_to_invoice' ], 10, 4 );
        add_filter( 'subscriptionpro/billing/checkout_calculate_total', [ $this, 'adjust_checkout_total' ], 10, 4 );
        add_action( BillingCoreModule::HOOK_INVOICE_PAID, [ $this, 'finalize_coupon_usage' ], 20, 3 );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 140, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );

        ( new CouponAjax( $this->plugin ) )->register();
    }

    public function apply_coupon_to_invoice( array $invoice_data, array $subscription, array $payment_data, array $items ): array {
        $coupon_context = $this->resolve_coupon_context( $subscription, $payment_data );

        if ( empty( $coupon_context['coupon'] ) ) {
            return $invoice_data;
        }

        $coupon = $coupon_context['coupon'];

        $invoice_data['discount_amount'] = (float) ( $invoice_data['discount_amount'] ?? 0 ) + (float) ( $coupon_context['discount_amount'] ?? 0 );
        $invoice_data['total']           = max(
            0,
            (float) ( $invoice_data['subtotal'] ?? 0 )
            + (float) ( $invoice_data['tax_amount'] ?? 0 )
            - (float) $invoice_data['discount_amount']
        );

        $metadata = is_array( $invoice_data['metadata'] ?? null ) ? $invoice_data['metadata'] : [];
        $metadata['coupon_id']       = (int) $coupon['id'];
        $metadata['coupon_code']     = (string) $coupon['code'];
        $metadata['coupon_type']     = (string) $coupon['coupon_type'];
        $metadata['coupon_discount'] = (float) ( $coupon_context['discount_amount'] ?? 0 );
        $metadata['coupon_items']    = $items;

        $invoice_data['metadata'] = $metadata;

        return $invoice_data;
    }

    public function adjust_checkout_total( array $totals, array $subscription, array $payment_data, ?array $plan ): array {
        unset( $plan );

        $coupon_context = $this->resolve_coupon_context( $subscription, $payment_data, (float) ( $totals['subtotal'] ?? 0 ) );

        if ( empty( $coupon_context['coupon'] ) ) {
            return $totals;
        }

        $totals['discount_amount'] = (float) ( $totals['discount_amount'] ?? 0 ) + (float) ( $coupon_context['discount_amount'] ?? 0 );
        $totals['total']           = max(
            0,
            (float) ( $totals['subtotal'] ?? 0 )
            + (float) ( $totals['tax_amount'] ?? 0 )
            - (float) ( $totals['discount_amount'] ?? 0 )
            - (float) ( $totals['pending_credit'] ?? 0 )
        );

        return $totals;
    }

    public function finalize_coupon_usage( int $invoice_id, array $invoice, array $subscription ): void {
        unset( $subscription );

        $metadata  = is_array( $invoice['metadata'] ?? null ) ? $invoice['metadata'] : [];
        $coupon_id = isset( $metadata['coupon_id'] ) ? (int) $metadata['coupon_id'] : 0;

        if ( $coupon_id <= 0 ) {
            return;
        }

        $this->get_applicator()->apply_to_invoice( $invoice_id, $coupon_id );
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'coupons-dashboard',
                'page_title'      => __( 'Coupons', 'subscriptionpro' ),
                'menu_title'      => __( 'Coupons', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->coupons_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 140,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-ticket',
            ],
            [
                'id'              => 'coupon-usage',
                'page_title'      => __( 'Coupon Usage', 'subscriptionpro' ),
                'menu_title'      => __( 'Usage', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->usage_page(), 'get_scheme' ],
                'parent_id'       => 'coupons-dashboard',
                'priority'        => 141,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-chart-line',
            ],
        ];

        foreach ( $pages as $page ) {
            $admin->register_page( $page );
        }
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'coupons-dashboard', 'coupon-usage' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-coupon-admin',
            $module_url . 'assets/css/coupon-admin.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-coupon-admin',
            $module_url . 'assets/js/coupon-admin.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-coupon-admin',
            'subscriptionproCouponAdmin',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
            ]
        );
    }

    public function get_validator(): CouponValidator {
        if ( null === $this->validator ) {
            $this->validator = new CouponValidator( $this->plugin );
        }

        return $this->validator;
    }

    public function get_applicator(): CouponApplicator {
        if ( null === $this->applicator ) {
            $this->applicator = new CouponApplicator( $this->plugin );
        }

        return $this->applicator;
    }

    private function coupons_page(): CouponsPage {
        if ( null === $this->coupons_page ) {
            $this->coupons_page = new CouponsPage( $this->plugin );
        }

        return $this->coupons_page;
    }

    private function usage_page(): CouponUsagePage {
        if ( null === $this->usage_page ) {
            $this->usage_page = new CouponUsagePage( $this->plugin );
        }

        return $this->usage_page;
    }

    private function resolve_coupon_context( array $subscription, array $payment_data, float $amount = 0.0 ): array {
        $metadata    = is_array( $subscription['metadata'] ?? null ) ? $subscription['metadata'] : [];
        $coupon_code = isset( $payment_data['coupon_code'] ) ? (string) $payment_data['coupon_code'] : (string) ( $metadata['pending_coupon_code'] ?? '' );
        $coupon_id   = isset( $payment_data['coupon_id'] ) ? (int) $payment_data['coupon_id'] : (int) ( $metadata['pending_coupon_id'] ?? 0 );

        if ( $coupon_id > 0 && '' === $coupon_code ) {
            $coupon = $this->get_validator()->get_coupon_by_id( $coupon_id );
            $coupon_code = $coupon ? (string) $coupon['code'] : '';
        }

        if ( '' === $coupon_code ) {
            return [];
        }

        $amount = $amount > 0 ? $amount : (float) ( $payment_data['amount'] ?? $subscription['amount'] ?? 0 );

        return $this->get_validator()->validate(
            $coupon_code,
            (int) ( $subscription['user_id'] ?? 0 ),
            (int) ( $subscription['plan_id'] ?? 0 ),
            $amount,
            [
                'existing_discount_id' => (int) ( $subscription['discount_id'] ?? 0 ),
                'existing_coupon_id'   => $coupon_id,
            ]
        );
    }
}
