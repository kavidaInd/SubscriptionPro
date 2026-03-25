<?php
/**
 * Dashboard contribution registry.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\dashboard;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class DashboardRegistry {

    private array $stat_cards = [];

    private array $status_items = [];

    private array $coverage_bars = [];

    private array $quick_tiles = [];

    private array $extra_cards = [];

    private array $recommendations = [];

    private bool $hooked = false;

    private static ?self $instance = null;

    public static function get_instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {}

    public function init_hooks(): void {
        if ( $this->hooked ) {
            return;
        }

        $this->hooked = true;

        add_action( 'subscriptionpro_dashboard_register_stat', [ $this, 'add_stat_card' ], 10, 1 );
        add_action( 'subscriptionpro_dashboard_register_status', [ $this, 'add_status_item' ], 10, 1 );
        add_action( 'subscriptionpro_dashboard_register_coverage', [ $this, 'add_coverage_bar' ], 10, 1 );
        add_action( 'subscriptionpro_dashboard_register_tile', [ $this, 'add_quick_tile' ], 10, 1 );
        add_action( 'subscriptionpro_dashboard_register_card', [ $this, 'add_extra_card' ], 10, 2 );
        add_action( 'subscriptionpro_dashboard_register_recommendation', [ $this, 'add_recommendation' ], 10, 1 );
    }

    public function add_stat_card( array $card ): void {
        if ( empty( $card['id'] ) || empty( $card['title'] ) ) {
            return;
        }

        $this->stat_cards[ (string) $card['id'] ] = array_merge(
            [
                'format'   => 'number',
                'icon'     => 'fa-solid fa-chart-simple',
                'class'    => 'info',
                'animated' => true,
                'trend'    => [],
                'span'     => 3,
                'priority' => 50,
            ],
            $card
        );
    }

    public function add_status_item( array $item ): void {
        if ( empty( $item['id'] ) || ( empty( $item['text'] ) && empty( $item['label'] ) ) ) {
            return;
        }

        $this->status_items[ (string) $item['id'] ] = array_merge(
            [
                'icon'     => 'fa-solid fa-circle-info',
                'badge'    => [],
                'actions'  => [],
                'priority' => 50,
            ],
            $item
        );
    }

    public function add_coverage_bar( array $bar ): void {
        if ( empty( $bar['id'] ) || empty( $bar['title'] ) ) {
            return;
        }

        $this->coverage_bars[ (string) $bar['id'] ] = array_merge(
            [
                'max'           => 100,
                'value'         => 0,
                'progress_type' => 'bar',
                'status'        => 'secondary',
                'show_value'    => true,
                'label'         => '',
                'priority'      => 50,
            ],
            $bar
        );
    }

    public function add_quick_tile( array $tile ): void {
        if ( empty( $tile['title'] ) ) {
            return;
        }

        $this->quick_tiles[] = array_merge(
            [
                'icon'     => 'fa-solid fa-cube',
                'content'  => '',
                'footer'   => [],
                'priority' => 50,
            ],
            $tile
        );
    }

    public function add_extra_card( array $card, string $zone = 'bottom' ): void {
        if ( empty( $card['component'] ) ) {
            return;
        }

        $valid_zones      = [ 'row_2', 'row_3', 'row_4', 'bottom' ];
        $card['zone']     = in_array( $zone, $valid_zones, true ) ? $zone : 'bottom';
        $card['priority'] = $card['priority'] ?? 50;
        $this->extra_cards[] = $card;
    }

    public function add_recommendation( array $recommendation ): void {
        if ( empty( $recommendation['title'] ) ) {
            return;
        }

        $this->recommendations[] = array_merge(
            [
                'priority'     => 'low',
                'description'  => '',
                'action'       => '',
                'action_label' => '',
            ],
            $recommendation
        );
    }

    public function get_stat_cards(): array {
        $cards = array_values( $this->stat_cards );
        usort(
            $cards,
            static fn( array $a, array $b ): int => ( $a['priority'] ?? 50 ) <=> ( $b['priority'] ?? 50 )
        );

        return apply_filters( 'subscriptionpro_dashboard_stat_cards', $cards );
    }

    public function get_status_items(): array {
        $items = array_values( $this->status_items );
        usort(
            $items,
            static fn( array $a, array $b ): int => ( $a['priority'] ?? 50 ) <=> ( $b['priority'] ?? 50 )
        );

        return apply_filters( 'subscriptionpro_dashboard_status_items', $items );
    }

    public function get_coverage_bars(): array {
        $bars = array_values( $this->coverage_bars );
        usort(
            $bars,
            static fn( array $a, array $b ): int => ( $a['priority'] ?? 50 ) <=> ( $b['priority'] ?? 50 )
        );

        return apply_filters( 'subscriptionpro_dashboard_coverage_bars', $bars );
    }

    public function get_quick_tiles(): array {
        $tiles = $this->quick_tiles;
        usort(
            $tiles,
            static fn( array $a, array $b ): int => ( $a['priority'] ?? 50 ) <=> ( $b['priority'] ?? 50 )
        );

        return apply_filters( 'subscriptionpro_dashboard_quick_tiles', $tiles );
    }

    public function get_extra_cards( string $zone ): array {
        $cards = array_filter(
            $this->extra_cards,
            static fn( array $card ): bool => ( $card['zone'] ?? 'bottom' ) === $zone
        );
        $cards = array_values( $cards );
        usort(
            $cards,
            static fn( array $a, array $b ): int => ( $a['priority'] ?? 50 ) <=> ( $b['priority'] ?? 50 )
        );

        return apply_filters( 'subscriptionpro_dashboard_extra_cards', $cards, $zone );
    }

    public function get_recommendations(): array {
        $recommendations = $this->recommendations;
        $severity_order  = [
            'critical' => 0,
            'high'     => 1,
            'medium'   => 2,
            'low'      => 3,
        ];

        usort(
            $recommendations,
            static function ( array $a, array $b ) use ( $severity_order ): int {
                $priority_a = $severity_order[ $a['priority'] ?? 'low' ] ?? 3;
                $priority_b = $severity_order[ $b['priority'] ?? 'low' ] ?? 3;

                if ( $priority_a !== $priority_b ) {
                    return $priority_a <=> $priority_b;
                }

                return 0;
            }
        );

        return apply_filters( 'subscriptionpro_dashboard_recommendations', $recommendations );
    }

    public function count_stat_cards(): int {
        return count( $this->stat_cards );
    }

    public function count_recommendations(): int {
        return count( $this->recommendations );
    }

    public function flush(): void {
        $this->stat_cards      = [];
        $this->status_items    = [];
        $this->coverage_bars   = [];
        $this->quick_tiles     = [];
        $this->extra_cards     = [];
        $this->recommendations = [];
    }
}
