<?php
/**
 * Ticket categories page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\support_tickets\db\TicketCategoriesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TicketCategoriesPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $categories           = ( new TicketCategoriesTable() )->find_where( [], 200, 0 );
        $selected_category_id = isset( $_GET['category_id'] ) ? absint( wp_unslash( (string) $_GET['category_id'] ) ) : 0;
        $selected_category    = $selected_category_id > 0 ? ( new TicketCategoriesTable() )->find( $selected_category_id ) : null;
        $user_options         = $this->get_user_options();
        $rows                 = [];

        if ( ! $selected_category ) {
            $selected_category = [
                'id'               => 0,
                'name'             => '',
                'slug'             => '',
                'default_assignee' => 0,
                'auto_close_days'  => 0,
            ];
        }

        foreach ( $categories as $category ) {
            $assignee = ! empty( $category['default_assignee'] ) ? get_userdata( (int) $category['default_assignee'] ) : null;

            $rows[] = [
                'name'      => esc_html( (string) $category['name'] ),
                'slug'      => esc_html( (string) $category['slug'] ),
                'assignee'  => esc_html( $assignee ? (string) $assignee->display_name : __( 'Unassigned', 'subscriptionpro' ) ),
                'auto_close'=> esc_html( (string) (int) $category['auto_close_days'] ),
                'actions'   => $this->row_actions(
                    [
                        $this->create_url_button(
                            __( 'Edit', 'subscriptionpro' ),
                            $this->get_page_url( 'ticket-categories', [ 'category_id' => (int) $category['id'] ] ),
                            'secondary',
                            'fa-solid fa-pen-to-square'
                        ),
                    ]
                ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-ticket-categories',
            'page_slug' => 'ticket-categories',
            'class'     => 'subscriptionpro-support-tickets-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Ticket Categories', 'subscriptionpro' ),
                'subtitle' => __( 'Define support lanes, assign default owners, and control how quickly resolved tickets should close by category.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-tags',
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Category Setup', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-tag',
                    'data'  => [
                        $selected_category['id'] > 0 ? [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Editing Existing Category', 'subscriptionpro' ),
                            'message'    => sprintf(
                                /* translators: 1: category name, 2: current slug */
                                __( 'You are editing %1$s. The slug is generated automatically from the category name and currently resolves to %2$s.', 'subscriptionpro' ),
                                (string) $selected_category['name'],
                                '<code>' . esc_html( (string) $selected_category['slug'] ) . '</code>'
                            ),
                        ] : [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Automatic Category Setup', 'subscriptionpro' ),
                            'message'    => __( 'Category IDs are assigned automatically, slugs are generated from the category name, and default assignees can be chosen directly from existing WordPress users.', 'subscriptionpro' ),
                        ],
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Create or Update Category', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-pen-to-square',
                                        'data'  => [
                                            [ 'type' => 'html', 'content' => '<input type="hidden" name="category_id" value="' . esc_attr( (string) (int) $selected_category['id'] ) . '">' ],
                                            [ 'type' => 'text', 'name' => 'name', 'label' => __( 'Name', 'subscriptionpro' ), 'value' => (string) $selected_category['name'], 'required' => true, 'description' => __( 'The slug will be generated automatically when you save.', 'subscriptionpro' ) ],
                                            [ 'type' => 'select', 'name' => 'default_assignee', 'label' => __( 'Default Assignee', 'subscriptionpro' ), 'value' => (string) (int) $selected_category['default_assignee'], 'options' => $user_options ],
                                            [ 'type' => 'number', 'name' => 'auto_close_days', 'label' => __( 'Auto-Close Days', 'subscriptionpro' ), 'value' => (int) $selected_category['auto_close_days'], 'min' => 0, 'step' => 1, 'description' => __( 'Use 0 to keep the global ticket auto-close setting for this category.', 'subscriptionpro' ) ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Current Categories', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-table-list',
                                        'data'  => [
                                            [
                                                'type'        => 'data-table',
                                                'id'          => 'subscriptionpro-ticket-categories-table',
                                                'columns'     => [
                                                    'name'       => [ 'title' => __( 'Name', 'subscriptionpro' ) ],
                                                    'slug'       => [ 'title' => __( 'Slug', 'subscriptionpro' ) ],
                                                    'assignee'   => [ 'title' => __( 'Assignee', 'subscriptionpro' ) ],
                                                    'auto_close' => [ 'title' => __( 'Auto-Close Days', 'subscriptionpro' ) ],
                                                    'actions'    => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                                ],
                                                'data'        => $rows,
                                                'searchable'  => true,
                                                'search_placeholder' => __( 'Search categories, assignees, or slugs…', 'subscriptionpro' ),
                                                'pagination'  => [ 'enabled' => count( $rows ) > 10, 'page_size' => 10 ],
                                                'empty_state' => [ 'title' => __( 'No categories have been configured yet.', 'subscriptionpro' ) ],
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
                'id'     => 'subscriptionpro-ticket-category-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_ticket_category',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Category', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }

    private function get_user_options(): array {
        $options = [
            [
                'value' => '0',
                'label' => __( 'Unassigned', 'subscriptionpro' ),
            ],
        ];

        foreach ( get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] ) as $user ) {
            $options[] = [
                'value' => (string) (int) $user->ID,
                'label' => sprintf(
                    '%1$s (%2$s)',
                    (string) $user->display_name,
                    (string) $user->user_email
                ),
            ];
        }

        return $options;
    }
}
