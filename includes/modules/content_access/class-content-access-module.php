<?php
/**
 * Content access module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access;

use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\content_access\ajax\ContentAccessAjax;
use SubscriptionPro\modules\content_access\blocks\ContentGateBlock;
use SubscriptionPro\modules\content_access\db\AccessMessagesTable;
use SubscriptionPro\modules\content_access\db\AccessRulesTable;
use SubscriptionPro\modules\content_access\pages\AccessMessagesPage;
use SubscriptionPro\modules\content_access\pages\AccessRulesPage;
use SubscriptionPro\modules\content_access\pages\ContentAccessDashboard;
use SubscriptionPro\modules\content_access\schema\ContentAccessSchema;
use SubscriptionPro\modules\core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ContentAccessModule extends AbstractModule {

    private ?AccessRuleEvaluator $evaluator = null;

    private ?ContentRestrictor $restrictor = null;

    private ?ContentGateBlock $block = null;

    private ?ContentAccessDashboard $dashboard_page = null;

    private ?AccessRulesPage $rules_page = null;

    private ?AccessMessagesPage $messages_page = null;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->plugin->settings->register_module_prefix( 'content_access_', 'content_access' );
    }

    public function get_id(): string {
        return 'content_access';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new ContentAccessSchema() );
        }

        if ( method_exists( $this->plugin->settings, 'register_settings_schema' ) ) {
            $this->plugin->settings->register_settings_schema( 'content_access', 'content_access_', $this->get_settings_schema() );
        }

        add_filter( 'the_content', [ $this->get_restrictor(), 'restrict_content' ], 99 );
        add_action( 'template_redirect', [ $this, 'maybe_handle_full_restriction_redirect' ], 20 );
        add_action( 'pre_get_posts', [ $this, 'exclude_restricted_posts_from_archives' ] );
        add_action( 'init', [ $this, 'register_shortcodes_and_blocks' ] );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 110, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'add_meta_boxes', [ $this, 'register_editor_meta_boxes' ] );
        add_action( 'save_post', [ $this, 'save_editor_meta_box' ], 10, 2 );

        ( new ContentAccessAjax( $this->plugin ) )->register();
    }

    public function register_shortcodes_and_blocks(): void {
        add_shortcode( 'subscriptionpro_gate', [ $this->get_block(), 'render_shortcode' ] );
        add_shortcode( 'subscriptionpro_drip_countdown', [ $this, 'render_drip_countdown_shortcode' ] );
        $this->get_block()->register();
    }

    public function render_drip_countdown_shortcode( array $atts ): string {
        $atts = shortcode_atts(
            [
                'content_id'   => 0,
                'content_type' => '',
            ],
            $atts,
            'subscriptionpro_drip_countdown'
        );

        $content_id = absint( $atts['content_id'] );
        $content_type = sanitize_key( (string) $atts['content_type'] );

        if ( $content_id <= 0 && is_singular() ) {
            $post = get_post();

            if ( $post ) {
                $content_id   = (int) $post->ID;
                $content_type = (string) $post->post_type;
            }
        }

        if ( $content_id <= 0 || '' === $content_type ) {
            return '';
        }

        $details = $this->get_evaluator()->get_drip_unlock_details( $content_id, $content_type, get_current_user_id() );

        if ( ! is_array( $details ) ) {
            return '';
        }

        $unlock_label = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( (string) $details['unlock_at'] ) );
        $days_label   = max( 1, (int) ( $details['days_remaining'] ?? 0 ) );

        ob_start();
        ?>
        <div class="subscriptionpro-drip-countdown" data-unlock-at="<?php echo esc_attr( (string) $details['unlock_at'] ); ?>">
            <strong><?php esc_html_e( 'Content unlock countdown', 'subscriptionpro' ); ?></strong>
            <p>
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: 1: number of days, 2: unlock date */
                        __( 'This content unlocks in approximately %1$d day(s), on %2$s.', 'subscriptionpro' ),
                        $days_label,
                        $unlock_label
                    )
                );
                ?>
            </p>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    public function maybe_handle_full_restriction_redirect(): void {
        if ( ! is_singular() || is_admin() ) {
            return;
        }

        $post = get_post();
        if ( ! $post ) {
            return;
        }

        $this->get_restrictor()->maybe_redirect_for_full_restriction( (int) $post->ID );
    }

    public function exclude_restricted_posts_from_archives( \WP_Query $query ): void {
        if ( is_admin() || ! $query->is_main_query() || $query->is_singular() ) {
            return;
        }

        $this->get_restrictor()->exclude_restricted_posts_from_query( $query );
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'content-access-dashboard',
                'page_title'      => __( 'Content Access', 'subscriptionpro' ),
                'menu_title'      => __( 'Content Access', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->dashboard_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 120,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-lock',
            ],
            [
                'id'              => 'access-rules',
                'page_title'      => __( 'Access Rules', 'subscriptionpro' ),
                'menu_title'      => __( 'Rules', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->rules_page(), 'get_scheme' ],
                'parent_id'       => 'content-access-dashboard',
                'priority'        => 121,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-filter-circle-dollar',
            ],
            [
                'id'              => 'access-messages',
                'page_title'      => __( 'Access Messages', 'subscriptionpro' ),
                'menu_title'      => __( 'Messages', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->messages_page(), 'get_scheme' ],
                'parent_id'       => 'content-access-dashboard',
                'priority'        => 122,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-message',
            ],
        ];

        foreach ( $pages as $page ) {
            $admin->register_page( $page );
        }
    }

    public function register_editor_meta_boxes(): void {
        foreach ( [ 'post', 'page' ] as $post_type ) {
            add_meta_box(
                'subscriptionpro-content-access',
                __( 'Paid Content Access', 'subscriptionpro' ),
                [ $this, 'render_editor_meta_box' ],
                $post_type,
                'side',
                'high'
            );
        }
    }

    public function render_editor_meta_box( \WP_Post $post ): void {
        $rule                = $this->get_editor_rule_for_post( (int) $post->ID, (string) $post->post_type );
        $plans               = ( new PlansTable() )->find_where( [], 200, 0 );
        $messages            = ( new AccessMessagesTable() )->find_where( [ 'is_active' => 1 ], 200, 0 );
        $selected_plan_ids   = array_values( array_filter( array_map( 'absint', (array) ( $rule['plan_ids'] ?? [] ) ) ) );
        $metadata            = is_array( $rule['metadata'] ?? null ) ? $rule['metadata'] : [];
        $drip_delay_days     = isset( $metadata['drip_delay_days'] ) ? max( 0, (int) $metadata['drip_delay_days'] ) : 0;
        $default_template_id = (int) $this->plugin->settings->get_option( 'content_access_default_message_template', 0 );

        wp_nonce_field( 'subscriptionpro_content_access_meta_box', 'subscriptionpro_content_access_meta_box_nonce' );

        echo '<input type="hidden" name="subscriptionpro_content_access_rule_id" value="' . esc_attr( (string) ( $rule['id'] ?? 0 ) ) . '" />';
        echo '<p><label><input type="checkbox" name="subscriptionpro_content_access_enabled" value="1" ' . checked( ! empty( $rule ), true, false ) . ' /> ' . esc_html__( 'This post is paid / restricted content', 'subscriptionpro' ) . '</label></p>';
        echo '<p class="description">' . esc_html__( 'Manage access here while editing the content. The central Content Access screens are still available for bulk management.', 'subscriptionpro' ) . '</p>';

        echo '<p><strong>' . esc_html__( 'Allowed Plans', 'subscriptionpro' ) . '</strong></p>';
        echo '<div style="max-height:140px;overflow:auto;border:1px solid #dcdcde;border-radius:4px;padding:8px;background:#fff;">';

        if ( empty( $plans ) ) {
            echo '<p class="description" style="margin:0;">' . esc_html__( 'No billing plans are available yet.', 'subscriptionpro' ) . '</p>';
        } else {
            foreach ( $plans as $plan ) {
                $plan_id = (int) ( $plan['id'] ?? 0 );
                echo '<label style="display:block;margin:0 0 6px;">';
                echo '<input type="checkbox" name="subscriptionpro_content_access_plan_ids[]" value="' . esc_attr( (string) $plan_id ) . '" ' . checked( in_array( $plan_id, $selected_plan_ids, true ), true, false ) . ' /> ';
                echo esc_html( (string) ( $plan['name'] ?? '' ) );
                echo '</label>';
            }
        }

        echo '</div>';

        echo '<p style="margin-top:12px;"><label for="subscriptionpro_content_access_restriction_type"><strong>' . esc_html__( 'Restriction Type', 'subscriptionpro' ) . '</strong></label></p>';
        echo '<select id="subscriptionpro_content_access_restriction_type" name="subscriptionpro_content_access_restriction_type" style="width:100%;">';

        foreach ( [
            'full'         => __( 'Full Lock', 'subscriptionpro' ),
            'teaser'       => __( 'Teaser', 'subscriptionpro' ),
            'excerpt_only' => __( 'Excerpt Only', 'subscriptionpro' ),
        ] as $value => $label ) {
            echo '<option value="' . esc_attr( $value ) . '" ' . selected( (string) ( $rule['restriction_type'] ?? 'full' ), $value, false ) . '>' . esc_html( $label ) . '</option>';
        }

        echo '</select>';

        echo '<p style="margin-top:12px;"><label for="subscriptionpro_content_access_teaser_length"><strong>' . esc_html__( 'Teaser Length', 'subscriptionpro' ) . '</strong></label></p>';
        echo '<input type="number" min="0" step="1" id="subscriptionpro_content_access_teaser_length" name="subscriptionpro_content_access_teaser_length" value="' . esc_attr( (string) ( $rule['teaser_length'] ?? 220 ) ) . '" style="width:100%;" />';

        echo '<p style="margin-top:12px;"><label for="subscriptionpro_content_access_message_template_id"><strong>' . esc_html__( 'Access Message', 'subscriptionpro' ) . '</strong></label></p>';
        echo '<select id="subscriptionpro_content_access_message_template_id" name="subscriptionpro_content_access_message_template_id" style="width:100%;">';
        echo '<option value="0">' . esc_html__( 'Use default message', 'subscriptionpro' ) . '</option>';

        foreach ( $messages as $message ) {
            $message_id = (int) ( $message['id'] ?? 0 );
            echo '<option value="' . esc_attr( (string) $message_id ) . '" ' . selected( (int) ( $rule['message_template_id'] ?? $default_template_id ), $message_id, false ) . '>' . esc_html( (string) ( $message['name'] ?? '' ) ) . '</option>';
        }

        echo '</select>';

        echo '<p style="margin-top:12px;"><label for="subscriptionpro_content_access_redirect_url"><strong>' . esc_html__( 'Redirect URL', 'subscriptionpro' ) . '</strong></label></p>';
        echo '<input type="url" id="subscriptionpro_content_access_redirect_url" name="subscriptionpro_content_access_redirect_url" value="' . esc_attr( (string) ( $rule['redirect_url'] ?? '' ) ) . '" style="width:100%;" />';

        echo '<p style="margin-top:12px;"><label for="subscriptionpro_content_access_drip_delay_days"><strong>' . esc_html__( 'Drip Delay (days)', 'subscriptionpro' ) . '</strong></label></p>';
        echo '<input type="number" min="0" step="1" id="subscriptionpro_content_access_drip_delay_days" name="subscriptionpro_content_access_drip_delay_days" value="' . esc_attr( (string) $drip_delay_days ) . '" style="width:100%;" />';

        echo '<p class="description" style="margin-top:12px;">' . esc_html__( 'If disabled, any editor-managed paid-content rule for this post/page will be removed on save.', 'subscriptionpro' ) . '</p>';
    }

    public function save_editor_meta_box( int $post_id, \WP_Post $post ): void {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }

        if ( ! in_array( $post->post_type, [ 'post', 'page' ], true ) ) {
            return;
        }

        if ( ! isset( $_POST['subscriptionpro_content_access_meta_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['subscriptionpro_content_access_meta_box_nonce'] ) ), 'subscriptionpro_content_access_meta_box' ) ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $rules   = new AccessRulesTable();
        $enabled = ! empty( $_POST['subscriptionpro_content_access_enabled'] );
        $rule_id = isset( $_POST['subscriptionpro_content_access_rule_id'] ) ? absint( wp_unslash( (string) $_POST['subscriptionpro_content_access_rule_id'] ) ) : 0;
        $rule    = $rule_id > 0 ? $rules->find( $rule_id ) : $this->get_editor_rule_for_post( $post_id, (string) $post->post_type );
        $rule_id = (int) ( $rule['id'] ?? 0 );

        if ( ! $enabled ) {
            if ( $rule_id > 0 ) {
                $rules->delete( $rule_id );
            }

            delete_post_meta( $post_id, '_subscriptionpro_content_access_rule_id' );
            return;
        }

        $plan_ids = isset( $_POST['subscriptionpro_content_access_plan_ids'] ) ? wp_unslash( $_POST['subscriptionpro_content_access_plan_ids'] ) : [];
        $data     = [
            'name'                => sprintf(
                /* translators: %s: post title */
                __( 'Editor Rule: %s', 'subscriptionpro' ),
                get_the_title( $post_id ) ?: __( '(untitled)', 'subscriptionpro' )
            ),
            'content_type'        => sanitize_key( (string) $post->post_type ),
            'content_ids'         => [ $post_id ],
            'plan_ids'            => array_values( array_filter( array_map( 'absint', is_array( $plan_ids ) ? $plan_ids : [] ) ) ),
            'restriction_type'    => isset( $_POST['subscriptionpro_content_access_restriction_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['subscriptionpro_content_access_restriction_type'] ) ) : 'full',
            'message_template_id' => isset( $_POST['subscriptionpro_content_access_message_template_id'] ) ? absint( wp_unslash( (string) $_POST['subscriptionpro_content_access_message_template_id'] ) ) : 0,
            'redirect_url'        => isset( $_POST['subscriptionpro_content_access_redirect_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['subscriptionpro_content_access_redirect_url'] ) ) : '',
            'teaser_length'       => isset( $_POST['subscriptionpro_content_access_teaser_length'] ) ? max( 0, (int) wp_unslash( (string) $_POST['subscriptionpro_content_access_teaser_length'] ) ) : 220,
            'priority'            => 10,
            'is_active'           => 1,
            'metadata'            => [
                'editor_managed'   => true,
                'editor_post_id'   => $post_id,
                'drip_delay_days'  => isset( $_POST['subscriptionpro_content_access_drip_delay_days'] ) ? max( 0, (int) wp_unslash( (string) $_POST['subscriptionpro_content_access_drip_delay_days'] ) ) : 0,
            ],
            'updated_at'          => current_time( 'mysql' ),
        ];

        if ( $rule_id > 0 ) {
            $rules->update( $rule_id, $data );
        } else {
            $data['created_at'] = current_time( 'mysql' );
            $rule_id            = (int) $rules->insert( $data );
        }

        update_post_meta( $post_id, '_subscriptionpro_content_access_rule_id', $rule_id );
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'content-access-dashboard', 'access-rules', 'access-messages' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-content-access-admin',
            $module_url . 'assets/css/content-access-admin.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-content-access-admin',
            $module_url . 'assets/js/content-access-admin.js',
            [ 'jquery', 'subscriptionpro-core', 'subscriptionpro-managers' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );

        wp_localize_script(
            'subscriptionpro-content-access-admin',
            'subscriptionproContentAccess',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'subscriptionpro_admin_nonce' ),
            ]
        );
    }

    public function get_evaluator(): AccessRuleEvaluator {
        if ( null === $this->evaluator ) {
            $this->evaluator = new AccessRuleEvaluator( $this->plugin );
        }

        return $this->evaluator;
    }

    public function get_restrictor(): ContentRestrictor {
        if ( null === $this->restrictor ) {
            $this->restrictor = new ContentRestrictor( $this->plugin, $this->get_evaluator() );
        }

        return $this->restrictor;
    }

    public function get_block(): ContentGateBlock {
        if ( null === $this->block ) {
            $this->block = new ContentGateBlock( $this->plugin, $this->get_evaluator(), $this->get_restrictor() );
        }

        return $this->block;
    }

    private function dashboard_page(): ContentAccessDashboard {
        if ( null === $this->dashboard_page ) {
            $this->dashboard_page = new ContentAccessDashboard( $this->plugin );
        }

        return $this->dashboard_page;
    }

    private function rules_page(): AccessRulesPage {
        if ( null === $this->rules_page ) {
            $this->rules_page = new AccessRulesPage( $this->plugin );
        }

        return $this->rules_page;
    }

    private function messages_page(): AccessMessagesPage {
        if ( null === $this->messages_page ) {
            $this->messages_page = new AccessMessagesPage( $this->plugin );
        }

        return $this->messages_page;
    }

    private function get_settings_schema(): array {
        return [
            'content_access_enabled'                    => [ 'type' => 'bool', 'default' => true ],
            'content_access_hide_from_archives'         => [ 'type' => 'bool', 'default' => true ],
            'content_access_default_message_template'   => [ 'type' => 'int', 'default' => 0 ],
            'content_access_default_teaser_length'      => [ 'type' => 'int', 'default' => 220 ],
            'content_access_logged_out_redirect_url'    => [ 'type' => 'string', 'default' => '' ],
        ];
    }

    private function get_editor_rule_for_post( int $post_id, string $post_type ): ?array {
        $rules       = new AccessRulesTable();
        $stored_id   = absint( (string) get_post_meta( $post_id, '_subscriptionpro_content_access_rule_id', true ) );

        if ( $stored_id > 0 ) {
            $stored_rule = $rules->find( $stored_id );

            if ( $stored_rule ) {
                return $stored_rule;
            }
        }

        $candidates = $rules->find_where(
            [
                'content_type' => sanitize_key( $post_type ),
            ],
            300,
            0
        );

        foreach ( $candidates as $candidate ) {
            $content_ids = array_values( array_filter( array_map( 'absint', (array) ( $candidate['content_ids'] ?? [] ) ) ) );
            $metadata    = is_array( $candidate['metadata'] ?? null ) ? $candidate['metadata'] : [];

            if ( in_array( $post_id, $content_ids, true ) || (int) ( $metadata['editor_post_id'] ?? 0 ) === $post_id ) {
                return $candidate;
            }
        }

        return null;
    }
}
