<?php
/**
 * Billing plans page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PlansPage extends BasePage {

    private PlansTable $plans;

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
        $this->plans             = new PlansTable();
    }

    public function get_scheme( $context ): array {
        $editing_id = isset( $_GET['plan_id'] ) ? absint( wp_unslash( (string) $_GET['plan_id'] ) ) : 0;
        $editing    = $editing_id > 0 ? $this->plans->find( $editing_id ) : null;
        $plans      = $this->plans->find_where( [], 300, 0 );
        $features   = $editing && ! empty( $editing['metadata']['features'] ) && is_array( $editing['metadata']['features'] )
            ? implode( "\n", $editing['metadata']['features'] )
            : '';
        $active_count = 0;
        $trial_count  = 0;
        $active_tab   = $editing ? 'editor' : 'library';

        foreach ( $plans as $plan ) {
            if ( ! empty( $plan['is_active'] ) ) {
                ++$active_count;
            }

            if ( ! empty( $plan['trial_days'] ) ) {
                ++$trial_count;
            }
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-billing-plans',
            'page_slug' => 'plans',
            'class'     => 'subscriptionpro-billing-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Plans', 'subscriptionpro' ),
                'subtitle' => __( 'Create, edit, reorder, duplicate, and toggle subscription plans with the shared admin shell.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-cubes-stacked',
                'actions'  => [
                    $this->create_url_button( __( 'New Plan', 'subscriptionpro' ), $this->get_page_url( 'plans' ), 'primary', 'fa-solid fa-plus' ),
                    $this->create_url_button( __( 'Billing Settings', 'subscriptionpro' ), $this->get_page_url( 'billing-settings' ), 'secondary', 'fa-solid fa-sliders' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Plan Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Total Plans', 'subscriptionpro' ), 'value' => count( $plans ), 'icon' => 'fa-solid fa-cubes-stacked', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active Plans', 'subscriptionpro' ), 'value' => $active_count, 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'With Trials', 'subscriptionpro' ), 'value' => $trial_count, 'icon' => 'fa-solid fa-hourglass-start', 'class' => 'warning' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Editor Mode', 'subscriptionpro' ), 'value' => $editing ? __( 'Editing', 'subscriptionpro' ) : __( 'New Plan', 'subscriptionpro' ), 'icon' => 'fa-solid fa-pen-to-square', 'class' => 'secondary' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'       => 'tabs',
                    'active_tab' => $active_tab,
                    'tabs'       => [
                        'library' => [
                            'title' => __( 'Plan Library', 'subscriptionpro' ),
                            'icon'  => 'fa-regular fa-id-card',
                            'badge' => count( $plans ),
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Available Plans', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-table-cells-large',
                                    'class' => 'subscriptionpro-billing-plan-library-card',
                                    'data'  => [
                                        [
                                            'type'       => 'alert-box',
                                            'alert_type' => 'info',
                                            'title'      => __( 'Start Here', 'subscriptionpro' ),
                                            'message'    => __( 'Review your available plans first, then move to the Create Plan tab when you want to add or edit an offer. Use Plan Order when merchandising needs to change.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'       => 'data-table',
                                            'id'         => 'subscriptionpro-billing-plan-library',
                                            'title'      => __( 'Plan Library', 'subscriptionpro' ),
                                            'columns'    => [
                                                'name'    => [ 'title' => __( 'Plan', 'subscriptionpro' ) ],
                                                'billing' => [ 'title' => __( 'Pricing', 'subscriptionpro' ) ],
                                                'trial'   => [ 'title' => __( 'Trial', 'subscriptionpro' ) ],
                                                'status'  => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'actions' => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                            ],
                                            'data'       => $this->build_rows( $plans ),
                                            'searchable' => true,
                                            'search_placeholder' => __( 'Search plans by name, slug, currency, billing period, or status…', 'subscriptionpro' ),
                                            'pagination' => [ 'enabled' => count( $plans ) > 10, 'page_size' => 10 ],
                                            'empty_state'=> [
                                                'title'       => __( 'No plans created yet.', 'subscriptionpro' ),
                                                'description' => __( 'Create your first subscription plan to start powering checkout, billing, and pricing table modules.', 'subscriptionpro' ),
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'reorder' => [
                            'title' => __( 'Plan Order', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-sort',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Drag And Reorder', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-up-down-left-right',
                                    'data'  => [
                                        [ 'type' => 'html', 'content' => $this->render_reorder_table( $plans ) ],
                                    ],
                                ],
                            ],
                        ],
                        'editor'  => [
                            'title' => $editing ? __( 'Edit Plan', 'subscriptionpro' ) : __( 'Create Plan', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-pen-to-square',
                            'data'  => array_values(
                                array_filter(
                                    [
                                        $editing ? [
                                            'type'       => 'alert-box',
                                            'alert_type' => 'info',
                                            'title'      => __( 'Editing Existing Plan', 'subscriptionpro' ),
                                            'message'    => sprintf(
                                                /* translators: %s: plan name */
                                                __( 'You are editing %s. Save the form below to update the existing record.', 'subscriptionpro' ),
                                                (string) ( $editing['name'] ?? __( 'plan', 'subscriptionpro' ) )
                                            ),
                                        ] : [
                                            'type'       => 'alert-box',
                                            'alert_type' => 'info',
                                            'title'      => __( 'Create A New Plan', 'subscriptionpro' ),
                                            'message'    => __( 'Use this tab after you have reviewed the existing library. Keep the essentials clear first, then add trials, setup fees, and features if the offer needs them.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'    => 'grid',
                                            'columns' => 12,
                                            'gap'     => '20px',
                                            'items'   => [
                                                [
                                                    'span'      => 8,
                                                    'component' => [
                                                        'type'  => 'card',
                                                        'title' => $editing ? __( 'Plan Editor', 'subscriptionpro' ) : __( 'Create Plan', 'subscriptionpro' ),
                                                        'icon'  => 'fa-solid fa-pen-to-square',
                                                        'class' => 'subscriptionpro-billing-plan-editor-card',
                                                        'data'  => [
                                                            [ 'type' => 'html', 'content' => sprintf( '<input type="hidden" name="billing_plan_id" value="%d" />', (int) ( $editing['id'] ?? 0 ) ) ],
                                                            [ 'type' => 'text', 'name' => 'name', 'label' => __( 'Plan Name', 'subscriptionpro' ), 'value' => (string) ( $editing['name'] ?? '' ), 'required' => true ],
                                                            [ 'type' => 'text', 'name' => 'slug', 'label' => __( 'Plan Slug', 'subscriptionpro' ), 'value' => (string) ( $editing['slug'] ?? '' ), 'description' => __( 'Optional. Leave blank to generate the slug from the plan name automatically.', 'subscriptionpro' ) ],
                                                            [ 'type' => 'textarea', 'name' => 'description', 'label' => __( 'Description', 'subscriptionpro' ), 'value' => (string) ( $editing['description'] ?? '' ), 'rows' => 4 ],
                                                            [
                                                                'type'    => 'grid',
                                                                'columns' => 12,
                                                                'gap'     => '16px',
                                                                'class'   => 'subscriptionpro-billing-plan-pricing-grid',
                                                                'items'   => [
                                                                    [ 'span' => 6, 'component' => [ 'type' => 'number', 'name' => 'price', 'label' => __( 'Price', 'subscriptionpro' ), 'value' => (float) ( $editing['price'] ?? 0 ), 'step' => '0.01', 'min' => 0 ] ],
                                                                    [ 'span' => 6, 'component' => [ 'type' => 'text', 'name' => 'currency', 'label' => __( 'Currency', 'subscriptionpro' ), 'value' => (string) ( $editing['currency'] ?? 'USD' ), 'description' => __( 'Use the ISO code, for example USD, EUR, or INR.', 'subscriptionpro' ) ] ],
                                                                    [ 'span' => 6, 'component' => [ 'type' => 'select', 'name' => 'billing_interval', 'label' => __( 'Billing Interval', 'subscriptionpro' ), 'value' => (string) ( $editing['billing_interval'] ?? 'month' ), 'options' => [ [ 'value' => 'day', 'label' => __( 'Day', 'subscriptionpro' ) ], [ 'value' => 'week', 'label' => __( 'Week', 'subscriptionpro' ) ], [ 'value' => 'month', 'label' => __( 'Month', 'subscriptionpro' ) ], [ 'value' => 'year', 'label' => __( 'Year', 'subscriptionpro' ) ] ] ] ],
                                                                    [ 'span' => 6, 'component' => [ 'type' => 'number', 'name' => 'billing_interval_count', 'label' => __( 'Interval Count', 'subscriptionpro' ), 'value' => (int) ( $editing['billing_interval_count'] ?? 1 ), 'min' => 1, 'step' => 1 ] ],
                                                                    [ 'span' => 6, 'component' => [ 'type' => 'number', 'name' => 'trial_days', 'label' => __( 'Trial Days', 'subscriptionpro' ), 'value' => (int) ( $editing['trial_days'] ?? 0 ), 'min' => 0, 'step' => 1 ] ],
                                                                    [ 'span' => 6, 'component' => [ 'type' => 'number', 'name' => 'setup_fee', 'label' => __( 'Setup Fee', 'subscriptionpro' ), 'value' => (float) ( $editing['setup_fee'] ?? 0 ), 'min' => 0, 'step' => '0.01' ] ],
                                                                    [ 'span' => 6, 'component' => [ 'type' => 'toggle', 'name' => 'is_active', 'label' => __( 'Plan is active', 'subscriptionpro' ), 'value' => ! isset( $editing['is_active'] ) || ! empty( $editing['is_active'] ) ] ],
                                                                ],
                                                            ],
                                                            [ 'type' => 'textarea', 'name' => 'features', 'label' => __( 'Features', 'subscriptionpro' ), 'value' => $features, 'rows' => 6, 'description' => __( 'Enter one feature per line. These are stored in plan metadata for pricing tables and checkout pages.', 'subscriptionpro' ) ],
                                                        ],
                                                    ],
                                                ],
                                                [
                                                    'span'      => 4,
                                                    'component' => [
                                                        'type'  => 'card',
                                                        'title' => __( 'Plan Design Notes', 'subscriptionpro' ),
                                                        'icon'  => 'fa-solid fa-lightbulb',
                                                        'class' => 'subscriptionpro-billing-plan-notes-card',
                                                        'data'  => [
                                                            [
                                                                'type'       => 'alert-box',
                                                                'alert_type' => 'info',
                                                                'title'      => __( 'Good Plan Hygiene', 'subscriptionpro' ),
                                                                'message'    => __( 'Keep naming simple, price in the smallest meaningful cadence, and only add setup fees or trials when they are part of the offer.', 'subscriptionpro' ),
                                                            ],
                                                            [
                                                                'type'  => 'list',
                                                                'items' => [
                                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use the description for internal clarity and pricing-table copy.', 'subscriptionpro' ) ],
                                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Leave the slug blank unless you need a very specific public identifier.', 'subscriptionpro' ) ],
                                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Feature lines appear in pricing and checkout experiences, so keep them short and customer-facing.', 'subscriptionpro' ) ],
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
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-billing-plan-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_billing_plan',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => $editing ? __( 'Update Plan', 'subscriptionpro' ) : __( 'Create Plan', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }

    private function build_rows( array $plans ): array {
        $rows = [];

        foreach ( $plans as $plan ) {
            $rows[] = [
                'name'    => [
                    'content' => esc_html( (string) $plan['name'] ) . '<br><small>' . esc_html( (string) $plan['slug'] ) . '</small>',
                    'class'   => 'subscriptionpro-billing-plan-name',
                ],
                'billing' => [
                    'content' => esc_html( sprintf( '%s %s', strtoupper( (string) ( $plan['currency'] ?? 'USD' ) ), number_format_i18n( (float) ( $plan['price'] ?? 0 ), 2 ) ) ),
                    'meta'    => esc_html(
                        sprintf(
                            /* translators: 1: interval count, 2: billing interval */
                            __( 'Every %1$d %2$s', 'subscriptionpro' ),
                            (int) ( $plan['billing_interval_count'] ?? 1 ),
                            (string) ( $plan['billing_interval'] ?? 'month' )
                        )
                    ),
                    'class'   => 'subscriptionpro-billing-plan-price',
                ],
                'trial'   => esc_html( sprintf( _n( '%d day', '%d days', (int) ( $plan['trial_days'] ?? 0 ), 'subscriptionpro' ), (int) ( $plan['trial_days'] ?? 0 ) ) ),
                'status'  => [
                    'content' => esc_html( ! empty( $plan['is_active'] ) ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ) ),
                    'class'   => ! empty( $plan['is_active'] ) ? 'success' : 'danger',
                ],
                'actions' => $this->row_actions( [
                    $this->create_url_button( __( 'Edit', 'subscriptionpro' ), $this->get_page_url( 'plans', [ 'plan_id' => (int) $plan['id'] ] ), 'secondary', 'fa-solid fa-pen-to-square' ),
                    $this->create_ajax_button( ! empty( $plan['is_active'] ) ? __( 'Deactivate', 'subscriptionpro' ) : __( 'Activate', 'subscriptionpro' ), 'subscriptionpro_billing_plan_action', [ 'plan_id' => (int) $plan['id'], 'billing_action' => 'toggle_active' ], 'secondary', 'fa-solid fa-rotate' ),
                    $this->create_ajax_button( __( 'Duplicate', 'subscriptionpro' ), 'subscriptionpro_billing_plan_action', [ 'plan_id' => (int) $plan['id'], 'billing_action' => 'duplicate' ], 'secondary', 'fa-regular fa-copy' ),
                ] ),
            ];
        }

        return $rows;
    }

    private function render_reorder_table( array $plans ): string {
        ob_start();
        ?>
        <p class="description"><?php esc_html_e( 'Drag plans to reorder them. The billing admin script saves the new order immediately.', 'subscriptionpro' ); ?></p>
        <table class="widefat striped subscriptionpro-plan-sort-table">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Order', 'subscriptionpro' ); ?></th>
                    <th><?php esc_html_e( 'Plan', 'subscriptionpro' ); ?></th>
                    <th><?php esc_html_e( 'Price', 'subscriptionpro' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'subscriptionpro' ); ?></th>
                </tr>
            </thead>
            <tbody id="subscriptionpro-plan-sortable">
            <?php foreach ( $plans as $plan ) : ?>
                <tr data-plan-id="<?php echo esc_attr( (string) $plan['id'] ); ?>">
                    <td class="subscriptionpro-plan-drag">☰</td>
                    <td><?php echo esc_html( (string) $plan['name'] ); ?></td>
                    <td><?php echo esc_html( sprintf( '%s %s', strtoupper( (string) ( $plan['currency'] ?? 'USD' ) ), number_format_i18n( (float) ( $plan['price'] ?? 0 ), 2 ) ) ); ?></td>
                    <td><?php echo esc_html( ! empty( $plan['is_active'] ) ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ) ); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php

        return (string) ob_get_clean();
    }
}
