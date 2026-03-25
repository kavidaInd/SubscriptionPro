<?php
/**
 * Unified payment gateways module.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\payment_gateways;

use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\dashboard\DashboardRegistry;
use SubscriptionPro\modules\gateway_adyen\AdyenGatewayModule;
use SubscriptionPro\modules\gateway_alipay\AlipayGatewayModule;
use SubscriptionPro\modules\gateway_manual\ManualGatewayModule;
use SubscriptionPro\modules\gateway_mollie\MollieGatewayModule;
use SubscriptionPro\modules\gateway_paddle\PaddleGatewayModule;
use SubscriptionPro\modules\gateway_paypal\PayPalGatewayModule;
use SubscriptionPro\modules\gateway_razorpay\RazorpayGatewayModule;
use SubscriptionPro\modules\gateway_square\SquareGatewayModule;
use SubscriptionPro\modules\gateway_stripe\StripeGatewayModule;
use SubscriptionPro\modules\payment_gateways\ajax\PaymentGatewaysAjax;
use SubscriptionPro\modules\payment_gateways\pages\PaymentGatewaysPage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaymentGatewaysModule extends AbstractModule {

    private ?PaymentGatewaysPage $page = null;

    /** @var array<string, AbstractModule> */
    private array $providers = [];

    public function get_id(): string {
        return 'payment_gateways';
    }

    public function boot(): void {
        $this->register_provider_autoloader();
        $this->boot_provider_modules();

        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 29, 1 );
        add_action( 'subscriptionpro_dashboard_module_contribute_payment_gateways', [ $this, 'contribute_to_dashboard' ], 10, 3 );

        ( new PaymentGatewaysAjax( $this->plugin ) )->register();
    }

    public function register_admin_pages( $admin ): void {
        $admin->register_page(
            [
                'id'              => 'payment-gateways',
                'page_title'      => __( 'Payment Gateways', 'subscriptionpro' ),
                'menu_title'      => __( 'Payment Gateways', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 29,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-credit-card',
            ]
        );
    }

    public function contribute_to_dashboard( array $module, DashboardRegistry $registry, $context ): void {
        unset( $module, $context );

        $billing = $this->plugin->settings->get_module_settings( 'billing' );
        $enabled = 0;

        foreach ( $this->get_billing_gateway_toggle_keys() as $key ) {
            if ( ! empty( $billing[ $key ] ) ) {
                ++$enabled;
            }
        }

        $registry->add_stat_card(
            [
                'id'    => 'payment_gateways_active',
                'title' => __( 'Active Gateways', 'subscriptionpro' ),
                'value' => $enabled,
                'icon'  => 'fa-solid fa-credit-card',
                'class' => 'info',
                'span'  => 3,
            ]
        );

        $registry->add_quick_tile(
            [
                'title'   => __( 'Payment Gateways', 'subscriptionpro' ),
                'icon'    => 'fa-solid fa-credit-card',
                'content' => __( 'Manage all gateway enablement, credentials, checkout readiness, and offline payment instructions in one place.', 'subscriptionpro' ),
                'footer'  => [
                    'url'   => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=payment-gateways' ),
                    'label' => __( 'Open Gateways', 'subscriptionpro' ),
                ],
                'priority' => 18,
            ]
        );
    }

    public function get_provider( string $id ): ?AbstractModule {
        return $this->providers[ $id ] ?? null;
    }

    /**
     * @return string[]
     */
    public function get_billing_gateway_toggle_keys(): array {
        return [
            'billing_gateway_stripe_enabled',
            'billing_gateway_paypal_enabled',
            'billing_gateway_paddle_enabled',
            'billing_gateway_razorpay_enabled',
            'billing_gateway_mollie_enabled',
            'billing_gateway_manual_enabled',
            'billing_gateway_adyen_enabled',
            'billing_gateway_alipay_enabled',
            'billing_gateway_square_enabled',
        ];
    }

    private function page(): PaymentGatewaysPage {
        if ( null === $this->page ) {
            $this->page = new PaymentGatewaysPage( $this->plugin );
        }

        return $this->page;
    }

    private function register_provider_autoloader(): void {
        spl_autoload_register(
            static function ( string $class ): void {
                $prefix = 'SubscriptionPro\\modules\\gateway_';

                if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
                    return;
                }

                $relative = substr( $class, strlen( 'SubscriptionPro\\modules\\' ) );
                $parts    = explode( '\\', $relative );
                $provider = array_shift( $parts );

                if ( ! is_string( $provider ) || '' === $provider ) {
                    return;
                }

                $class_name = array_pop( $parts );
                if ( ! is_string( $class_name ) || '' === $class_name ) {
                    return;
                }

                $base_dir   = __DIR__ . '/providers/' . strtolower( $provider ) . '/';
                $sub_dir    = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
                $kebab      = strtolower( preg_replace( '/(?<!^)[A-Z]/', '-$0', $class_name ) );
                $candidates = [
                    $base_dir . $sub_dir . 'class-' . $kebab . '.php',
                    $base_dir . $sub_dir . 'interface-' . $kebab . '.php',
                    $base_dir . $sub_dir . 'trait-' . $kebab . '.php',
                    $base_dir . $sub_dir . 'abstract-' . $kebab . '.php',
                ];

                foreach ( $candidates as $file ) {
                    if ( file_exists( $file ) ) {
                        require_once $file;
                        return;
                    }
                }
            },
            true,
            true
        );
    }

    private function boot_provider_modules(): void {
        $providers = [
            'gateway_stripe'   => StripeGatewayModule::class,
            'gateway_paypal'   => PayPalGatewayModule::class,
            'gateway_paddle'   => PaddleGatewayModule::class,
            'gateway_razorpay' => RazorpayGatewayModule::class,
            'gateway_mollie'   => MollieGatewayModule::class,
            'gateway_manual'   => ManualGatewayModule::class,
            'gateway_adyen'    => AdyenGatewayModule::class,
            'gateway_alipay'   => AlipayGatewayModule::class,
            'gateway_square'   => SquareGatewayModule::class,
        ];

        foreach ( $providers as $id => $class ) {
            if ( ! class_exists( $class ) ) {
                continue;
            }

            $instance = new $class( $this->plugin );

            if ( $instance instanceof AbstractModule && $instance->is_enabled() ) {
                $instance->boot();
                $this->providers[ $id ] = $instance;
            }
        }
    }
}
