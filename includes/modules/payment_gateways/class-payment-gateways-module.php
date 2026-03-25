<?php
/**
 * Unified payment gateways module.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\payment_gateways;

use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\dashboard\DashboardRegistry;
use SubscriptionPro\modules\gateway_amazon_pay\AmazonPayGatewayModule;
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
use SubscriptionPro\support\LicenseInfo;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaymentGatewaysModule extends AbstractModule {

    private const LICENSE_RANKS = [
        'free'   => 0,
        'pro'    => 1,
        'agency' => 2,
    ];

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
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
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
            if ( ! empty( $billing[ $key ] ) && $this->is_toggle_allowed( $key ) ) {
                ++$enabled;
            }
        }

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

        $registry->add_status_item(
            [
                'id'       => 'payment-gateways-status',
                'text'     => __( 'Payment Gateways', 'subscriptionpro' ),
                'detail'   => sprintf(
                    /* translators: 1: enabled gateways */
                    _n( '%d gateway enabled', '%d gateways enabled', $enabled, 'subscriptionpro' ),
                    $enabled
                ),
                'icon'     => 'fa-solid fa-credit-card',
                'badge'    => [
                    'text'       => $enabled > 0 ? __( 'Ready', 'subscriptionpro' ) : __( 'Needs Setup', 'subscriptionpro' ),
                    'badge_type' => $enabled > 0 ? 'success' : 'warning',
                ],
                'priority' => 12,
            ]
        );
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || 'payment-gateways' !== $ug ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-payment-gateways-admin',
            $module_url . 'assets/css/payment-gateways-page.css',
            [ 'admin-base', 'admin-components', 'admin-utilities' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-payment-gateways-admin',
            $module_url . 'assets/js/payment-gateways-page.js',
            [],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
    }

    public function get_provider( string $id ): ?AbstractModule {
        return $this->providers[ $id ] ?? null;
    }

    /**
     * @return array<string,array<string,string>>
     */
    public function get_provider_definitions(): array {
        return [
            'gateway_stripe' => [
                'class'            => StripeGatewayModule::class,
                'toggle_key'       => 'billing_gateway_stripe_enabled',
                'license_required' => 'free',
            ],
            'gateway_paypal' => [
                'class'            => PayPalGatewayModule::class,
                'toggle_key'       => 'billing_gateway_paypal_enabled',
                'license_required' => 'free',
            ],
            'gateway_paddle' => [
                'class'            => PaddleGatewayModule::class,
                'toggle_key'       => 'billing_gateway_paddle_enabled',
                'license_required' => 'pro',
            ],
            'gateway_razorpay' => [
                'class'            => RazorpayGatewayModule::class,
                'toggle_key'       => 'billing_gateway_razorpay_enabled',
                'license_required' => 'pro',
            ],
            'gateway_mollie' => [
                'class'            => MollieGatewayModule::class,
                'toggle_key'       => 'billing_gateway_mollie_enabled',
                'license_required' => 'pro',
            ],
            'gateway_manual' => [
                'class'            => ManualGatewayModule::class,
                'toggle_key'       => 'billing_gateway_manual_enabled',
                'license_required' => 'pro',
            ],
            'gateway_adyen' => [
                'class'            => AdyenGatewayModule::class,
                'toggle_key'       => 'billing_gateway_adyen_enabled',
                'license_required' => 'pro',
            ],
            'gateway_alipay' => [
                'class'            => AlipayGatewayModule::class,
                'toggle_key'       => 'billing_gateway_alipay_enabled',
                'license_required' => 'pro',
            ],
            'gateway_amazon_pay' => [
                'class'            => AmazonPayGatewayModule::class,
                'toggle_key'       => 'billing_gateway_amazon_pay_enabled',
                'license_required' => 'pro',
            ],
            'gateway_square' => [
                'class'            => SquareGatewayModule::class,
                'toggle_key'       => 'billing_gateway_square_enabled',
                'license_required' => 'pro',
            ],
        ];
    }

    /**
     * @return string[]
     */
    public function get_billing_gateway_toggle_keys(): array {
        return array_values(
            array_map(
                static fn( array $definition ): string => $definition['toggle_key'],
                $this->get_provider_definitions()
            )
        );
    }

    public function get_provider_license_required( string $provider_id ): string {
        $definitions = $this->get_provider_definitions();
        return $definitions[ $provider_id ]['license_required'] ?? 'free';
    }

    public function is_provider_allowed( string $provider_id ): bool {
        $required = $this->normalize_license_tier( $this->get_provider_license_required( $provider_id ) );
        $current  = $this->normalize_license_tier( (string) ( $this->get_license_status()['plan'] ?? 'free' ) );

        return $this->license_rank( $current ) >= $this->license_rank( $required );
    }

    public function is_toggle_allowed( string $toggle_key ): bool {
        foreach ( $this->get_provider_definitions() as $provider_id => $definition ) {
            if ( $toggle_key === $definition['toggle_key'] ) {
                return $this->is_provider_allowed( $provider_id );
            }
        }

        return true;
    }

    public function get_license_status(): array {
        $license = $this->plugin->license instanceof LicenseInfo
            ? $this->plugin->license->force( true )
            : LicenseInfo::make()->force( true );

        return $license->getStatus();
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
        foreach ( $this->get_provider_definitions() as $id => $definition ) {
            if ( ! $this->is_provider_allowed( $id ) ) {
                continue;
            }

            $class = $definition['class'];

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

    private function normalize_license_tier( string $tier ): string {
        $tier = sanitize_key( strtolower( $tier ) );

        if ( isset( self::LICENSE_RANKS[ $tier ] ) ) {
            return $tier;
        }

        return 'free' === $tier ? 'free' : 'pro';
    }

    private function license_rank( string $tier ): int {
        return self::LICENSE_RANKS[ $tier ] ?? self::LICENSE_RANKS['pro'];
    }
}
