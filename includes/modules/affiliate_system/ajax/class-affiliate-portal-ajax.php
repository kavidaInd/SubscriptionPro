<?php
/**
 * Affiliate portal AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\ajax;

use SubscriptionPro\modules\affiliate_system\db\AffiliateClicksTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliatePayoutsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliateReferralsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliatesTable;
use SubscriptionPro\modules\affiliate_system\AffiliatePayoutManager;
use SubscriptionPro\modules\core\AbstractAjaxHandler;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliatePortalAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_affiliate_get_stats'               => [ 'handler' => [ $this, 'handle_get_stats' ], 'cap' => 'read' ],
                'subscriptionpro_affiliate_get_referral_link'       => [ 'handler' => [ $this, 'handle_get_referral_link' ], 'cap' => 'read' ],
                'subscriptionpro_affiliate_get_payouts'             => [ 'handler' => [ $this, 'handle_get_payouts' ], 'cap' => 'read' ],
                'subscriptionpro_affiliate_request_payout'          => [ 'handler' => [ $this, 'handle_request_payout' ], 'cap' => 'read' ],
                'subscriptionpro_affiliate_get_marketing_materials' => [ 'handler' => [ $this, 'handle_get_marketing_materials' ], 'cap' => 'read' ],
                'subscriptionpro_save_affiliate_partner'            => [ 'handler' => [ $this, 'handle_save_affiliate_partner' ], 'cap' => 'manage_options' ],
                'subscriptionpro_toggle_affiliate_status'           => [ 'handler' => [ $this, 'handle_toggle_affiliate_status' ], 'cap' => 'manage_options' ],
                'subscriptionpro_approve_affiliate_referral'        => [ 'handler' => [ $this, 'handle_approve_affiliate_referral' ], 'cap' => 'manage_options' ],
                'subscriptionpro_process_affiliate_payouts'         => [ 'handler' => [ $this, 'handle_process_affiliate_payouts' ], 'cap' => 'manage_options' ],
                'subscriptionpro_save_affiliate_settings'           => [ 'handler' => [ $this, 'handle_save_affiliate_settings' ], 'cap' => 'manage_options' ],
            ]
        );
    }

    public function handle_save_affiliate_partner(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'affiliate_system', __( 'Affiliate System', 'subscriptionpro' ), __( 'save affiliate partners', 'subscriptionpro' ) );

        $table        = new AffiliatesTable();
        $affiliate_id = isset( $_POST['affiliate_id'] ) ? absint( wp_unslash( (string) $_POST['affiliate_id'] ) ) : 0;
        $user_id      = isset( $_POST['user_id'] ) ? absint( wp_unslash( (string) $_POST['user_id'] ) ) : 0;

        if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
            $this->send_error( __( 'Please select a valid WordPress user for this affiliate.', 'subscriptionpro' ), 422, 'invalid_user' );
        }

        $data         = [
            'user_id'         => $user_id,
            'referral_code'   => isset( $_POST['referral_code'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_POST['referral_code'] ) ) ) : '',
            'status'          => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( (string) $_POST['status'] ) ) : 'pending',
            'commission_type' => isset( $_POST['commission_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['commission_type'] ) ) : 'percentage',
            'commission_rate' => isset( $_POST['commission_rate'] ) ? (float) wp_unslash( (string) $_POST['commission_rate'] ) : 0,
            'cookie_days'     => isset( $_POST['cookie_days'] ) ? absint( wp_unslash( (string) $_POST['cookie_days'] ) ) : 30,
            'payout_email'    => isset( $_POST['payout_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['payout_email'] ) ) : '',
            'updated_at'      => current_time( 'mysql' ),
        ];

        if ( '' === $data['referral_code'] ) {
            $data['referral_code'] = $this->generate_referral_code( $table, $user_id, $affiliate_id );
        }

        if ( $affiliate_id > 0 ) {
            $table->update( $affiliate_id, $data );
        } else {
            $data['created_at'] = current_time( 'mysql' );
            $affiliate_id       = (int) $table->insert( $data );
        }

        $this->send_success(
            [
                'message'      => __( 'Affiliate partner saved.', 'subscriptionpro' ),
                'affiliate_id' => $affiliate_id,
                'redirect'     => add_query_arg(
                    [
                        'page'         => 'subscriptionpro-dashboard',
                        'ug_page'      => 'affiliate-partners',
                        'affiliate_id' => $affiliate_id,
                    ],
                    admin_url( 'admin.php' )
                ),
            ]
        );
    }

    private function generate_referral_code( AffiliatesTable $table, int $user_id, int $affiliate_id = 0 ): string {
        $user      = get_userdata( $user_id );
        $base_code = $user ? preg_replace( '/[^A-Z0-9]/', '', strtoupper( sanitize_title( $user->user_login ) ) ) : '';
        $base_code = '' !== $base_code ? substr( $base_code, 0, 10 ) : 'AFFILIATE';
        $code      = $base_code;
        $suffix    = 2;

        while ( $this->referral_code_exists_for_other_affiliate( $table, $code, $affiliate_id ) ) {
            $code = substr( $base_code, 0, 7 ) . $suffix;
            ++$suffix;
        }

        return $code;
    }

    private function referral_code_exists_for_other_affiliate( AffiliatesTable $table, string $code, int $affiliate_id ): bool {
        $matches = $table->find_where( [ 'referral_code' => $code ], 5, 0 );

        foreach ( $matches as $match ) {
            if ( (int) ( $match['id'] ?? 0 ) !== $affiliate_id ) {
                return true;
            }
        }

        return false;
    }

    public function handle_toggle_affiliate_status(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'affiliate_system', __( 'Affiliate System', 'subscriptionpro' ), __( 'change affiliate status', 'subscriptionpro' ) );

        $table        = new AffiliatesTable();
        $affiliate_id = isset( $_POST['affiliate_id'] ) ? absint( wp_unslash( (string) $_POST['affiliate_id'] ) ) : 0;
        $affiliate    = $table->find( $affiliate_id );

        if ( ! $affiliate ) {
            $this->send_error( __( 'Affiliate not found.', 'subscriptionpro' ), 404, 'affiliate_not_found' );
        }

        $new_status = 'active' === (string) ( $affiliate['status'] ?? '' ) ? 'suspended' : 'active';

        $table->update(
            $affiliate_id,
            [
                'status'     => $new_status,
                'updated_at' => current_time( 'mysql' ),
            ]
        );

        $this->send_success(
            [
                'message' => __( 'Affiliate status updated.', 'subscriptionpro' ),
                'status'  => $new_status,
                'reload'  => 150,
            ]
        );
    }

    public function handle_approve_affiliate_referral(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'affiliate_system', __( 'Affiliate System', 'subscriptionpro' ), __( 'approve referrals', 'subscriptionpro' ) );

        $table       = new AffiliateReferralsTable();
        $referral_id = isset( $_POST['referral_id'] ) ? absint( wp_unslash( (string) $_POST['referral_id'] ) ) : 0;
        $referral    = $table->find( $referral_id );

        if ( ! $referral ) {
            $this->send_error( __( 'Referral not found.', 'subscriptionpro' ), 404, 'referral_not_found' );
        }

        $table->update(
            $referral_id,
            [
                'status'      => 'approved',
                'approved_at' => current_time( 'mysql' ),
                'updated_at'  => current_time( 'mysql' ),
            ]
        );

        $this->send_success(
            [
                'message' => __( 'Referral approved.', 'subscriptionpro' ),
                'reload'  => 150,
            ]
        );
    }

    public function handle_process_affiliate_payouts(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'affiliate_system', __( 'Affiliate System', 'subscriptionpro' ), __( 'process affiliate payouts', 'subscriptionpro' ) );

        $affiliate_ids = isset( $_POST['affiliate_ids'] ) ? wp_unslash( $_POST['affiliate_ids'] ) : [];

        if ( is_string( $affiliate_ids ) ) {
            $affiliate_ids = preg_split( '/[\s,]+/', $affiliate_ids );
        }

        $affiliate_ids = array_values( array_filter( array_map( 'absint', (array) $affiliate_ids ) ) );
        $last_id       = ( new AffiliatePayoutManager( $this->plugin ) )->create_payout_batch( $affiliate_ids );

        if ( $last_id <= 0 ) {
            $this->send_error( __( 'No payout batch could be processed from the selected affiliates.', 'subscriptionpro' ), 400, 'payout_failed' );
        }

        $payment_reference = isset( $_POST['payment_reference'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['payment_reference'] ) ) : '';
        $payout            = ( new AffiliatePayoutsTable() )->find( $last_id );

        if ( $payout && '' !== $payment_reference ) {
            ( new AffiliatePayoutsTable() )->update(
                $last_id,
                [
                    'payment_reference' => $payment_reference,
                    'updated_at'        => current_time( 'mysql' ),
                ]
            );
        }

        $this->send_success(
            [
                'message' => __( 'Payout batch processed.', 'subscriptionpro' ),
                'reload'  => 150,
            ]
        );
    }

    public function handle_save_affiliate_settings(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'affiliate_system', __( 'Affiliate System', 'subscriptionpro' ), __( 'save affiliate settings', 'subscriptionpro' ) );

        $settings = [
            'affiliate_default_commission_type' => isset( $_POST['affiliate_default_commission_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['affiliate_default_commission_type'] ) ) : 'percentage',
            'affiliate_default_commission_rate' => isset( $_POST['affiliate_default_commission_rate'] ) ? (float) wp_unslash( (string) $_POST['affiliate_default_commission_rate'] ) : 20,
            'affiliate_cookie_days'             => isset( $_POST['affiliate_cookie_days'] ) ? absint( wp_unslash( (string) $_POST['affiliate_cookie_days'] ) ) : 30,
            'affiliate_auto_approve'            => ! empty( $_POST['affiliate_auto_approve'] ),
            'affiliate_hold_period_days'        => isset( $_POST['affiliate_hold_period_days'] ) ? absint( wp_unslash( (string) $_POST['affiliate_hold_period_days'] ) ) : 14,
            'affiliate_registration_page_id'    => isset( $_POST['affiliate_registration_page_id'] ) ? absint( wp_unslash( (string) $_POST['affiliate_registration_page_id'] ) ) : 0,
            'affiliate_terms_url'               => isset( $_POST['affiliate_terms_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['affiliate_terms_url'] ) ) : '',
            'affiliate_marketing_materials_title' => isset( $_POST['affiliate_marketing_materials_title'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['affiliate_marketing_materials_title'] ) ) : '',
            'affiliate_marketing_links'         => isset( $_POST['affiliate_marketing_links'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['affiliate_marketing_links'] ) ) : '',
            'affiliate_marketing_banners'       => isset( $_POST['affiliate_marketing_banners'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['affiliate_marketing_banners'] ) ) : '',
        ];

        $this->plugin->settings->save_module_settings( 'affiliate', $settings );

        $this->send_success(
            [
                'message'       => __( 'Affiliate settings saved.', 'subscriptionpro' ),
                'trigger_event' => [
                    [
                        'name'   => 'subscriptionpro:affiliate-settings-saved',
                        'detail' => [ 'module' => 'affiliate_system' ],
                    ],
                ],
            ]
        );
    }

    public function handle_get_stats(): void {
        $affiliate = $this->require_affiliate();
        $clicks    = ( new AffiliateClicksTable() )->find_where( [ 'affiliate_id' => (int) $affiliate['id'] ], 200, 0 );
        $referrals = ( new AffiliateReferralsTable() )->find_where( [ 'affiliate_id' => (int) $affiliate['id'] ], 200, 0 );
        $approved  = array_filter( $referrals, static fn( array $row ): bool => in_array( (string) ( $row['status'] ?? '' ), [ 'approved', 'paid' ], true ) );
        $pending   = array_filter( $referrals, static fn( array $row ): bool => 'pending' === (string) ( $row['status'] ?? '' ) );
        $conversion_rate = count( $clicks ) > 0 ? round( count( $referrals ) / count( $clicks ) * 100, 2 ) : 0;

        ob_start();
        ?>
        <div class="subscriptionpro-affiliate-portal__stats-grid">
            <article><span><?php esc_html_e( 'Clicks', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( (string) count( $clicks ) ); ?></strong></article>
            <article><span><?php esc_html_e( 'Referrals', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( (string) count( $referrals ) ); ?></strong></article>
            <article><span><?php esc_html_e( 'Pending', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( (string) count( $pending ) ); ?></strong></article>
            <article><span><?php esc_html_e( 'Approved', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( (string) count( $approved ) ); ?></strong></article>
            <article><span><?php esc_html_e( 'Conversion Rate', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( $conversion_rate . '%' ); ?></strong></article>
            <article><span><?php esc_html_e( 'Unpaid Balance', 'subscriptionpro' ); ?></span><strong><?php echo esc_html( '$' . number_format_i18n( (float) ( $affiliate['total_unpaid'] ?? 0 ), 2 ) ); ?></strong></article>
        </div>
        <?php

        $this->send_success(
            [
                'message' => __( 'Affiliate stats loaded.', 'subscriptionpro' ),
                'html'    => (string) ob_get_clean(),
            ]
        );
    }

    public function handle_get_referral_link(): void {
        $affiliate = $this->require_affiliate();
        $link      = add_query_arg( 'ref', rawurlencode( (string) $affiliate['referral_code'] ), home_url( '/' ) );
        $qr_url    = 'https://chart.googleapis.com/chart?chs=220x220&cht=qr&chl=' . rawurlencode( $link );

        ob_start();
        ?>
        <div class="subscriptionpro-affiliate-portal__link-card">
            <label><?php esc_html_e( 'Your Referral Link', 'subscriptionpro' ); ?></label>
            <div class="subscriptionpro-affiliate-portal__link-row">
                <input type="text" readonly value="<?php echo esc_attr( $link ); ?>" data-affiliate-link-input />
                <button type="button" class="subscriptionpro-affiliate-portal__button" data-copy-affiliate-link><?php esc_html_e( 'Copy', 'subscriptionpro' ); ?></button>
            </div>
            <div class="subscriptionpro-affiliate-portal__qr">
                <img src="<?php echo esc_url( $qr_url ); ?>" alt="<?php esc_attr_e( 'Referral QR code', 'subscriptionpro' ); ?>" />
            </div>
        </div>
        <?php

        $this->send_success(
            [
                'message' => __( 'Referral link loaded.', 'subscriptionpro' ),
                'html'    => (string) ob_get_clean(),
            ]
        );
    }

    public function handle_get_payouts(): void {
        $affiliate = $this->require_affiliate();
        $payouts   = ( new AffiliatePayoutsTable() )->find_where( [ 'affiliate_id' => (int) $affiliate['id'] ], 100, 0 );

        ob_start();
        ?>
        <div class="subscriptionpro-affiliate-portal__panel-stack">
            <div class="subscriptionpro-affiliate-portal__panel-actions">
                <button type="button" class="subscriptionpro-affiliate-portal__button" data-affiliate-request-payout><?php esc_html_e( 'Request Payout', 'subscriptionpro' ); ?></button>
            </div>
            <table class="subscriptionpro-affiliate-portal__table">
                <thead>
                <tr>
                    <th><?php esc_html_e( 'Amount', 'subscriptionpro' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'subscriptionpro' ); ?></th>
                    <th><?php esc_html_e( 'Reference', 'subscriptionpro' ); ?></th>
                    <th><?php esc_html_e( 'Processed', 'subscriptionpro' ); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if ( empty( $payouts ) ) : ?>
                    <tr><td colspan="4"><?php esc_html_e( 'No payouts have been issued yet.', 'subscriptionpro' ); ?></td></tr>
                <?php else : ?>
                    <?php foreach ( $payouts as $payout ) : ?>
                        <tr>
                            <td><?php echo esc_html( '$' . number_format_i18n( (float) ( $payout['amount'] ?? 0 ), 2 ) ); ?></td>
                            <td><?php echo esc_html( ucfirst( (string) ( $payout['status'] ?? 'pending' ) ) ); ?></td>
                            <td><?php echo esc_html( (string) ( $payout['payment_reference'] ?: '—' ) ); ?></td>
                            <td><?php echo esc_html( ! empty( $payout['processed_at'] ) ? (string) $payout['processed_at'] : __( 'Pending', 'subscriptionpro' ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php

        $this->send_success(
            [
                'message' => __( 'Payout history loaded.', 'subscriptionpro' ),
                'html'    => (string) ob_get_clean(),
            ]
        );
    }

    public function handle_request_payout(): void {
        $affiliate = $this->require_affiliate();
        $this->require_module_write_access( 'affiliate_system', __( 'Affiliate System', 'subscriptionpro' ), __( 'request payouts', 'subscriptionpro' ) );
        $amount    = (float) ( $affiliate['total_unpaid'] ?? 0 );

        if ( $amount <= 0 ) {
            $this->send_error( __( 'There is no unpaid balance available for payout.', 'subscriptionpro' ), 400, 'no_balance' );
        }

        ( new AffiliatePayoutsTable() )->insert(
            [
                'affiliate_id' => (int) $affiliate['id'],
                'amount'       => $amount,
                'currency'     => 'USD',
                'status'       => 'requested',
                'requested_at' => current_time( 'mysql' ),
                'created_at'   => current_time( 'mysql' ),
                'updated_at'   => current_time( 'mysql' ),
            ]
        );

        do_action(
            'subscriptionpro/mail/send',
            'affiliate_payout_request',
            get_current_user_id(),
            [
                'affiliate_name' => wp_get_current_user()->display_name,
                'amount'         => '$' . number_format_i18n( $amount, 2 ),
            ]
        );

        $this->send_success(
            [
                'message' => __( 'Payout request submitted.', 'subscriptionpro' ),
            ]
        );
    }

    public function handle_get_marketing_materials(): void {
        $this->require_affiliate();

        $terms_url = (string) $this->plugin->settings->get_option( 'affiliate_terms_url', '' );
        $title     = (string) $this->plugin->settings->get_option( 'affiliate_marketing_materials_title', __( 'Partner Resources', 'subscriptionpro' ) );
        $links     = $this->parse_marketing_entries( (string) $this->plugin->settings->get_option( 'affiliate_marketing_links', '' ) );
        $banners   = $this->parse_marketing_entries( (string) $this->plugin->settings->get_option( 'affiliate_marketing_banners', '' ) );

        if ( empty( $links ) ) {
            $links = [
                [ 'label' => __( 'Primary landing page', 'subscriptionpro' ), 'url' => home_url( '/' ) ],
                [ 'label' => __( 'Pricing page', 'subscriptionpro' ), 'url' => home_url( '/pricing/' ) ],
            ];
        }

        ob_start();
        ?>
        <div class="subscriptionpro-affiliate-portal__materials">
            <article>
                <h4><?php echo esc_html( $title ); ?></h4>
                <ul>
                    <?php foreach ( $links as $entry ) : ?>
                        <li><a href="<?php echo esc_url( $entry['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $entry['label'] ); ?></a></li>
                    <?php endforeach; ?>
                    <?php if ( '' !== $terms_url ) : ?>
                        <li><a href="<?php echo esc_url( $terms_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Program terms', 'subscriptionpro' ); ?></a></li>
                    <?php endif; ?>
                </ul>
            </article>
            <?php if ( ! empty( $banners ) ) : ?>
                <article>
                    <h4><?php esc_html_e( 'Banner Library', 'subscriptionpro' ); ?></h4>
                    <div class="subscriptionpro-affiliate-portal__banner-grid">
                        <?php foreach ( $banners as $banner ) : ?>
                            <a href="<?php echo esc_url( $banner['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="subscriptionpro-affiliate-portal__banner-card">
                                <img src="<?php echo esc_url( $banner['url'] ); ?>" alt="<?php echo esc_attr( $banner['label'] ); ?>" />
                                <span><?php echo esc_html( $banner['label'] ); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endif; ?>
        </div>
        <?php

        $this->send_success(
            [
                'message' => __( 'Marketing materials loaded.', 'subscriptionpro' ),
                'html'    => (string) ob_get_clean(),
            ]
        );
    }

    private function parse_marketing_entries( string $raw ): array {
        $entries = [];

        foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
            $line = trim( (string) $line );

            if ( '' === $line ) {
                continue;
            }

            [ $label, $url ] = array_pad( array_map( 'trim', explode( '|', $line, 2 ) ), 2, '' );
            $url = esc_url_raw( $url );

            if ( '' === $label || '' === $url ) {
                continue;
            }

            $entries[] = [
                'label' => $label,
                'url'   => $url,
            ];
        }

        return $entries;
    }

    private function require_affiliate(): array {
        $this->verify_cap( 'read' );

        $user_id = get_current_user_id();
        $rows    = ( new AffiliatesTable() )->find_where(
            [
                'user_id' => $user_id,
            ],
            1,
            0
        );

        if ( empty( $rows ) ) {
            $this->send_error( __( 'No affiliate account is linked to your user yet.', 'subscriptionpro' ), 404, 'affiliate_not_found' );
        }

        return $rows[0];
    }
}
