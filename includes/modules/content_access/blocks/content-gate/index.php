<?php
/**
 * Server-side block renderer bridge for the content gate block.
 *
 * @package SubscriptionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return static function ( array $attributes = [], string $content = '', \WP_Block $block = null ): string {
    $plugin = \SubscriptionPro\Plugin::instance();

    if ( ! $plugin ) {
        return $content;
    }

    $module = $plugin->modules->get( 'content_access' );

    if ( ! $module || ! method_exists( $module, 'get_block' ) ) {
        return $content;
    }

    return $module->get_block()->render_block( $attributes, $content, $block );
};
