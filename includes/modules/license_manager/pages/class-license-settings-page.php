<?php
/**
 * License settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseSettingsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $default_limit = (int) $this->settings->get_option( 'license_default_activation_limit', 1 );
        $key_prefix    = (string) $this->settings->get_option( 'license_key_prefix', '' );
        $group_count   = (int) $this->settings->get_option( 'license_group_count', 4 );
        $group_length  = (int) $this->settings->get_option( 'license_group_length', 6 );
        $auto_generate = (bool) $this->settings->get_option( 'license_auto_generate_on_purchase', true );

        $example_key = trim( ( '' !== $key_prefix ? strtoupper( $key_prefix ) . '-' : '' ) . 'ABCD23-EFGH45-JKLM67-NPQR89', '-' );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-license-settings',
            'page_slug' => 'license-settings',
            'class'     => 'subscriptionpro-license-settings subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'License Settings', 'subscriptionpro' ),
                'subtitle' => __( 'Configure activation limits, key format, and whether licenses are generated automatically from subscriptions.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-sliders',
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Configuration Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Default Activation Limit', 'subscriptionpro' ), 'value' => $default_limit, 'icon' => 'fa-solid fa-plug-circle-check', 'class' => 'info' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Key Format', 'subscriptionpro' ), 'value' => $group_count . ' x ' . $group_length, 'icon' => 'fa-solid fa-key', 'class' => 'secondary' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Auto Generation', 'subscriptionpro' ), 'value' => $auto_generate ? __( 'Enabled', 'subscriptionpro' ) : __( 'Disabled', 'subscriptionpro' ), 'icon' => 'fa-solid fa-wand-magic-sparkles', 'class' => $auto_generate ? 'success' : 'warning' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'defaults' => [
                            'title' => __( 'Defaults', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-sliders',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'License Defaults', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-sliders',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Default Rules', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-gear',
                                            'data'  => [
                                                [ 'type' => 'number', 'name' => 'license_default_activation_limit', 'label' => __( 'Default Activation Limit', 'subscriptionpro' ), 'value' => $default_limit, 'min' => 0, 'step' => 1 ],
                                                [ 'type' => 'text', 'name' => 'license_key_prefix', 'label' => __( 'Key Prefix', 'subscriptionpro' ), 'value' => $key_prefix ],
                                                [ 'type' => 'number', 'name' => 'license_group_count', 'label' => __( 'Group Count', 'subscriptionpro' ), 'value' => $group_count, 'min' => 1, 'step' => 1 ],
                                                [ 'type' => 'number', 'name' => 'license_group_length', 'label' => __( 'Group Length', 'subscriptionpro' ), 'value' => $group_length, 'min' => 4, 'step' => 1 ],
                                                [ 'type' => 'toggle', 'name' => 'license_auto_generate_on_purchase', 'label' => __( 'Auto Generate On Purchase', 'subscriptionpro' ), 'value' => $auto_generate, 'description' => __( 'Generate licenses automatically when subscriptions are created.', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Format Preview', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-eye',
                                            'data'  => [
                                                [
                                                    'type'  => 'list',
                                                    'items' => [
                                                        [ 'icon' => 'fa-solid fa-check', 'text' => sprintf( __( 'Prefix: %s', 'subscriptionpro' ), '' !== $key_prefix ? $key_prefix : __( 'None', 'subscriptionpro' ) ) ],
                                                        [ 'icon' => 'fa-solid fa-check', 'text' => sprintf( __( 'Group count: %d', 'subscriptionpro' ), $group_count ) ],
                                                        [ 'icon' => 'fa-solid fa-check', 'text' => sprintf( __( 'Group length: %d', 'subscriptionpro' ), $group_length ) ],
                                                    ],
                                                ],
                                                [
                                                    'type'       => 'alert-box',
                                                    'alert_type' => 'info',
                                                    'title'      => __( 'Example', 'subscriptionpro' ),
                                                    'message'    => esc_html( $example_key ),
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'policies' => [
                            'title' => __( 'Policies', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-shield-halved',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Operational Guidance', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-book-open',
                                    'data'  => [ [
                                        'type'  => 'card',
                                        'title' => __( 'Recommended Practices', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-circle-info',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use a short uppercase prefix if you manage multiple product families.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Keep activation limits low by default and override them only where a plan requires it.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Automatic key creation is best for standard subscriptions, while manual issuance suits enterprise onboarding.', 'subscriptionpro' ) ],
                                                ],
                                            ],
                                        ],
                                    ] ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable'     => true,
                'id'         => 'subscriptionpro-license-settings-form',
                'ajax'       => true,
                'action'     => 'subscriptionpro_license_save_settings',
                'nonce'      => $this->create_nonce(),
                'submit'     => [
                    'text'         => __( 'Save Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
