<?php
/**
 * Import page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\subscription_admin\SubscriptionImporter;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ImportPage extends BasePage {

    private SubscriptionImporter $importer;

    public function __construct( Plugin $plugin ) {
        $this->importer = new SubscriptionImporter( $plugin );
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $field_options = '';
        $field_rows    = [];

        foreach ( $this->importer->get_internal_fields() as $value => $label ) {
            $field_options .= sprintf( '<option value="%1$s">%2$s</option>', esc_attr( (string) $value ), esc_html( (string) $label ) );
            $field_rows[]   = [
                'field' => esc_html( (string) $value ),
                'label' => esc_html( (string) $label ),
            ];
        }

        $field_options .= '<option value="__skip__">' . esc_html__( 'Skip Column', 'subscriptionpro' ) . '</option>';

        ob_start();
        ?>
        <div class="subscriptionpro-import-wizard">
            <form class="subscriptionpro-import-upload-form" data-subscriptionpro-import-upload enctype="multipart/form-data">
                <label class="subscriptionpro-block-field">
                    <span><?php esc_html_e( 'Upload CSV File', 'subscriptionpro' ); ?></span>
                    <input type="file" name="subscription_csv" accept=".csv,text/csv" required>
                </label>
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Upload & Inspect', 'subscriptionpro' ); ?></button>
            </form>

            <div class="subscriptionpro-import-mapper" data-subscriptionpro-import-mapper data-field-options="<?php echo esc_attr( $field_options ); ?>"></div>
            <div class="subscriptionpro-import-preview" data-subscriptionpro-import-preview></div>

            <div class="subscriptionpro-import-actions">
                <button type="button" class="button button-secondary" data-subscriptionpro-import-dry-run><?php esc_html_e( 'Run Dry Preview', 'subscriptionpro' ); ?></button>
                <button type="button" class="button button-primary" data-subscriptionpro-import-start><?php esc_html_e( 'Start Background Import', 'subscriptionpro' ); ?></button>
            </div>

            <div class="subscriptionpro-import-progress" data-subscriptionpro-import-progress hidden>
                <div class="subscriptionpro-import-progress__bar"><span data-subscriptionpro-import-progress-fill></span></div>
                <p data-subscriptionpro-import-progress-text><?php esc_html_e( 'Waiting to start…', 'subscriptionpro' ); ?></p>
            </div>
        </div>
        <?php
        $wizard = (string) ob_get_clean();

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-import-page',
            'page_slug' => 'subscription-import',
            'class'     => 'subscriptionpro-subscription-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Import Subscriptions', 'subscriptionpro' ),
                'subtitle' => __( 'Upload a CSV, map columns to internal fields, preview validation issues, and run the import in the background with progress polling.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-file-import',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Tools', 'subscriptionpro' ), $this->get_page_url( 'subscription-admin-tools' ), 'secondary', 'fa-solid fa-arrow-left' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Import Workflow', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-list-ol',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Workflow Steps', 'subscriptionpro' ), 'value' => '4', 'icon' => 'fa-solid fa-list-ol', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Supported Fields', 'subscriptionpro' ), 'value' => (string) count( $field_rows ), 'icon' => 'fa-solid fa-table-columns', 'class' => 'secondary' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Execution Mode', 'subscriptionpro' ), 'value' => __( 'Background Job', 'subscriptionpro' ), 'icon' => 'fa-solid fa-gears', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Safer Start', 'subscriptionpro' ), 'value' => __( 'Dry Run First', 'subscriptionpro' ), 'icon' => 'fa-solid fa-shield-halved', 'class' => 'warning' ] ],
                            ],
                        ],
                        [
                            'type'  => 'card',
                            'title' => __( 'Wizard', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-wand-magic-sparkles',
                            'data'  => [
                                [
                                    'type'  => 'list',
                                    'items' => [
                                        [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Step 1: upload a CSV exported from your legacy system or spreadsheet.', 'subscriptionpro' ) ],
                                        [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Step 2: map CSV headers to the supported fields used by the importer.', 'subscriptionpro' ) ],
                                        [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Step 3: run a dry preview before starting the background import job.', 'subscriptionpro' ) ],
                                        [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Step 4: monitor the progress bar until the import is complete.', 'subscriptionpro' ) ],
                                    ],
                                ],
                                [ 'type' => 'html', 'content' => $wizard ],
                            ],
                        ],
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 5,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Preflight Checklist', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-circle-check',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Make sure every row points to a real WordPress user email that already exists.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Plan slugs should match the plans already available in Billing.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use clean date values whenever possible so the importer can normalize them reliably.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Run the dry preview before the real import so row-level errors surface early.', 'subscriptionpro' ) ],
                                                ],
                                            ],
                                            [
                                                'type'       => 'alert-box',
                                                'alert_type' => 'info',
                                                'title'      => __( 'Importer Behavior', 'subscriptionpro' ),
                                                'message'    => __( 'Rows are processed in background chunks so you can monitor progress without locking the browser while the import runs.', 'subscriptionpro' ),
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 7,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Supported Mapping Fields', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-table-list',
                                        'data'  => [
                                            [
                                                'type'        => 'data-table',
                                                'id'          => 'subscriptionpro-import-supported-fields',
                                                'columns'     => [
                                                    'field' => [ 'title' => __( 'Importer Field', 'subscriptionpro' ) ],
                                                    'label' => [ 'title' => __( 'Meaning', 'subscriptionpro' ) ],
                                                ],
                                                'data'        => $field_rows,
                                                'searchable'  => true,
                                                'search_placeholder' => __( 'Search mapping fields…', 'subscriptionpro' ),
                                                'pagination'  => [ 'enabled' => count( $field_rows ) > 10, 'page_size' => 10 ],
                                                'empty_state' => [ 'title' => __( 'No importer fields are registered.', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
