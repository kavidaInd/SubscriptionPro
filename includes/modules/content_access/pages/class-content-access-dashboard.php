<?php
/**
 * Content access dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\content_access\db\AccessMessagesTable;
use SubscriptionPro\modules\content_access\db\AccessRulesTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ContentAccessDashboard extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $rules_table    = new AccessRulesTable();
        $messages_table = new AccessMessagesTable();
        $rules          = $rules_table->find_where( [], 200, 0 );
        $messages       = $messages_table->find_where( [], 100, 0 );
        $active_rules   = 0;
        $full_rules     = 0;
        $teaser_rules   = 0;
        $table_rows     = [];

        foreach ( $rules as $rule ) {
            if ( ! empty( $rule['is_active'] ) ) {
                $active_rules++;
            }

            if ( 'teaser' === (string) ( $rule['restriction_type'] ?? '' ) ) {
                $teaser_rules++;
            }

            if ( 'full' === (string) ( $rule['restriction_type'] ?? '' ) ) {
                $full_rules++;
            }

            $table_rows[] = [
                'name'            => esc_html( (string) ( $rule['name'] ?? '' ) ),
                'content_type'    => esc_html( ucfirst( (string) ( $rule['content_type'] ?? 'post' ) ) ),
                'restriction'     => esc_html( ucfirst( str_replace( '_', ' ', (string) ( $rule['restriction_type'] ?? 'full' ) ) ) ),
                'priority'        => esc_html( (string) (int) ( $rule['priority'] ?? 0 ) ),
                'status'          => [
                    'content' => ! empty( $rule['is_active'] ) ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ),
                    'class'   => ! empty( $rule['is_active'] ) ? 'success' : 'warning',
                ],
                'actions'         => $this->build_rule_action_button( (int) $rule['id'], ! empty( $rule['is_active'] ) ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-content-access-dashboard',
            'page_slug' => 'content-access-dashboard',
            'class'     => 'subscriptionpro-content-access-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Content Access', 'subscriptionpro' ),
                'subtitle' => __( 'Configure gated content rules, customer-facing lock messages, and archive visibility from one place.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-lock',
                'actions'  => [
                    $this->create_url_button( __( 'Manage Rules', 'subscriptionpro' ), $this->get_page_url( 'access-rules' ), 'primary', 'fa-solid fa-filter-circle-dollar' ),
                    $this->create_url_button( __( 'Edit Messages', 'subscriptionpro' ), $this->get_page_url( 'access-messages' ), 'secondary', 'fa-solid fa-message' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Access Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Total Rules', 'subscriptionpro' ), 'value' => count( $rules ), 'icon' => 'fa-solid fa-list-check', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active Rules', 'subscriptionpro' ), 'value' => $active_rules, 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Full Locks', 'subscriptionpro' ), 'value' => $full_rules, 'icon' => 'fa-solid fa-lock', 'class' => 'warning' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Message Templates', 'subscriptionpro' ), 'value' => count( $messages ), 'icon' => 'fa-solid fa-message', 'class' => 'secondary' ] ],
                                [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Teaser Experiences', 'subscriptionpro' ), 'value' => $teaser_rules, 'icon' => 'fa-solid fa-eye-low-vision', 'class' => $teaser_rules > 0 ? 'info' : 'secondary' ] ],
                                [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Archive Hiding', 'subscriptionpro' ), 'value' => $this->settings->get_option( 'content_access_hide_from_archives', true ) ? __( 'Enabled', 'subscriptionpro' ) : __( 'Disabled', 'subscriptionpro' ), 'icon' => 'fa-solid fa-folder-tree', 'class' => $this->settings->get_option( 'content_access_hide_from_archives', true ) ? 'success' : 'warning' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Live Rules', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-table-list',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 8,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Rule Registry', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-filter-circle-dollar',
                                        'data'  => [
                                            [
                                                'type'        => 'data-table',
                                                'id'          => 'subscriptionpro-content-access-rules-table',
                                                'columns'     => [
                                                    'name'         => [ 'title' => __( 'Rule', 'subscriptionpro' ) ],
                                                    'content_type' => [ 'title' => __( 'Type', 'subscriptionpro' ) ],
                                                    'restriction'  => [ 'title' => __( 'Restriction', 'subscriptionpro' ) ],
                                                    'priority'     => [ 'title' => __( 'Priority', 'subscriptionpro' ) ],
                                                    'status'       => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                    'actions'      => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                                ],
                                                'data'        => $table_rows,
                                                'searchable'  => false,
                                                'pagination'  => [ 'enabled' => false ],
                                                'empty_state' => [ 'title' => __( 'No access rules exist yet.', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Implementation Notes', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-compass',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Full mode replaces the post body with your access message or redirects when a URL is supplied.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Teaser mode shows a trimmed preview plus a CTA block rendered from the selected message template.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use the block or shortcode to gate only part of a page when full post-level locking is too broad.', 'subscriptionpro' ) ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function build_rule_action_button( int $rule_id, bool $is_active ): array {
        $label = $is_active ? __( 'Disable', 'subscriptionpro' ) : __( 'Enable', 'subscriptionpro' );

        return $this->row_actions(
            [
                $this->create_ajax_button(
                    $label,
                    'subscriptionpro_toggle_access_rule',
                    [ 'rule_id' => $rule_id ],
                    'secondary',
                    'fa-solid fa-toggle-on'
                ),
            ]
        );
    }
}
