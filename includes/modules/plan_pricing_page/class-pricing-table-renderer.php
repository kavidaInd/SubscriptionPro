<?php
/**
 * Pricing table shortcode renderer.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\plan_pricing_page;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PricingTableRenderer {

    private Plugin $plugin;

    private PlansTable $plans;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
        $this->plans  = new PlansTable();
    }

    public function render_block( array $attributes = [] ): string {
        $atts = [
            'plans'     => isset( $attributes['plans'] ) && is_array( $attributes['plans'] ) ? implode( ',', array_map( 'sanitize_title', $attributes['plans'] ) ) : (string) ( $attributes['plansCsv'] ?? '' ),
            'billing'   => isset( $attributes['billing'] ) && is_array( $attributes['billing'] ) ? implode( ',', array_map( 'sanitize_key', $attributes['billing'] ) ) : (string) ( $attributes['billingCsv'] ?? '' ),
            'highlight' => (string) ( $attributes['highlight'] ?? '' ),
            'columns'   => isset( $attributes['columns'] ) ? (int) $attributes['columns'] : 3,
        ];

        return $this->render( $atts );
    }

    public function render( array $atts ): string {
        $this->enqueue_assets();

        $atts = shortcode_atts(
            [
                'plans'     => '',
                'billing'   => '',
                'highlight' => '',
                'columns'   => 3,
            ],
            $atts,
            'subscriptionpro_pricing_table'
        );

        $all_plans      = $this->plans->find_where( [ 'is_active' => 1 ], 500, 0 );
        $requested_slugs = $this->parse_slug_list( (string) $atts['plans'] );
        $requested_periods = $this->parse_periods( (string) $atts['billing'] );
        $columns        = max( 1, min( 4, (int) $atts['columns'] ) );
        $highlight      = sanitize_title( (string) $atts['highlight'] );
        $plans          = $this->filter_plans( $all_plans, $requested_slugs );

        if ( empty( $plans ) ) {
            return '<div class="subscriptionpro-pricing-table subscriptionpro-pricing-table--empty"><p>' . esc_html__( 'No active plans are available for this pricing table yet.', 'subscriptionpro' ) . '</p></div>';
        }

        $families        = $this->group_plan_families( $plans, $requested_slugs );
        $available_periods = $this->determine_available_periods( $families, $requested_periods );
        $default_period  = $available_periods[0] ?? 'month';
        $show_toggle     = count( $available_periods ) > 1;

        ob_start();
        ?>
        <div
            class="subscriptionpro-pricing-table"
            style="--subscriptionpro-pt-columns: <?php echo esc_attr( (string) $columns ); ?>;"
            data-default-period="<?php echo esc_attr( $default_period ); ?>"
        >
            <?php if ( $show_toggle ) : ?>
                <div class="subscriptionpro-pricing-table__toggle" role="tablist" aria-label="<?php esc_attr_e( 'Billing period switcher', 'subscriptionpro' ); ?>">
                    <?php foreach ( $available_periods as $index => $period ) : ?>
                        <button
                            type="button"
                            class="subscriptionpro-pricing-table__toggle-button<?php echo 0 === $index ? ' is-active' : ''; ?>"
                            data-period-toggle="<?php echo esc_attr( $period ); ?>"
                            role="tab"
                            aria-selected="<?php echo 0 === $index ? 'true' : 'false'; ?>"
                        >
                            <?php echo esc_html( $this->format_period_label( $period ) ); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="subscriptionpro-pricing-table__grid">
                <?php foreach ( $families as $family ) : ?>
                    <?php
                    $period_map  = $family['period_map'];
                    $default_plan = $period_map[ $default_period ] ?? reset( $period_map );
                    $pricing_data = [];
                    foreach ( $available_periods as $period ) {
                        if ( empty( $period_map[ $period ] ) ) {
                            continue;
                        }

                        $plan = $period_map[ $period ];
                        $pricing_data[ $period ] = [
                            'displayPrice' => $this->format_price( (float) ( $plan['price'] ?? 0 ), (string) ( $plan['currency'] ?? 'USD' ) ),
                            'intervalText' => $this->get_interval_text( $plan ),
                            'checkoutUrl'  => $this->get_checkout_url( $plan, $period ),
                            'checkoutMode' => $this->get_checkout_mode( $plan, $period ),
                            'planSlug'     => (string) ( $plan['slug'] ?? '' ),
                            'buttonText'   => $this->get_button_text( $plan ),
                        ];
                    }
                    $features      = $this->get_features( $default_plan );
                    $is_featured   = $this->is_featured_family( $family, $highlight );
                    $savings_label = $this->get_savings_label( $family );
                    ?>
                    <div
                        class="subscriptionpro-pricing-table__card<?php echo $is_featured ? ' is-featured' : ''; ?>"
                        itemscope
                        itemtype="https://schema.org/Product"
                        data-plan-card
                        data-prices="<?php echo esc_attr( wp_json_encode( $pricing_data ) ); ?>"
                    >
                        <?php if ( $is_featured ) : ?>
                            <span class="subscriptionpro-pricing-table__badge"><?php esc_html_e( 'Most Popular', 'subscriptionpro' ); ?></span>
                        <?php endif; ?>
                        <?php if ( '' !== $savings_label ) : ?>
                            <span class="subscriptionpro-pricing-table__savings"><?php echo esc_html( $savings_label ); ?></span>
                        <?php endif; ?>

                        <div class="subscriptionpro-pricing-table__head">
                            <h3 itemprop="name"><?php echo esc_html( (string) ( $default_plan['name'] ?? '' ) ); ?></h3>
                            <?php if ( ! empty( $default_plan['description'] ) ) : ?>
                                <p itemprop="description"><?php echo wp_kses_post( (string) $default_plan['description'] ); ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="subscriptionpro-pricing-table__price-wrap" itemprop="offers" itemscope itemtype="https://schema.org/Offer">
                            <div class="subscriptionpro-pricing-table__price" data-price>
                                <?php echo esc_html( $pricing_data[ $default_period ]['displayPrice'] ?? $this->format_price( (float) ( $default_plan['price'] ?? 0 ), (string) ( $default_plan['currency'] ?? 'USD' ) ) ); ?>
                            </div>
                            <div class="subscriptionpro-pricing-table__interval" data-interval>
                                <?php echo esc_html( $pricing_data[ $default_period ]['intervalText'] ?? $this->get_interval_text( $default_plan ) ); ?>
                            </div>
                            <meta itemprop="priceCurrency" content="<?php echo esc_attr( (string) ( $default_plan['currency'] ?? 'USD' ) ); ?>">
                            <meta itemprop="price" content="<?php echo esc_attr( (string) (float) ( $default_plan['price'] ?? 0 ) ); ?>">
                        </div>

                        <ul class="subscriptionpro-pricing-table__features">
                            <?php foreach ( $features as $feature ) : ?>
                                <li>
                                    <i class="fa-solid fa-check" aria-hidden="true"></i>
                                    <span><?php echo esc_html( $feature ); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <?php
                        $initial_url  = $pricing_data[ $default_period ]['checkoutUrl'] ?? '';
                        $initial_mode = $pricing_data[ $default_period ]['checkoutMode'] ?? 'modal';
                        ?>
                        <button
                            type="button"
                            class="subscriptionpro-pricing-table__cta"
                            data-checkout-button
                            data-plan-slug="<?php echo esc_attr( (string) ( $default_plan['slug'] ?? '' ) ); ?>"
                            data-checkout-url="<?php echo esc_attr( $initial_url ); ?>"
                            data-checkout-mode="<?php echo esc_attr( $initial_mode ); ?>"
                        >
                            <span data-button-text><?php echo esc_html( $pricing_data[ $default_period ]['buttonText'] ?? $this->get_button_text( $default_plan ) ); ?></span>
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private function filter_plans( array $plans, array $requested_slugs ): array {
        if ( empty( $requested_slugs ) ) {
            return $plans;
        }

        $requested_lookup = array_flip( $requested_slugs );
        $filtered         = array_values(
            array_filter(
                $plans,
                static fn( array $plan ): bool => isset( $requested_lookup[ (string) ( $plan['slug'] ?? '' ) ] )
            )
        );

        usort(
            $filtered,
            static function ( array $left, array $right ) use ( $requested_lookup ): int {
                return ( $requested_lookup[ (string) $left['slug'] ] ?? 9999 ) <=> ( $requested_lookup[ (string) $right['slug'] ] ?? 9999 );
            }
        );

        return $filtered;
    }

    private function group_plan_families( array $plans, array $requested_slugs ): array {
        $families     = [];
        $slug_ranking = array_flip( $requested_slugs );

        foreach ( $plans as $plan ) {
            $family_key = $this->resolve_family_key( $plan );

            if ( ! isset( $families[ $family_key ] ) ) {
                $families[ $family_key ] = [
                    'family_key' => $family_key,
                    'plans'      => [],
                    'period_map' => [],
                    'order'      => isset( $slug_ranking[ (string) ( $plan['slug'] ?? '' ) ] ) ? (int) $slug_ranking[ (string) $plan['slug'] ] : (int) ( $plan['sort_order'] ?? 0 ),
                ];
            }

            $period = $this->normalize_period( (string) ( $plan['billing_interval'] ?? 'month' ) );

            $families[ $family_key ]['plans'][]             = $plan;
            $families[ $family_key ]['period_map'][ $period ] = $plan;
            $families[ $family_key ]['order']               = min( $families[ $family_key ]['order'], isset( $slug_ranking[ (string) ( $plan['slug'] ?? '' ) ] ) ? (int) $slug_ranking[ (string) $plan['slug'] ] : (int) ( $plan['sort_order'] ?? 0 ) );
        }

        uasort(
            $families,
            static fn( array $left, array $right ): int => (int) $left['order'] <=> (int) $right['order']
        );

        return array_values( $families );
    }

    private function determine_available_periods( array $families, array $requested_periods ): array {
        $periods = [];

        foreach ( $families as $family ) {
            foreach ( array_keys( $family['period_map'] ) as $period ) {
                $periods[ $period ] = true;
            }
        }

        $periods = array_keys( $periods );

        if ( ! empty( $requested_periods ) ) {
            $periods = array_values( array_filter( $requested_periods, static fn( string $period ): bool => in_array( $period, $periods, true ) ) );
        }

        if ( empty( $periods ) ) {
            $periods = [ 'month' ];
        }

        usort(
            $periods,
            fn( string $left, string $right ): int => $this->period_sort_order( $left ) <=> $this->period_sort_order( $right )
        );

        return $periods;
    }

    private function resolve_family_key( array $plan ): string {
        $metadata = is_array( $plan['metadata'] ?? null ) ? $plan['metadata'] : [];

        if ( ! empty( $metadata['pricing_group'] ) ) {
            return sanitize_title( (string) $metadata['pricing_group'] );
        }

        if ( ! empty( $metadata['group'] ) ) {
            return sanitize_title( (string) $metadata['group'] );
        }

        $slug = sanitize_title( (string) ( $plan['slug'] ?? '' ) );
        $slug = preg_replace( '/-(daily|weekly|monthly|annual|annually|yearly|day|week|month|year)$/', '', $slug );

        if ( ! empty( $slug ) ) {
            return (string) $slug;
        }

        return sanitize_title( (string) ( $plan['name'] ?? wp_generate_password( 6, false ) ) );
    }

    private function parse_slug_list( string $plans ): array {
        if ( '' === trim( $plans ) ) {
            return [];
        }

        return array_values(
            array_filter(
                array_map(
                    static fn( string $slug ): string => sanitize_title( $slug ),
                    preg_split( '/[\s,]+/', trim( $plans ) ) ?: []
                )
            )
        );
    }

    private function parse_periods( string $billing ): array {
        if ( '' === trim( $billing ) ) {
            return [];
        }

        $periods = [];

        foreach ( preg_split( '/[\s,]+/', trim( $billing ) ) ?: [] as $period ) {
            $normalized = $this->normalize_period( $period );

            if ( '' !== $normalized ) {
                $periods[ $normalized ] = $normalized;
            }
        }

        return array_values( $periods );
    }

    private function normalize_period( string $period ): string {
        $period = sanitize_key( $period );

        return match ( $period ) {
            'daily', 'day' => 'day',
            'weekly', 'week' => 'week',
            'monthly', 'month' => 'month',
            'annual', 'annually', 'yearly', 'year' => 'year',
            default => $period
        };
    }

    private function period_sort_order( string $period ): int {
        return match ( $period ) {
            'day' => 1,
            'week' => 2,
            'month' => 3,
            'year' => 4,
            default => 99
        };
    }

    private function format_period_label( string $period ): string {
        return match ( $period ) {
            'day' => __( 'Daily', 'subscriptionpro' ),
            'week' => __( 'Weekly', 'subscriptionpro' ),
            'year' => __( 'Annual', 'subscriptionpro' ),
            default => __( 'Monthly', 'subscriptionpro' ),
        };
    }

    private function format_price( float $amount, string $currency ): string {
        $symbol = $this->get_currency_symbol( $currency );

        if ( '' === trim( $symbol ) ) {
            $symbol = $currency . ' ';
        }

        return $symbol . number_format_i18n( $amount, 2 );
    }

    private function get_interval_text( array $plan ): string {
        $count    = max( 1, (int) ( $plan['billing_interval_count'] ?? 1 ) );
        $interval = $this->normalize_period( (string) ( $plan['billing_interval'] ?? 'month' ) );

        if ( 1 === $count ) {
            return sprintf(
                /* translators: %s: billing period */
                __( 'per %s', 'subscriptionpro' ),
                strtolower( $this->format_period_label( $interval ) )
            );
        }

        return sprintf(
            /* translators: 1: billing count, 2: billing period */
            __( 'every %1$d %2$s', 'subscriptionpro' ),
            $count,
            strtolower( $this->pluralize_period( $interval, $count ) )
        );
    }

    private function pluralize_period( string $period, int $count ): string {
        return match ( $period ) {
            'day' => _n( 'day', 'days', $count, 'subscriptionpro' ),
            'week' => _n( 'week', 'weeks', $count, 'subscriptionpro' ),
            'year' => _n( 'year', 'years', $count, 'subscriptionpro' ),
            default => _n( 'month', 'months', $count, 'subscriptionpro' ),
        };
    }

    private function get_features( array $plan ): array {
        $metadata = is_array( $plan['metadata'] ?? null ) ? $plan['metadata'] : [];
        $features = $metadata['features'] ?? [];

        if ( is_string( $features ) ) {
            $features = preg_split( '/\r\n|\r|\n/', $features ) ?: [];
        }

        $features = is_array( $features ) ? array_values( array_filter( array_map( 'trim', $features ) ) ) : [];

        if ( empty( $features ) ) {
            $features = [
                __( 'Full billing lifecycle support', 'subscriptionpro' ),
                __( 'Customer self-service access', 'subscriptionpro' ),
                __( 'Gateway-ready checkout handoff', 'subscriptionpro' ),
            ];
        }

        return $features;
    }

    private function is_featured_family( array $family, string $highlight ): bool {
        if ( '' === $highlight ) {
            return false;
        }

        foreach ( $family['plans'] as $plan ) {
            if ( $highlight === sanitize_title( (string) ( $plan['slug'] ?? '' ) ) ) {
                return true;
            }
        }

        return false;
    }

    private function get_savings_label( array $family ): string {
        $monthly = $family['period_map']['month'] ?? null;
        $annual  = $family['period_map']['year'] ?? null;

        if ( ! $monthly || ! $annual ) {
            return '';
        }

        $monthly_total = (float) ( $monthly['price'] ?? 0 ) * 12;
        $annual_total  = (float) ( $annual['price'] ?? 0 );

        if ( $monthly_total <= 0 || $annual_total >= $monthly_total ) {
            return '';
        }

        $saved = (int) round( ( ( $monthly_total - $annual_total ) / $monthly_total ) * 100 );

        if ( $saved <= 0 ) {
            return '';
        }

        return sprintf(
            /* translators: %d: percentage saved */
            __( 'Save %d%%', 'subscriptionpro' ),
            $saved
        );
    }

    private function get_checkout_url( array $plan, string $period ): string {
        $metadata = is_array( $plan['metadata'] ?? null ) ? $plan['metadata'] : [];

        $candidates = [
            $metadata['checkout_url_map'][ $period ] ?? null,
            $metadata['checkout_urls'][ $period ] ?? null,
            $metadata[ 'checkout_url_' . $period ] ?? null,
            $metadata['checkout_url'] ?? null,
            $metadata['url'] ?? null,
        ];

        foreach ( $candidates as $candidate ) {
            if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
                $url = esc_url_raw( $candidate );

                if ( '' !== $url ) {
                    return (string) apply_filters( 'subscriptionpro/pricing_table/plan_checkout_url', $url, $plan, $period );
                }
            }
        }

        return (string) apply_filters( 'subscriptionpro/pricing_table/plan_checkout_url', '', $plan, $period );
    }

    private function get_checkout_mode( array $plan, string $period ): string {
        $metadata = is_array( $plan['metadata'] ?? null ) ? $plan['metadata'] : [];
        $mode     = sanitize_key( (string) ( $metadata['checkout_mode'] ?? '' ) );

        if ( in_array( $mode, [ 'modal', 'url' ], true ) ) {
            return $mode;
        }

        if ( ! empty( $metadata['modal_checkout'] ) || ! empty( $metadata['checkout_modal'] ) ) {
            return 'modal';
        }

        return '' !== $this->get_checkout_url( $plan, $period ) ? 'url' : 'modal';
    }

    private function get_button_text( array $plan ): string {
        $metadata = is_array( $plan['metadata'] ?? null ) ? $plan['metadata'] : [];

        if ( ! empty( $metadata['cta_text'] ) ) {
            return sanitize_text_field( (string) $metadata['cta_text'] );
        }

        return __( 'Get Started', 'subscriptionpro' );
    }

    private function enqueue_assets(): void {
        if ( is_admin() ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-pricing-table',
            $module_url . 'assets/pricing-table.css',
            [],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-pricing-table',
            $module_url . 'assets/pricing-table.js',
            [],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-pricing-table',
            'subscriptionproPricingTable',
            [
                'currency' => (string) $this->plugin->settings->get_option( 'billing_currency', 'USD' ),
                'strings'  => [
                    'per' => __( 'per', 'subscriptionpro' ),
                ],
            ]
        );
    }

    private function get_currency_symbol( string $currency ): string {
        $currency = strtoupper( $currency );

        $symbols = [
            'USD' => '$',
            'EUR' => 'EUR ',
            'GBP' => 'GBP ',
            'INR' => 'INR ',
            'AUD' => 'AUD ',
            'CAD' => 'CAD ',
            'JPY' => 'JPY ',
        ];

        return $symbols[ $currency ] ?? '';
    }
}
