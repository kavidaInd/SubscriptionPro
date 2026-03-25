<?php
/**
 * Cohort analysis page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\reports_analytics\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\reports_analytics\MetricsCalculator;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CohortAnalysisPage extends BasePage {

    private MetricsCalculator $calculator;

    public function __construct( Plugin $plugin, MetricsCalculator $calculator ) {
        $this->calculator = $calculator;
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode = $this->is_soft_gated_module_preview( 'reports_analytics' );
        $cohorts      = $preview_mode ? $this->preview_cohorts() : $this->calculator->get_cohort_data( 12 );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-cohort-analysis',
            'page_slug' => 'cohort-analysis',
            'class'     => 'subscriptionpro-reports-analytics-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Cohort Analysis', 'subscriptionpro' ),
                'subtitle' => __( 'Retention by signup month so you can see how well subscribers keep converting into long-term customers.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-table-cells',
            ],
            'data'      => array_values(
                array_filter(
                    [
                        $preview_mode ? [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                            'message'    => __( 'This retention grid is showing sample cohort data. Upgrade your license to unlock live retention reporting.', 'subscriptionpro' ),
                        ] : null,
                [
                    'type'  => 'section',
                    'title' => __( 'Retention Grid', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-border-all',
                    'data'  => [
                        [
                            'type'  => 'card',
                            'title' => __( 'Cohort Retention', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-users-between-lines',
                            'data'  => [
                                [
                                    'type'    => 'html',
                                    'content' => $this->render_grid( $cohorts ),
                                ],
                            ],
                        ],
                    ],
                ],
                    ]
                )
            ),
        ];
    }

    private function preview_cohorts(): array {
        return [
            '2025-04' => [ 'cells' => [ 100.0, 90.5, 84.0, 79.6, 74.4, 70.8, 67.2, 63.1, 59.8, 56.0, 52.7, 49.3 ] ],
            '2025-05' => [ 'cells' => [ 100.0, 92.3, 86.5, 81.9, 77.2, 72.4, 69.1, 65.0, 61.8, 58.2, 54.0, 0.0 ] ],
            '2025-06' => [ 'cells' => [ 100.0, 89.4, 83.7, 79.2, 73.8, 69.5, 64.1, 60.7, 0.0, 0.0, 0.0, 0.0 ] ],
            '2025-07' => [ 'cells' => [ 100.0, 91.1, 85.5, 80.4, 76.0, 71.6, 68.3, 0.0, 0.0, 0.0, 0.0, 0.0 ] ],
            '2025-08' => [ 'cells' => [ 100.0, 93.6, 88.9, 82.5, 79.8, 75.4, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0 ] ],
            '2025-09' => [ 'cells' => [ 100.0, 90.2, 84.7, 80.8, 76.1, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0 ] ],
        ];
    }

    private function render_grid( array $cohorts ): string {
        ob_start();
        ?>
        <div class="subscriptionpro-cohort-grid">
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Cohort', 'subscriptionpro' ); ?></th>
                        <?php for ( $i = 0; $i < 12; ++$i ) : ?>
                            <th><?php echo esc_html( sprintf( 'M%d', $i ) ); ?></th>
                        <?php endfor; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $cohorts as $cohort_month => $cohort ) : ?>
                        <tr>
                            <td><?php echo esc_html( gmdate( 'M Y', strtotime( $cohort_month . '-01' ) ) ); ?></td>
                            <?php foreach ( $cohort['cells'] as $value ) : ?>
                                <?php
                                $value = (float) $value;
                                $hue   = ( $value / 100 ) * 120;
                                ?>
                                <td style="background-color: <?php echo esc_attr( 'hsl(' . $hue . ' 65% 88%)' ); ?>;">
                                    <?php echo esc_html( number_format_i18n( $value, 1 ) . '%' ); ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php

        return (string) ob_get_clean();
    }
}
