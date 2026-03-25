<?php
/**
 * Frontend ticket renderer for the subscriber dashboard.
 *
 * Uses only subscriber-dashboard framework CSS classes and patterns —
 * no custom stylesheet or custom JS file required.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TicketFrontend {

    private \SubscriptionPro\Plugin $plugin;

    private TicketManager $manager;

    public function __construct( \SubscriptionPro\Plugin $plugin, TicketManager $manager ) {
        $this->plugin  = $plugin;
        $this->manager = $manager;
    }

    /**
     * Render the full subscriber-facing ticket portal tab.
     * Output uses only subscriber-dashboard framework CSS classes.
     */
    public function render_portal( int $user_id ): string {
        $tickets    = $this->manager->get_user_tickets( $user_id );
        $categories = $this->manager->get_categories();

        $open     = 0;
        $resolved = 0;
        $closed   = 0;
        $waiting  = 0;

        foreach ( $tickets as $ticket ) {
            $status = (string) ( $ticket['status'] ?? '' );
            if ( in_array( $status, [ 'open', 'waiting_on_staff', 'waiting_on_customer' ], true ) ) {
                $open++;
            }
            if ( 'resolved' === $status ) {
                $resolved++;
            }
            if ( 'closed' === $status ) {
                $closed++;
            }
            if ( 'waiting_on_customer' === $status ) {
                $waiting++;
            }
        }

        ob_start();
        ?>
        <div class="subscriptionpro-dashboard-stack" data-ticket-portal>

            <?php /* ── Stats row ───────────────────────────────────────────── */ ?>
            <div class="subscriptionpro-dashboard-panel-grid">
                <?php foreach ( [ __( 'Open', 'subscriptionpro' ) => $open, __( 'Resolved', 'subscriptionpro' ) => $resolved, __( 'Closed', 'subscriptionpro' ) => $closed, __( 'Awaiting You', 'subscriptionpro' ) => $waiting ] as $label => $value ) : ?>
                    <article class="subscriptionpro-dashboard-panel-card">
                        <span class="subscriptionpro-dashboard-panel-card__title"><?php echo esc_html( $label ); ?></span>
                        <strong class="subscriptionpro-dashboard-panel-card__value"><?php echo esc_html( (string) $value ); ?></strong>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php /* ── Ticket list ─────────────────────────────────────────── */ ?>
            <div class="subscriptionpro-dashboard-detail-card">
                <div class="subscriptionpro-dashboard-detail-card__header">
                    <h4><?php esc_html_e( 'Your Tickets', 'subscriptionpro' ); ?></h4>
                    <p><?php esc_html_e( 'Review the latest status, staff updates, and recent activity across all your support requests.', 'subscriptionpro' ); ?></p>
                </div>

                <?php if ( empty( $tickets ) ) : ?>
                    <div class="subscriptionpro-dashboard-empty">
                        <i class="fa-solid fa-inbox" aria-hidden="true"></i>
                        <p><?php esc_html_e( 'No tickets yet. Use the form below to open your first support request.', 'subscriptionpro' ); ?></p>
                    </div>
                <?php else : ?>
                    <div class="subscriptionpro-dashboard-table-wrap">
                        <table class="subscriptionpro-dashboard-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e( 'Ticket', 'subscriptionpro' ); ?></th>
                                    <th><?php esc_html_e( 'Subject', 'subscriptionpro' ); ?></th>
                                    <th><?php esc_html_e( 'Status', 'subscriptionpro' ); ?></th>
                                    <th><?php esc_html_e( 'Last Update', 'subscriptionpro' ); ?></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $tickets as $ticket ) : ?>
                                    <tr>
                                        <td><strong><?php echo esc_html( (string) ( $ticket['ticket_number'] ?? '' ) ); ?></strong></td>
                                        <td><?php echo esc_html( (string) ( $ticket['subject'] ?? '' ) ); ?></td>
                                        <td>
                                            <span class="subscriptionpro-status-badge subscriptionpro-status-badge--<?php echo esc_attr( sanitize_html_class( (string) ( $ticket['status'] ?? 'open' ) ) ); ?>">
                                                <?php echo esc_html( ucwords( str_replace( '_', ' ', (string) ( $ticket['status'] ?? 'open' ) ) ) ); ?>
                                            </span>
                                        </td>
                                        <td><?php echo esc_html( ! empty( $ticket['last_reply_at'] ) ? wp_date( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'g:i a' ), strtotime( (string) $ticket['last_reply_at'] ) ) : __( 'Unknown', 'subscriptionpro' ) ); ?></td>
                                        <td>
                                            <button type="button"
                                                class="subscriptionpro-dashboard-table-action"
                                                data-action="view-ticket"
                                                data-ticket-id="<?php echo esc_attr( (string) (int) $ticket['id'] ); ?>">
                                                <?php esc_html_e( 'View', 'subscriptionpro' ); ?>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php /* ── Ticket detail panel (AJAX-loaded) ────────────────────── */ ?>
            <div class="subscriptionpro-dashboard-detail-card" data-ticket-detail-panel hidden></div>

            <?php /* ── Create ticket form ──────────────────────────────────── */ ?>
            <div class="subscriptionpro-dashboard-detail-card">
                <div class="subscriptionpro-dashboard-detail-card__header">
                    <h4><?php esc_html_e( 'Open a Ticket', 'subscriptionpro' ); ?></h4>
                    <p><?php esc_html_e( 'Choose a category, explain the issue, and include a screenshot or PDF when needed.', 'subscriptionpro' ); ?></p>
                </div>

                <form class="subscriptionpro-dashboard-form-stack" data-ticket-create-form>
                    <label>
                        <span><?php esc_html_e( 'Subject', 'subscriptionpro' ); ?></span>
                        <input type="text" name="subject" required maxlength="180">
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Category', 'subscriptionpro' ); ?></span>
                        <select name="category_id">
                            <option value="0"><?php esc_html_e( 'General', 'subscriptionpro' ); ?></option>
                            <?php foreach ( $categories as $category ) : ?>
                                <option value="<?php echo esc_attr( (string) (int) $category['id'] ); ?>"><?php echo esc_html( (string) $category['name'] ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Message', 'subscriptionpro' ); ?></span>
                        <textarea name="message" rows="6" required></textarea>
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Attachment', 'subscriptionpro' ); ?></span>
                        <input type="file" name="attachment" accept="image/*,application/pdf">
                        <small><?php esc_html_e( 'Maximum 5 MB. Images and PDF files only.', 'subscriptionpro' ); ?></small>
                    </label>
                    <div class="subscriptionpro-dashboard-inline-actions">
                        <button type="submit" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--primary">
                            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                            <span><?php esc_html_e( 'Create Ticket', 'subscriptionpro' ); ?></span>
                        </button>
                    </div>
                </form>
            </div>

        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Render the conversation thread for a single ticket.
     * Used both by the subscriber-side AJAX detail load and the admin reply card.
     *
     * When $is_staff = false: hides internal notes and renders no reply form
     *   (the reply form is part of the portal JS-driven detail panel).
     * When $is_staff = true:  shows all replies; reply form is added by TicketDetailPage scheme.
     */
    public function render_ticket_detail( array $ticket, bool $is_staff = false ): string {
        ob_start();
        ?>
        <div class="subscriptionpro-dashboard-detail-card">
            <div class="subscriptionpro-dashboard-detail-card__header">
                <div>
                    <strong><?php echo esc_html( (string) ( $ticket['ticket_number'] ?? '' ) ); ?></strong>
                    <p><?php echo esc_html( (string) ( $ticket['subject'] ?? '' ) ); ?></p>
                </div>
                <?php
                $status_key = sanitize_html_class( (string) ( $ticket['status'] ?? 'open' ) );
                if ( $is_staff ) {
                    $badge_class = 'subscriptionpro-badge subscriptionpro-badge-' . $this->map_admin_badge_type( (string) ( $ticket['status'] ?? 'open' ) );
                } else {
                    $badge_class = 'subscriptionpro-status-badge subscriptionpro-status-badge--' . $status_key;
                }
                ?>
                <span class="<?php echo esc_attr( $badge_class ); ?>">
                    <?php echo esc_html( ucwords( str_replace( '_', ' ', (string) ( $ticket['status'] ?? 'open' ) ) ) ); ?>
                </span>
            </div>

            <div class="sp-ticket-thread">
                <?php foreach ( (array) ( $ticket['replies'] ?? [] ) as $reply ) : ?>
                    <?php if ( ! $is_staff && ! empty( $reply['is_note'] ) ) : ?>
                        <?php continue; ?>
                    <?php endif; ?>
                    <article class="sp-ticket-reply<?php echo ! empty( $reply['is_staff'] ) ? ' is-staff' : ''; ?><?php echo ! empty( $reply['is_note'] ) ? ' is-note' : ''; ?>">
                        <div class="sp-ticket-reply__header">
                            <span class="sp-ticket-reply__author">
                                <?php echo esc_html( ! empty( $reply['is_staff'] ) ? __( 'Support Team', 'subscriptionpro' ) : __( 'You', 'subscriptionpro' ) ); ?>
                            </span>
                            <?php if ( ! empty( $reply['is_note'] ) ) : ?>
                                <?php $note_badge = $is_staff ? 'subscriptionpro-badge subscriptionpro-badge-warning' : 'subscriptionpro-status-badge subscriptionpro-status-badge--paused'; ?>
                                <span class="<?php echo esc_attr( $note_badge ); ?>"><?php esc_html_e( 'Internal Note', 'subscriptionpro' ); ?></span>
                            <?php endif; ?>
                            <span class="sp-ticket-reply__time">
                                <?php echo esc_html( ! empty( $reply['created_at'] ) ? wp_date( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'g:i a' ), strtotime( (string) $reply['created_at'] ) ) : __( 'Unknown', 'subscriptionpro' ) ); ?>
                            </span>
                        </div>
                        <div class="sp-ticket-reply__body"><?php echo wp_kses_post( wpautop( (string) ( $reply['content'] ?? '' ) ) ); ?></div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ( ! $is_staff ) : ?>
            <form class="subscriptionpro-dashboard-form-stack" data-ticket-reply-form data-ticket-id="<?php echo esc_attr( (string) (int) ( $ticket['id'] ?? 0 ) ); ?>">
                <label>
                    <span><?php esc_html_e( 'Your Reply', 'subscriptionpro' ); ?></span>
                    <textarea name="content" rows="5" placeholder="<?php esc_attr_e( 'Write your reply…', 'subscriptionpro' ); ?>" required></textarea>
                </label>
                <div class="subscriptionpro-dashboard-inline-actions">
                    <button type="submit" class="subscriptionpro-dashboard-action subscriptionpro-dashboard-action--primary">
                        <i class="fa-solid fa-reply" aria-hidden="true"></i>
                        <span><?php esc_html_e( 'Send Reply', 'subscriptionpro' ); ?></span>
                    </button>
                </div>
            </form>
            <?php endif; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Map a ticket status string to an admin framework badge type.
     * Used when rendering the reply thread in admin context (is_staff = true).
     */
    private function map_admin_badge_type( string $status ): string {
        if ( in_array( $status, [ 'open', 'waiting_on_staff' ], true ) ) {
            return 'warning';
        }

        if ( 'waiting_on_customer' === $status ) {
            return 'info';
        }

        if ( 'resolved' === $status ) {
            return 'success';
        }

        return 'secondary';
    }

    public function get_dashboard_link(): string {
        $pages = get_posts(
            [
                'post_type'              => 'page',
                'posts_per_page'         => 1,
                'post_status'            => 'publish',
                's'                      => '[subscriptionpro_account_dashboard',
                'ignore_sticky_posts'    => true,
                'cache_results'          => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'lazy_load_term_meta'    => false,
            ]
        );

        if ( ! empty( $pages ) ) {
            return (string) get_permalink( $pages[0] );
        }

        return (string) home_url( '/' );
    }
}
