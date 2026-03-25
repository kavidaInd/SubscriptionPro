<?php
/**
 * Subscription importer.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\subscription_admin\db\AdminActionLogsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriptionImporter {

    private const JOBS_OPTION = 'subscriptionpro_subscription_import_jobs';

    private Plugin $plugin;

    private ManualSubscriptionCreator $creator;

    private PlansTable $plans;

    private AdminActionLogsTable $logs;

    public function __construct( Plugin $plugin ) {
        $this->plugin  = $plugin;
        $this->creator = new ManualSubscriptionCreator( $plugin );
        $this->plans   = new PlansTable();
        $this->logs    = new AdminActionLogsTable();
    }

    public function parse_csv( string $file_path, array $column_map ): array {
        $rows = [];

        if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
            return $rows;
        }

        $handle  = fopen( $file_path, 'rb' );
        $headers = $handle ? fgetcsv( $handle ) : false;

        if ( ! $handle || false === $headers ) {
            if ( is_resource( $handle ) ) {
                fclose( $handle );
            }

            return $rows;
        }

        $headers = array_map( static fn( $header ) => sanitize_text_field( (string) $header ), $headers );

        while ( ( $record = fgetcsv( $handle ) ) !== false ) {
            $mapped = [];

            foreach ( $headers as $index => $header ) {
                $target = $column_map[ $header ] ?? $column_map[ (string) $index ] ?? '';

                if ( '' === $target || '__skip__' === $target ) {
                    continue;
                }

                $mapped[ $target ] = isset( $record[ $index ] ) ? trim( (string) $record[ $index ] ) : '';
            }

            if ( ! empty( $mapped ) ) {
                $rows[] = $mapped;
            }
        }

        fclose( $handle );

        return $rows;
    }

    public function validate_row( array $row ): array {
        $errors = [];

        $email     = sanitize_email( (string) ( $row['user_email'] ?? '' ) );
        $plan_slug = sanitize_title( (string) ( $row['plan_slug'] ?? '' ) );
        $status    = sanitize_key( (string) ( $row['status'] ?? 'active' ) );
        $start     = (string) ( $row['start_date'] ?? '' );
        $end       = (string) ( $row['end_date'] ?? '' );

        if ( ! $email || ! get_user_by( 'email', $email ) ) {
            $errors[] = __( 'User email does not exist.', 'subscriptionpro' );
        }

        if ( ! $plan_slug || ! $this->plans->find_by_slug( $plan_slug ) ) {
            $errors[] = __( 'Plan slug does not exist.', 'subscriptionpro' );
        }

        if ( '' !== $start && false === strtotime( $start ) ) {
            $errors[] = __( 'Start date is invalid.', 'subscriptionpro' );
        }

        if ( '' !== $end && false === strtotime( $end ) ) {
            $errors[] = __( 'End date is invalid.', 'subscriptionpro' );
        }

        if ( '' !== $start && '' !== $end && false !== strtotime( $start ) && false !== strtotime( $end ) && strtotime( $end ) < strtotime( $start ) ) {
            $errors[] = __( 'End date must be after the start date.', 'subscriptionpro' );
        }

        if ( ! in_array( $status, [ 'incomplete', 'trialing', 'active', 'past_due', 'paused', 'cancelled' ], true ) ) {
            $errors[] = __( 'Status is not valid.', 'subscriptionpro' );
        }

        return [
            'valid'  => empty( $errors ),
            'errors' => $errors,
        ];
    }

    public function import_row( array $row ): bool {
        $validation = $this->validate_row( $row );

        if ( ! $validation['valid'] ) {
            return false;
        }

        $user = get_user_by( 'email', sanitize_email( (string) $row['user_email'] ) );
        $plan = $this->plans->find_by_slug( sanitize_title( (string) $row['plan_slug'] ) );

        if ( ! $user || ! $plan ) {
            return false;
        }

        $subscription_id = $this->creator->create(
            [
                'user_id'        => (int) $user->ID,
                'plan_id'        => (int) $plan['id'],
                'start_date'     => (string) ( $row['start_date'] ?? '' ),
                'end_date'       => (string) ( $row['end_date'] ?? '' ),
                'status'         => (string) ( $row['status'] ?? 'active' ),
                'internal_notes' => (string) ( $row['notes'] ?? '' ),
            ]
        );

        return $subscription_id > 0;
    }

    public function dry_run( string $file_path, array $column_map ): array {
        $rows          = $this->parse_csv( $file_path, $column_map );
        $errors_by_row = [];
        $valid         = 0;
        $invalid       = 0;

        foreach ( $rows as $index => $row ) {
            $validation = $this->validate_row( $row );

            if ( $validation['valid'] ) {
                ++$valid;
            } else {
                ++$invalid;
                $errors_by_row[ $index + 2 ] = $validation['errors'];
            }
        }

        return [
            'total'         => count( $rows ),
            'valid'         => $valid,
            'invalid'       => $invalid,
            'errors_by_row' => $errors_by_row,
        ];
    }

    public function get_internal_fields(): array {
        return [
            'user_email' => __( 'User Email', 'subscriptionpro' ),
            'plan_slug'  => __( 'Plan Slug', 'subscriptionpro' ),
            'start_date' => __( 'Start Date', 'subscriptionpro' ),
            'end_date'   => __( 'End Date', 'subscriptionpro' ),
            'status'     => __( 'Status', 'subscriptionpro' ),
            'notes'      => __( 'Notes', 'subscriptionpro' ),
        ];
    }

    public function create_job( string $file_path, array $column_map ): string {
        $jobs          = $this->get_jobs();
        $rows          = $this->parse_csv( $file_path, $column_map );
        $dry_run       = $this->dry_run( $file_path, $column_map );
        $token         = wp_generate_uuid4();
        $jobs[ $token ] = [
            'token'      => $token,
            'file_path'  => $file_path,
            'column_map' => $column_map,
            'offset'     => 0,
            'chunk_size' => 50,
            'total'      => count( $rows ),
            'imported'   => 0,
            'failed'     => 0,
            'status'     => 'queued',
            'errors'     => [],
            'summary'    => $dry_run,
            'created_by' => get_current_user_id(),
            'created_at' => current_time( 'mysql' ),
            'updated_at' => current_time( 'mysql' ),
        ];

        update_option( self::JOBS_OPTION, $jobs, false );

        return $token;
    }

    public function get_job( string $token ): ?array {
        $jobs = $this->get_jobs();

        return $jobs[ $token ] ?? null;
    }

    public function process_job( string $token, int $chunk_size = 50 ): array {
        $jobs = $this->get_jobs();
        $job  = $jobs[ $token ] ?? null;

        if ( ! $job ) {
            return [ 'status' => 'missing' ];
        }

        $rows  = $this->parse_csv( (string) $job['file_path'], (array) $job['column_map'] );
        $slice = array_slice( $rows, (int) $job['offset'], $chunk_size );

        if ( empty( $slice ) ) {
            $job['status']     = 'completed';
            $job['updated_at'] = current_time( 'mysql' );
            $jobs[ $token ]    = $job;
            update_option( self::JOBS_OPTION, $jobs, false );

            return $job;
        }

        $job['status'] = 'processing';

        foreach ( $slice as $index => $row ) {
            if ( $this->import_row( $row ) ) {
                ++$job['imported'];
            } else {
                ++$job['failed'];
                $job['errors'][ (int) $job['offset'] + $index + 2 ] = __( 'Row import failed.', 'subscriptionpro' );
            }
        }

        $job['offset']     = min( (int) $job['total'], (int) $job['offset'] + count( $slice ) );
        $job['updated_at'] = current_time( 'mysql' );

        if ( (int) $job['offset'] >= (int) $job['total'] ) {
            $job['status'] = 'completed';
            $this->log_action(
                'subscription_import_completed',
                'import',
                0,
                [
                    'token'    => $token,
                    'imported' => $job['imported'],
                    'failed'   => $job['failed'],
                ]
            );
        }

        $jobs[ $token ] = $job;
        update_option( self::JOBS_OPTION, $jobs, false );

        return $job;
    }

    private function get_jobs(): array {
        $jobs = get_option( self::JOBS_OPTION, [] );

        return is_array( $jobs ) ? $jobs : [];
    }

    private function log_action( string $action_type, string $target_type, int $target_id, array $details ): void {
        $now = current_time( 'mysql' );

        $this->logs->insert(
            [
                'admin_user_id' => get_current_user_id(),
                'action_type'   => $action_type,
                'target_type'   => $target_type,
                'target_id'     => $target_id,
                'details'       => $details,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]
        );
    }
}
