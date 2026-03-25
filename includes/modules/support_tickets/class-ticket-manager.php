<?php
/**
 * Ticket manager service.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\support_tickets;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\support_tickets\db\TicketCategoriesTable;
use SubscriptionPro\modules\support_tickets\db\TicketRepliesTable;
use SubscriptionPro\modules\support_tickets\db\TicketsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TicketManager {

    private Plugin $plugin;

    private TicketsTable $tickets;

    private TicketRepliesTable $replies;

    private TicketCategoriesTable $categories;

    public function __construct( Plugin $plugin ) {
        $this->plugin     = $plugin;
        $this->tickets    = new TicketsTable();
        $this->replies    = new TicketRepliesTable();
        $this->categories = new TicketCategoriesTable();
    }

    public function create_ticket( int $user_id, array $data ): int {
        $subject      = sanitize_text_field( (string) ( $data['subject'] ?? '' ) );
        $message      = wp_kses_post( (string) ( $data['message'] ?? '' ) );
        $category_id  = isset( $data['category_id'] ) ? max( 0, (int) $data['category_id'] ) : 0;
        $priority     = sanitize_key( (string) ( $data['priority'] ?? 'normal' ) );
        $attachments  = $this->normalize_attachments( $data['attachments'] ?? [] );
        $created_at   = current_time( 'mysql' );
        $ticket_number = 'TKT-' . strtoupper( bin2hex( random_bytes( 3 ) ) );

        $ticket_id = (int) $this->tickets->insert(
            [
                'ticket_number' => $ticket_number,
                'user_id'       => $user_id,
                'category_id'   => $category_id,
                'subject'       => $subject,
                'status'        => 'open',
                'priority'      => in_array( $priority, [ 'low', 'normal', 'high', 'urgent' ], true ) ? $priority : 'normal',
                'assigned_to'   => $this->resolve_default_assignee( $category_id ),
                'last_reply_at' => $created_at,
                'attachments'   => $attachments,
                'metadata'      => [
                    'source' => 'frontend',
                ],
                'created_at'    => $created_at,
                'updated_at'    => $created_at,
            ]
        );

        if ( $ticket_id <= 0 ) {
            return 0;
        }

        $this->add_reply(
            $ticket_id,
            $user_id,
            $message,
            false,
            false,
            [
                'attachments' => $attachments,
            ]
        );

        return $ticket_id;
    }

    public function add_reply( int $ticket_id, int $user_id, string $content, bool $is_staff, bool $is_note, array $extra = [] ): int {
        $ticket = $this->tickets->find( $ticket_id );

        if ( ! $ticket ) {
            return 0;
        }

        $created_at  = current_time( 'mysql' );
        $attachments = $this->normalize_attachments( $extra['attachments'] ?? [] );
        $reply_id    = (int) $this->replies->insert(
            [
                'ticket_id'   => $ticket_id,
                'user_id'     => max( 0, $user_id ),
                'content'     => $content,
                'is_staff'    => $is_staff ? 1 : 0,
                'is_note'     => $is_note ? 1 : 0,
                'attachments' => $attachments,
                'metadata'    => [
                    'ticket_number' => (string) ( $ticket['ticket_number'] ?? '' ),
                ],
                'created_at'  => $created_at,
                'updated_at'  => $created_at,
            ]
        );

        if ( $reply_id <= 0 ) {
            return 0;
        }

        $status_update = [];

        if ( $is_note ) {
            $status_update['status'] = (string) ( $ticket['status'] ?? 'open' );
        } elseif ( $is_staff ) {
            $status_update['status'] = 'waiting_on_customer';
            if ( empty( $ticket['first_response_at'] ) ) {
                $status_update['first_response_at'] = $created_at;
            }
        } else {
            $status_update['status'] = 'waiting_on_staff';
        }

        $status_update['last_reply_at'] = $created_at;
        $status_update['updated_at']    = $created_at;

        $this->tickets->update( $ticket_id, $status_update );

        if ( $is_staff && ! $is_note ) {
            do_action(
                'subscriptionpro/ticket/reply_added',
                $ticket_id,
                (int) $ticket['user_id'],
                [
                    'reply_id'        => $reply_id,
                    'ticket_number'   => (string) ( $ticket['ticket_number'] ?? '' ),
                    'ticket_subject'  => (string) ( $ticket['subject'] ?? '' ),
                    'reply_content'   => wp_strip_all_tags( $content ),
                    'attachments'     => $attachments,
                ]
            );
        }

        return $reply_id;
    }

    public function update_status( int $ticket_id, string $status ): bool {
        $status  = sanitize_key( $status );
        $allowed = [ 'open', 'waiting_on_customer', 'waiting_on_staff', 'resolved', 'closed' ];

        if ( ! in_array( $status, $allowed, true ) ) {
            return false;
        }

        $payload = [
            'status'     => $status,
            'updated_at' => current_time( 'mysql' ),
        ];

        if ( 'resolved' === $status ) {
            $payload['resolved_at'] = current_time( 'mysql' );
        }

        if ( 'closed' === $status ) {
            $payload['closed_at'] = current_time( 'mysql' );
        }

        return (bool) $this->tickets->update( $ticket_id, $payload );
    }

    public function assign_ticket( int $ticket_id, int $staff_user_id ): bool {
        return (bool) $this->tickets->update(
            $ticket_id,
            [
                'assigned_to' => max( 0, $staff_user_id ),
                'updated_at'  => current_time( 'mysql' ),
            ]
        );
    }

    public function get_ticket( int $ticket_id ): ?array {
        $ticket = $this->tickets->find( $ticket_id );

        if ( ! $ticket ) {
            return null;
        }

        $ticket['replies']       = $this->replies->find_where( [ 'ticket_id' => $ticket_id ], 500, 0 );
        $ticket['category']      = $ticket['category_id'] > 0 ? $this->categories->find( (int) $ticket['category_id'] ) : null;
        $ticket['customer']      = get_userdata( (int) $ticket['user_id'] );
        $ticket['subscription']  = $this->get_active_subscription( (int) $ticket['user_id'] );
        $ticket['attachments']   = is_array( $ticket['attachments'] ) ? $ticket['attachments'] : [];

        return $ticket;
    }

    public function get_user_tickets( int $user_id, array $statuses = [] ): array {
        $tickets = $this->tickets->find_where( [ 'user_id' => $user_id ], 300, 0 );

        if ( ! empty( $statuses ) ) {
            $tickets = array_values(
                array_filter(
                    $tickets,
                    static fn( array $ticket ): bool => in_array( (string) ( $ticket['status'] ?? '' ), $statuses, true )
                )
            );
        }

        foreach ( $tickets as &$ticket ) {
            $ticket['category'] = ! empty( $ticket['category_id'] ) ? $this->categories->find( (int) $ticket['category_id'] ) : null;
        }

        return $tickets;
    }

    public function get_queue( array $filters = [] ): array {
        $tickets = $this->tickets->find_where( [], 500, 0 );

        return array_values(
            array_filter(
                $tickets,
                static function ( array $ticket ) use ( $filters ): bool {
                    foreach ( [ 'status', 'priority', 'assigned_to', 'category_id' ] as $key ) {
                        if ( isset( $filters[ $key ] ) && '' !== (string) $filters[ $key ] && (string) $ticket[ $key ] !== (string) $filters[ $key ] ) {
                            return false;
                        }
                    }

                    return true;
                }
            )
        );
    }

    public function get_categories(): array {
        return $this->categories->find_where( [], 200, 0 );
    }

    public function save_category( array $data, int $category_id = 0 ): int {
        $name = sanitize_text_field( (string) ( $data['name'] ?? '' ) );

        if ( '' === $name ) {
            return 0;
        }

        $payload = [
            'name'             => $name,
            'slug'             => $this->generate_category_slug( $name, $category_id ),
            'default_assignee' => isset( $data['default_assignee'] ) ? max( 0, (int) $data['default_assignee'] ) : 0,
            'auto_close_days'  => isset( $data['auto_close_days'] ) ? max( 0, (int) $data['auto_close_days'] ) : 0,
            'updated_at'       => current_time( 'mysql' ),
        ];

        if ( $category_id > 0 ) {
            $this->categories->update( $category_id, $payload );

            return $category_id;
        }

        $payload['created_at'] = current_time( 'mysql' );

        return (int) $this->categories->insert( $payload );
    }

    public function auto_close_resolved_tickets( int $default_days ): void {
        $tickets = $this->tickets->find_where( [ 'status' => 'resolved' ], 500, 0 );

        foreach ( $tickets as $ticket ) {
            $category_days = 0;

            if ( ! empty( $ticket['category_id'] ) ) {
                $category = $this->categories->find( (int) $ticket['category_id'] );
                $category_days = $category ? (int) ( $category['auto_close_days'] ?? 0 ) : 0;
            }

            $days = max( 1, $category_days > 0 ? $category_days : $default_days );
            $base = ! empty( $ticket['resolved_at'] ) ? strtotime( (string) $ticket['resolved_at'] ) : strtotime( (string) $ticket['updated_at'] );

            if ( $base && $base <= strtotime( '-' . $days . ' days' ) ) {
                $this->update_status( (int) $ticket['id'], 'closed' );
            }
        }
    }

    private function resolve_default_assignee( int $category_id ): int {
        if ( $category_id <= 0 ) {
            return 0;
        }

        $category = $this->categories->find( $category_id );

        return $category ? (int) ( $category['default_assignee'] ?? 0 ) : 0;
    }

    private function generate_category_slug( string $name, int $category_id = 0 ): string {
        $base_slug = sanitize_title( $name );
        $base_slug = '' !== $base_slug ? $base_slug : 'category';
        $slug      = $base_slug;
        $suffix    = 2;

        while ( $this->slug_exists_for_other_category( $slug, $category_id ) ) {
            $slug = $base_slug . '-' . $suffix;
            ++$suffix;
        }

        return $slug;
    }

    private function slug_exists_for_other_category( string $slug, int $category_id ): bool {
        $matches = $this->categories->find_where( [ 'slug' => $slug ], 5, 0 );

        foreach ( $matches as $match ) {
            if ( (int) ( $match['id'] ?? 0 ) !== $category_id ) {
                return true;
            }
        }

        return false;
    }

    private function normalize_attachments( $attachments ): array {
        if ( ! is_array( $attachments ) ) {
            return [];
        }

        $normalized = [];

        foreach ( $attachments as $attachment ) {
            if ( ! is_array( $attachment ) ) {
                continue;
            }

            $url = isset( $attachment['url'] ) ? esc_url_raw( (string) $attachment['url'] ) : '';

            if ( '' === $url ) {
                continue;
            }

            $normalized[] = [
                'url'  => $url,
                'name' => sanitize_file_name( (string) ( $attachment['name'] ?? basename( $url ) ) ),
                'type' => sanitize_text_field( (string) ( $attachment['type'] ?? '' ) ),
                'size' => isset( $attachment['size'] ) ? max( 0, (int) $attachment['size'] ) : 0,
            ];
        }

        return $normalized;
    }

    private function get_active_subscription( int $user_id ): ?array {
        $subscriptions = ( new SubscriptionsTable() )->find_where( [ 'user_id' => $user_id ], 20, 0 );

        foreach ( $subscriptions as $subscription ) {
            if ( in_array( (string) ( $subscription['status'] ?? '' ), [ 'active', 'trialing', 'past_due', 'paused' ], true ) ) {
                return $subscription;
            }
        }

        return null;
    }
}
