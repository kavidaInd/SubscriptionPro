<?php
/**
 * Affiliates admin page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\affiliate_system\db\AffiliatesTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliatesPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode          = $this->is_soft_gated_module_preview( 'affiliate_system' );
        $table                 = new AffiliatesTable();
        $affiliates            = $preview_mode ? [] : $table->find_where( [], 200, 0 );
        $selected_affiliate_id = isset( $_GET['affiliate_id'] ) ? absint( wp_unslash( (string) $_GET['affiliate_id'] ) ) : 0;
        $selected_affiliate    = ! $preview_mode && $selected_affiliate_id > 0 ? $table->find( $selected_affiliate_id ) : null;
        $user_options          = $preview_mode ? [
            [ 'value' => '0', 'label' => __( 'Preview mode only', 'subscriptionpro' ) ],
        ] : $this->user_options();

        if ( ! $selected_affiliate ) {
            $selected_affiliate = [
                'id'              => 0,
                'user_id'         => 0,
                'referral_code'   => '',
                'status'          => 'pending',
                'commission_type' => $this->settings->get_option( 'affiliate_default_commission_type', 'percentage' ),
                'commission_rate' => (float) $this->settings->get_option( 'affiliate_default_commission_rate', 20 ),
                'cookie_days'     => (int) $this->settings->get_option( 'affiliate_cookie_days', 30 ),
                'payout_email'    => '',
            ];
        }

        $rows = [];

        if ( $preview_mode ) {
            $rows = [
                [
                    'user'    => 'Alex Johnson (alex@example.com)',
                    'code'    => 'alexgrowth',
                    'status'  => [ 'content' => __( 'Active', 'subscriptionpro' ), 'class' => 'success' ],
                    'rate'    => '20%',
                    'unpaid'  => '$420.00',
                    'actions' => '—',
                ],
                [
                    'user'    => 'Priya Shah (priya@example.com)',
                    'code'    => 'priyamedia',
                    'status'  => [ 'content' => __( 'Pending', 'subscriptionpro' ), 'class' => 'warning' ],
                    'rate'    => '15%',
                    'unpaid'  => '$120.00',
                    'actions' => '—',
                ],
            ];
        }

        foreach ( $affiliates as $affiliate ) {
            $user = ! empty( $affiliate['user_id'] ) ? get_userdata( (int) $affiliate['user_id'] ) : null;
            $rows[] = [
                'user'      => esc_html( $user ? $user->display_name . ' (' . $user->user_email . ')' : __( 'Unknown user', 'subscriptionpro' ) ),
                'code'      => esc_html( (string) $affiliate['referral_code'] ),
                'status'    => [
                    'content' => esc_html( ucfirst( (string) ( $affiliate['status'] ?? 'pending' ) ) ),
                    'class'   => 'active' === (string) ( $affiliate['status'] ?? '' ) ? 'success' : 'warning',
                ],
                'rate'      => esc_html( (string) $affiliate['commission_rate'] . ( 'flat' === (string) $affiliate['commission_type'] ? ' flat' : '%' ) ),
                'unpaid'    => esc_html( '$' . number_format_i18n( (float) ( $affiliate['total_unpaid'] ?? 0 ), 2 ) ),
                'actions'   => $this->build_row_actions( (int) $affiliate['id'], (string) $affiliate['status'] ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-affiliates-page',
            'page_slug' => 'affiliate-partners',
            'class'     => 'subscriptionpro-affiliate-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Affiliate Partners', 'subscriptionpro' ),
                'subtitle' => __( 'Approve or suspend partners, assign referral codes, and override commission settings for high-value relationships.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-users',
            ],
            'data'      => array_values(
                array_filter(
                    [
                        $preview_mode ? [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                            'message'    => __( 'This partner registry is showing sample affiliate records. Upgrade your license to unlock live partner management.', 'subscriptionpro' ),
                        ] : null,
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'editor' => [
                            'title' => __( 'Partner Editor', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-user-pen',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Affiliate Profile', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-user-gear',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Partner Details', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-id-card',
                                            'data'  => [
                                                [ 'type' => 'html', 'content' => '<input type="hidden" name="affiliate_id" value="' . esc_attr( (string) (int) $selected_affiliate['id'] ) . '">' ],
                                                [ 'type' => 'select', 'name' => 'user_id', 'label' => __( 'WordPress User', 'subscriptionpro' ), 'value' => (string) (int) $selected_affiliate['user_id'], 'options' => $user_options, 'required' => true ],
                                                [ 'type' => 'text', 'name' => 'referral_code', 'label' => __( 'Referral Code', 'subscriptionpro' ), 'value' => (string) $selected_affiliate['referral_code'], 'description' => __( 'Leave blank to generate a unique referral code from the selected user automatically.', 'subscriptionpro' ) ],
                                                [ 'type' => 'radio', 'name' => 'status', 'label' => __( 'Status', 'subscriptionpro' ), 'value' => (string) $selected_affiliate['status'], 'inline' => true, 'options' => [ [ 'value' => 'pending', 'label' => __( 'Pending', 'subscriptionpro' ) ], [ 'value' => 'active', 'label' => __( 'Active', 'subscriptionpro' ) ], [ 'value' => 'suspended', 'label' => __( 'Suspended', 'subscriptionpro' ) ] ] ],
                                                [ 'type' => 'radio', 'name' => 'commission_type', 'label' => __( 'Commission Type', 'subscriptionpro' ), 'value' => (string) $selected_affiliate['commission_type'], 'inline' => true, 'options' => [ [ 'value' => 'percentage', 'label' => __( 'Percentage', 'subscriptionpro' ) ], [ 'value' => 'flat', 'label' => __( 'Flat', 'subscriptionpro' ) ] ] ],
                                                [ 'type' => 'number', 'name' => 'commission_rate', 'label' => __( 'Commission Rate', 'subscriptionpro' ), 'value' => (float) $selected_affiliate['commission_rate'], 'step' => 0.01, 'min' => 0 ],
                                                [ 'type' => 'number', 'name' => 'cookie_days', 'label' => __( 'Cookie Duration (days)', 'subscriptionpro' ), 'value' => (int) $selected_affiliate['cookie_days'], 'step' => 1, 'min' => 1 ],
                                                [ 'type' => 'text', 'name' => 'payout_email', 'label' => __( 'Payout Email', 'subscriptionpro' ), 'value' => (string) $selected_affiliate['payout_email'] ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'registry' => [
                            'title' => __( 'Partner Registry', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'All Affiliates', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-users',
                                    'data'  => [
                                        [
                                            'type'       => 'data-table',
                                            'id'         => 'subscriptionpro-affiliate-partners-table',
                                            'columns'    => [
                                                'user'    => [ 'title' => __( 'Affiliate', 'subscriptionpro' ) ],
                                                'code'    => [ 'title' => __( 'Referral Code', 'subscriptionpro' ) ],
                                                'status'  => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'rate'    => [ 'title' => __( 'Rate', 'subscriptionpro' ) ],
                                                'unpaid'  => [ 'title' => __( 'Unpaid', 'subscriptionpro' ) ],
                                                'actions' => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $rows,
                                            'searchable' => false,
                                            'pagination' => [ 'enabled' => false ],
                                            'empty_state'=> [ 'title' => __( 'No affiliates have been created yet.', 'subscriptionpro' ) ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                    ]
                )
            ),
            'form'      => [
                'enable' => ! $preview_mode,
                'id'     => 'subscriptionpro-affiliate-partner-form',
                'ajax'   => ! $preview_mode,
                'action' => 'subscriptionpro_save_affiliate_partner',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Affiliate Partner', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }

    private function user_options(): array {
        $options = [];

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

    private function build_row_actions( int $affiliate_id, string $status ): array {
        $toggle_label = 'active' === $status ? __( 'Suspend', 'subscriptionpro' ) : __( 'Approve', 'subscriptionpro' );

        return $this->row_actions(
            [
                $this->create_url_button(
                    __( 'Edit', 'subscriptionpro' ),
                    $this->get_page_url( 'affiliate-partners', [ 'affiliate_id' => $affiliate_id ] ),
                    'secondary',
                    'fa-solid fa-pen-to-square'
                ),
                $this->create_ajax_button(
                    $toggle_label,
                    'subscriptionpro_toggle_affiliate_status',
                    [ 'affiliate_id' => $affiliate_id ],
                    'secondary',
                    'fa-solid fa-toggle-on'
                ),
            ]
        );
    }
}
