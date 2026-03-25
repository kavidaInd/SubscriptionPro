<?php
/**
 * Create subscription page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CreateSubscriptionPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $plans        = ( new PlansTable() )->find_where( [ 'is_active' => 1 ], 300, 0 );
        $plan_options = [];

        foreach ( $plans as $plan ) {
            $plan_options[ (string) $plan['id'] ] = sprintf(
                /* translators: 1: plan name, 2: price */
                __( '%1$s (%2$s)', 'subscriptionpro' ),
                (string) $plan['name'],
                (string) ( $plan['currency'] ?? 'USD' ) . ' ' . number_format_i18n( (float) $plan['price'], 2 )
            );
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-create-subscription',
            'page_slug' => 'create-subscription',
            'class'     => 'subscriptionpro-subscription-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Create Subscription', 'subscriptionpro' ),
                'subtitle' => __( 'Search for an existing WordPress user, attach a billing plan, set dates, and create a manual subscription that immediately enters the core billing lifecycle.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-user-plus',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Tools', 'subscriptionpro' ), $this->get_page_url( 'subscription-admin-tools' ), 'secondary', 'fa-solid fa-arrow-left' ),
                ],
            ],
            'data'      => [
                [
                    'type'       => 'alert-box',
                    'alert_type' => 'info',
                    'title'      => __( 'User Search', 'subscriptionpro' ),
                    'message'    => __( 'Start typing a user name or email below. Select a result to populate the hidden user ID field used by the subscription creator.', 'subscriptionpro' ),
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Manual Subscription Form', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-pen-to-square',
                    'data'  => [
                        [
                            'type'  => 'card',
                            'title' => __( 'Subscription Details', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-id-card',
                            'data'  => [
                                [ 'type' => 'html', 'content' => '<input type="hidden" name="subscription_admin_user_id" value=""><div class="subscriptionpro-user-search-results" data-subscriptionpro-user-results></div>' ],
                                [ 'type' => 'text', 'name' => 'subscription_admin_user_query', 'label' => __( 'User Search', 'subscriptionpro' ), 'description' => __( 'Search by display name or email address.', 'subscriptionpro' ) ],
                                [ 'type' => 'select', 'name' => 'subscription_admin_plan_id', 'label' => __( 'Plan', 'subscriptionpro' ), 'options' => $plan_options, 'required' => true ],
                                [ 'type' => 'date-picker', 'name' => 'subscription_admin_start_date', 'label' => __( 'Start Date', 'subscriptionpro' ), 'required' => true ],
                                [ 'type' => 'date-picker', 'name' => 'subscription_admin_end_date', 'label' => __( 'End Date', 'subscriptionpro' ), 'description' => __( 'Leave blank for open-ended subscriptions.', 'subscriptionpro' ) ],
                                [
                                    'type'    => 'select',
                                    'name'    => 'subscription_admin_status',
                                    'label'   => __( 'Status Override', 'subscriptionpro' ),
                                    'options' => [
                                        'active'     => __( 'Active', 'subscriptionpro' ),
                                        'trialing'   => __( 'Trialing', 'subscriptionpro' ),
                                        'incomplete' => __( 'Incomplete', 'subscriptionpro' ),
                                        'past_due'   => __( 'Past Due', 'subscriptionpro' ),
                                        'paused'     => __( 'Paused', 'subscriptionpro' ),
                                        'cancelled'  => __( 'Cancelled', 'subscriptionpro' ),
                                    ],
                                    'value'   => 'active',
                                ],
                                [ 'type' => 'textarea', 'name' => 'subscription_admin_internal_notes', 'label' => __( 'Internal Notes', 'subscriptionpro' ), 'rows' => 4 ],
                            ],
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-create-subscription-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_create_manual_subscription',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Create Subscription', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
