<?php
/**
 * Access rules admin page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\content_access\db\AccessMessagesTable;
use SubscriptionPro\modules\content_access\db\AccessRulesTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AccessRulesPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $rules_table      = new AccessRulesTable();
        $messages_table   = new AccessMessagesTable();
        $plans_table      = new PlansTable();
        $rules            = $rules_table->find_where( [], 200, 0 );
        $messages         = $messages_table->find_where( [ 'is_active' => 1 ], 100, 0 );
        $plans            = $plans_table->find_where( [ 'is_active' => 1 ], 200, 0 );
        $selected_rule_id = isset( $_GET['rule_id'] ) ? absint( wp_unslash( (string) $_GET['rule_id'] ) ) : 0;
        $selected_rule    = $selected_rule_id > 0 ? $rules_table->find( $selected_rule_id ) : null;

        if ( ! $selected_rule ) {
            $selected_rule = [
                'id'                  => 0,
                'name'                => '',
                'content_type'        => 'post',
                'content_ids'         => [],
                'plan_ids'            => [],
                'restriction_type'    => 'full',
                'message_template_id' => 0,
                'redirect_url'        => '',
                'teaser_length'       => 220,
                'priority'            => 10,
                'is_active'           => true,
                'metadata'            => [],
            ];
        }

        $rule_metadata = is_array( $selected_rule['metadata'] ?? null ) ? $selected_rule['metadata'] : [];

        $plan_options = [];
        $plan_labels  = [];
        foreach ( $plans as $plan ) {
            $plan_options[] = [
                'value' => (string) (int) $plan['id'],
                'label' => (string) $plan['name'],
            ];
            $plan_labels[ (int) $plan['id'] ] = (string) $plan['name'];
        }

        $message_options = [
            [ 'value' => '0', 'label' => __( 'Use default template', 'subscriptionpro' ) ],
        ];

        foreach ( $messages as $message ) {
            $message_options[] = [
                'value' => (string) (int) $message['id'],
                'label' => (string) $message['name'],
            ];
        }

        $registry_rows = [];

        foreach ( $rules as $rule ) {
            $rule_plan_names = [];

            foreach ( (array) ( $rule['plan_ids'] ?? [] ) as $plan_id ) {
                $rule_plan_names[] = $plan_labels[ (int) $plan_id ] ?? '#' . (int) $plan_id;
            }

            $registry_rows[] = [
                'rule'           => esc_html( (string) $rule['name'] ),
                'type'           => esc_html( ucfirst( (string) $rule['content_type'] ) ),
                'plans'          => esc_html( implode( ', ', $rule_plan_names ) ),
                'restriction'    => esc_html( ucfirst( str_replace( '_', ' ', (string) $rule['restriction_type'] ) ) ),
                'status'         => [
                    'content' => ! empty( $rule['is_active'] ) ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ),
                    'class'   => ! empty( $rule['is_active'] ) ? 'success' : 'warning',
                ],
                'edit'           => $this->row_actions(
                    [
                        $this->create_url_button(
                            __( 'Edit', 'subscriptionpro' ),
                            $this->get_page_url( 'access-rules', [ 'rule_id' => (int) $rule['id'] ] ),
                            'secondary',
                            'fa-solid fa-pen-to-square'
                        ),
                    ]
                ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-access-rules',
            'page_slug' => 'access-rules',
            'class'     => 'subscriptionpro-content-access-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Access Rules', 'subscriptionpro' ),
                'subtitle' => __( 'Map plans to posts, pages, or custom post types and decide whether locked content should be fully hidden, shown as a teaser, or reduced to the excerpt only.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-filter-circle-dollar',
                'actions'  => [
                    $this->create_url_button( __( 'New Rule', 'subscriptionpro' ), $this->get_page_url( 'access-rules' ), 'secondary', 'fa-solid fa-plus' ),
                ],
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'editor' => [
                            'title' => __( 'Rule Editor', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-pen-ruler',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Rule Configuration', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-sliders',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Access Conditions', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-lock',
                                            'data'  => [
                                                [ 'type' => 'html', 'content' => '<input type="hidden" name="rule_id" value="' . esc_attr( (string) (int) $selected_rule['id'] ) . '">' ],
                                                [ 'type' => 'text', 'name' => 'name', 'label' => __( 'Rule Name', 'subscriptionpro' ), 'value' => (string) $selected_rule['name'], 'required' => true ],
                                                [ 'type' => 'select', 'name' => 'content_type', 'label' => __( 'Content Type', 'subscriptionpro' ), 'value' => (string) $selected_rule['content_type'], 'options' => [ [ 'value' => 'post', 'label' => __( 'Posts', 'subscriptionpro' ) ], [ 'value' => 'page', 'label' => __( 'Pages', 'subscriptionpro' ) ], [ 'value' => 'product', 'label' => __( 'Products', 'subscriptionpro' ) ] ] ],
                                                [ 'type' => 'textarea', 'name' => 'content_ids', 'label' => __( 'Content IDs', 'subscriptionpro' ), 'value' => implode( ',', array_map( 'strval', (array) ( $selected_rule['content_ids'] ?? [] ) ) ), 'description' => __( 'Enter post IDs as a comma-separated list. Use the search helper below to discover matching IDs quickly.', 'subscriptionpro' ), 'rows' => 3 ],
                                                [ 'type' => 'select', 'name' => 'plan_ids', 'label' => __( 'Required Plans', 'subscriptionpro' ), 'value' => array_map( 'strval', (array) ( $selected_rule['plan_ids'] ?? [] ) ), 'options' => $plan_options, 'multiple' => true, 'size' => max( 4, min( 8, count( $plan_options ) ) ) ],
                                                [ 'type' => 'radio', 'name' => 'restriction_type', 'label' => __( 'Restriction Type', 'subscriptionpro' ), 'value' => (string) $selected_rule['restriction_type'], 'inline' => true, 'options' => [ [ 'value' => 'full', 'label' => __( 'Full', 'subscriptionpro' ) ], [ 'value' => 'teaser', 'label' => __( 'Teaser', 'subscriptionpro' ) ], [ 'value' => 'excerpt_only', 'label' => __( 'Excerpt Only', 'subscriptionpro' ) ] ] ],
                                                [ 'type' => 'select', 'name' => 'message_template_id', 'label' => __( 'Message Template', 'subscriptionpro' ), 'value' => (string) (int) $selected_rule['message_template_id'], 'options' => $message_options ],
                                                [ 'type' => 'text', 'name' => 'redirect_url', 'label' => __( 'Redirect URL', 'subscriptionpro' ), 'value' => (string) $selected_rule['redirect_url'], 'description' => __( 'Used only when full restriction should send the visitor to another page instead of showing a locked-content message.', 'subscriptionpro' ) ],
                                                [ 'type' => 'number', 'name' => 'teaser_length', 'label' => __( 'Teaser Length', 'subscriptionpro' ), 'value' => (int) $selected_rule['teaser_length'], 'min' => 0, 'step' => 1 ],
                                                [ 'type' => 'number', 'name' => 'drip_delay_days', 'label' => __( 'Drip Delay (Days)', 'subscriptionpro' ), 'value' => (int) ( $rule_metadata['drip_delay_days'] ?? 0 ), 'min' => 0, 'step' => 1, 'description' => __( 'Leave at 0 to unlock content immediately when the customer has the required plan. Set a positive value to release access only after that many days from subscription start.', 'subscriptionpro' ) ],
                                                [ 'type' => 'number', 'name' => 'priority', 'label' => __( 'Priority', 'subscriptionpro' ), 'value' => (int) $selected_rule['priority'], 'min' => 0, 'step' => 1 ],
                                                [ 'type' => 'toggle', 'name' => 'is_active', 'label' => __( 'Rule Active', 'subscriptionpro' ), 'value' => ! empty( $selected_rule['is_active'] ) ],
                                            ],
                                        ],
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Content Search Helper', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-magnifying-glass',
                                            'data'  => [
                                                [
                                                    'type'        => 'text',
                                                    'name'        => 'content_access_search_query',
                                                    'label'       => __( 'Search Content', 'subscriptionpro' ),
                                                    'value'       => '',
                                                    'placeholder' => __( 'Search posts, pages, or products…', 'subscriptionpro' ),
                                                    'attributes'  => [
                                                        'data-content-access-search-input' => 'true',
                                                    ],
                                                ],
                                                [
                                                    'type'      => 'button-group',
                                                    'alignment' => 'left',
                                                    'buttons'   => [
                                                        [
                                                            'type'         => 'button',
                                                            'text'         => __( 'Search', 'subscriptionpro' ),
                                                            'button_style' => 'secondary',
                                                            'icon'         => 'fa-solid fa-magnifying-glass',
                                                            'data'         => [
                                                                'content-access-search-button' => 'true',
                                                            ],
                                                        ],
                                                    ],
                                                ],
                                                [ 'type' => 'html', 'content' => '<div class="subscriptionpro-content-search-helper__results" data-content-access-search-results></div>' ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'registry' => [
                            'title' => __( 'Rule Registry', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Existing Rules', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-list-check',
                                    'data'  => [
                                        [
                                            'type'       => 'data-table',
                                            'id'         => 'subscriptionpro-access-rules-registry',
                                            'title'      => __( 'Existing Rules', 'subscriptionpro' ),
                                            'columns'    => [
                                                'rule'        => [ 'title' => __( 'Rule', 'subscriptionpro' ) ],
                                                'type'        => [ 'title' => __( 'Content Type', 'subscriptionpro' ) ],
                                                'plans'       => [ 'title' => __( 'Required Plans', 'subscriptionpro' ) ],
                                                'restriction' => [ 'title' => __( 'Restriction', 'subscriptionpro' ) ],
                                                'status'      => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'edit'        => [ 'title' => __( 'Edit', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $registry_rows,
                                            'searchable' => true,
                                            'search_placeholder' => __( 'Search rules, content types, restriction modes, or statuses…', 'subscriptionpro' ),
                                            'pagination' => [ 'enabled' => count( $registry_rows ) > 10, 'page_size' => 10 ],
                                            'empty_state'=> [
                                                'title'       => __( 'No access rules have been created yet.', 'subscriptionpro' ),
                                                'description' => __( 'Create your first rule to connect protected content with paid plans and message templates.', 'subscriptionpro' ),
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
                'id'     => 'subscriptionpro-access-rules-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_access_rule',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Access Rule', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
