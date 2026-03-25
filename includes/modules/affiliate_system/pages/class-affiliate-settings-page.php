<?php
/**
 * Affiliate settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliateSettingsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings = $this->settings->get_module_settings( 'affiliate' );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-affiliate-settings',
            'page_slug' => 'affiliate-settings',
            'class'     => 'subscriptionpro-affiliate-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Affiliate Settings', 'subscriptionpro' ),
                'subtitle' => __( 'Set the default commission rules, cookie attribution window, hold-period behavior, and onboarding links for your partner program.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-sliders',
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'defaults' => [
                            'title' => __( 'Defaults', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-gear',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Program Defaults', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-sliders',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Commission Rules', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-percent',
                                            'data'  => [
                                                [ 'type' => 'radio', 'name' => 'affiliate_default_commission_type', 'label' => __( 'Default Commission Type', 'subscriptionpro' ), 'value' => (string) ( $settings['affiliate_default_commission_type'] ?? 'percentage' ), 'inline' => true, 'options' => [ [ 'value' => 'percentage', 'label' => __( 'Percentage', 'subscriptionpro' ) ], [ 'value' => 'flat', 'label' => __( 'Flat', 'subscriptionpro' ) ] ] ],
                                                [ 'type' => 'number', 'name' => 'affiliate_default_commission_rate', 'label' => __( 'Default Commission Rate', 'subscriptionpro' ), 'value' => (float) ( $settings['affiliate_default_commission_rate'] ?? 20 ), 'step' => 0.01, 'min' => 0 ],
                                                [ 'type' => 'number', 'name' => 'affiliate_cookie_days', 'label' => __( 'Cookie Duration (days)', 'subscriptionpro' ), 'value' => (int) ( $settings['affiliate_cookie_days'] ?? 30 ), 'step' => 1, 'min' => 1 ],
                                                [ 'type' => 'toggle', 'name' => 'affiliate_auto_approve', 'label' => __( 'Auto-approve referrals after the hold period', 'subscriptionpro' ), 'value' => ! empty( $settings['affiliate_auto_approve'] ) ],
                                                [ 'type' => 'number', 'name' => 'affiliate_hold_period_days', 'label' => __( 'Hold Period (days)', 'subscriptionpro' ), 'value' => (int) ( $settings['affiliate_hold_period_days'] ?? 14 ), 'step' => 1, 'min' => 0 ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'onboarding' => [
                            'title' => __( 'Onboarding', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-user-plus',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Application & Terms', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-book-open',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Program Links', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-link',
                                            'data'  => [
                                                [ 'type' => 'number', 'name' => 'affiliate_registration_page_id', 'label' => __( 'Affiliate Registration Page ID', 'subscriptionpro' ), 'value' => (int) ( $settings['affiliate_registration_page_id'] ?? 0 ), 'step' => 1, 'min' => 0 ],
                                                [ 'type' => 'text', 'name' => 'affiliate_terms_url', 'label' => __( 'Terms & Conditions URL', 'subscriptionpro' ), 'value' => (string) ( $settings['affiliate_terms_url'] ?? '' ) ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'materials' => [
                            'title' => __( 'Marketing Materials', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-photo-film',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Portal Content', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-folder-open',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Links & Banners', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-panorama',
                                            'data'  => [
                                                [ 'type' => 'text', 'name' => 'affiliate_marketing_materials_title', 'label' => __( 'Section Title', 'subscriptionpro' ), 'value' => (string) ( $settings['affiliate_marketing_materials_title'] ?? __( 'Partner Resources', 'subscriptionpro' ) ) ],
                                                [ 'type' => 'textarea', 'name' => 'affiliate_marketing_links', 'label' => __( 'Marketing Links', 'subscriptionpro' ), 'value' => (string) ( $settings['affiliate_marketing_links'] ?? '' ), 'rows' => 6, 'description' => __( 'One link per line using the format: Label|https://example.com/page', 'subscriptionpro' ) ],
                                                [ 'type' => 'textarea', 'name' => 'affiliate_marketing_banners', 'label' => __( 'Banner Images', 'subscriptionpro' ), 'value' => (string) ( $settings['affiliate_marketing_banners'] ?? '' ), 'rows' => 5, 'description' => __( 'One banner per line using the format: Label|https://example.com/banner.jpg', 'subscriptionpro' ) ],
                                            ],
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
                'id'     => 'subscriptionpro-affiliate-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_affiliate_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Affiliate Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
