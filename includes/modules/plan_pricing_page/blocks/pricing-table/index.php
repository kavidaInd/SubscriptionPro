<?php
/**
 * Pricing table block render fallback.
 *
 * @package SubscriptionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return static function ( array $attributes = [] ): string {
    if ( ! class_exists( '\SubscriptionPro\Plugin' ) ) {
        return '';
    }

    $plugin = \SubscriptionPro\Plugin::get_instance();

    if ( ! $plugin || ! isset( $plugin->modules ) ) {
        return '';
    }

    $module = $plugin->modules->get( 'plan_pricing_page' );

    if ( ! $module || ! method_exists( $module, 'renderer' ) ) {
        return '';
    }

    return (string) $module->renderer()->render_block( $attributes );
};
