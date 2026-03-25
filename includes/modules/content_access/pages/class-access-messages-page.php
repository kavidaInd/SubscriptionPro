<?php
/**
 * Access messages admin page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\content_access\db\AccessMessagesTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AccessMessagesPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $messages_table      = new AccessMessagesTable();
        $messages            = $messages_table->find_where( [], 200, 0 );
        $selected_message_id = isset( $_GET['message_id'] ) ? absint( wp_unslash( (string) $_GET['message_id'] ) ) : 0;
        $selected_message    = $selected_message_id > 0 ? $messages_table->find( $selected_message_id ) : null;

        if ( ! $selected_message ) {
            $selected_message = [
                'id'              => 0,
                'name'            => '',
                'body_html'       => '<div class="subscriptionpro-content-access-message"><h3>This content is for subscribers</h3><p>Unlock premium articles and resources by upgrading your plan.</p><p><a class="subscriptionpro-content-access-button" href="{{cta_url}}">View Plans</a></p></div>',
                'cta_button_text' => 'View Plans',
                'cta_button_url'  => home_url( '/pricing/' ),
                'is_active'       => true,
            ];
        }

        $table_rows = [];

        foreach ( $messages as $message ) {
            $table_rows[] = [
                'name'   => esc_html( (string) $message['name'] ),
                'status' => [
                    'content' => ! empty( $message['is_active'] ) ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ),
                    'class'   => ! empty( $message['is_active'] ) ? 'success' : 'warning',
                ],
                'cta'    => esc_html( (string) ( $message['cta_button_text'] ?: __( 'No CTA label', 'subscriptionpro' ) ) ),
                'edit'   => $this->row_actions(
                    [
                        $this->create_url_button(
                            __( 'Edit', 'subscriptionpro' ),
                            $this->get_page_url( 'access-messages', [ 'message_id' => (int) $message['id'] ] ),
                            'secondary',
                            'fa-solid fa-pen-to-square'
                        ),
                    ]
                ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-access-messages',
            'page_slug' => 'access-messages',
            'class'     => 'subscriptionpro-content-access-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Access Messages', 'subscriptionpro' ),
                'subtitle' => __( 'Edit the locked-content message, CTA text, and destination URL used by teaser and full restriction experiences.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-message',
                'actions'  => [
                    $this->create_url_button( __( 'New Message', 'subscriptionpro' ), $this->get_page_url( 'access-messages' ), 'secondary', 'fa-solid fa-plus' ),
                ],
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'editor' => [
                            'title' => __( 'Template Editor', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-pen-to-square',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Message Builder', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-message',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Template Content', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-file-pen',
                                            'data'  => [
                                                [ 'type' => 'html', 'content' => '<input type="hidden" name="message_id" value="' . esc_attr( (string) (int) $selected_message['id'] ) . '">' ],
                                                [ 'type' => 'text', 'name' => 'name', 'label' => __( 'Template Name', 'subscriptionpro' ), 'value' => (string) $selected_message['name'], 'required' => true ],
                                                [ 'type' => 'textarea', 'name' => 'body_html', 'label' => __( 'Body HTML', 'subscriptionpro' ), 'value' => (string) $selected_message['body_html'], 'rows' => 12, 'description' => __( 'Available placeholders: {{plan_name}}, {{price}}, {{cta_url}}.', 'subscriptionpro' ) ],
                                                [ 'type' => 'text', 'name' => 'cta_button_text', 'label' => __( 'CTA Button Text', 'subscriptionpro' ), 'value' => (string) $selected_message['cta_button_text'] ],
                                                [ 'type' => 'text', 'name' => 'cta_button_url', 'label' => __( 'CTA Button URL', 'subscriptionpro' ), 'value' => (string) $selected_message['cta_button_url'] ],
                                                [ 'type' => 'toggle', 'name' => 'is_active', 'label' => __( 'Template Active', 'subscriptionpro' ), 'value' => ! empty( $selected_message['is_active'] ) ],
                                            ],
                                        ],
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Preview Workspace', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-eye',
                                            'data'  => [
                                                [
                                                    'type'      => 'button-group',
                                                    'alignment' => 'left',
                                                    'buttons'   => [
                                                        [
                                                            'type'         => 'button',
                                                            'text'         => __( 'Generate Preview', 'subscriptionpro' ),
                                                            'button_style' => 'secondary',
                                                            'icon'         => 'fa-solid fa-wand-magic-sparkles',
                                                            'data'         => [
                                                                'content-access-preview-button' => 'true',
                                                            ],
                                                        ],
                                                    ],
                                                ],
                                                [ 'type' => 'html', 'content' => '<div class="subscriptionpro-content-access-preview-frame" data-content-access-preview-frame></div>' ],
                                                [ 'type' => 'list', 'items' => [ [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Preview uses sample values for plan name, price, and CTA URL.', 'subscriptionpro' ) ], [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Keep CTA markup in the template if you want fully custom buttons and layout.', 'subscriptionpro' ) ] ] ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'registry' => [
                            'title' => __( 'Template Registry', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Saved Templates', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-layer-group',
                                    'data'  => [
                                        [
                                            'type'       => 'data-table',
                                            'id'         => 'subscriptionpro-access-message-registry',
                                            'title'      => __( 'Saved Templates', 'subscriptionpro' ),
                                            'columns'    => [
                                                'name'   => [ 'title' => __( 'Template', 'subscriptionpro' ) ],
                                                'status' => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'cta'    => [ 'title' => __( 'CTA Label', 'subscriptionpro' ) ],
                                                'edit'   => [ 'title' => __( 'Edit', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $table_rows,
                                            'searchable' => true,
                                            'search_placeholder' => __( 'Search templates, CTA labels, or statuses…', 'subscriptionpro' ),
                                            'pagination' => [ 'enabled' => count( $table_rows ) > 10, 'page_size' => 10 ],
                                            'empty_state'=> [
                                                'title'       => __( 'No access message templates have been created yet.', 'subscriptionpro' ),
                                                'description' => __( 'Build reusable locked-content messages here so rules can reference them consistently.', 'subscriptionpro' ),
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
                'id'     => 'subscriptionpro-access-messages-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_access_message',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Access Message', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
