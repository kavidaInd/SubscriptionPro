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

        $cohorts = $this->calculator->get_cohort_data( 12 );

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
            'data'      => [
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
            ],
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
