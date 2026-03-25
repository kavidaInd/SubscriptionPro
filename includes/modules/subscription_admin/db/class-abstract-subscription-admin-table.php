<?php
/**
 * Shared BaseTable-backed layer for subscription admin tables.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscription_admin\db;

use SubscriptionPro\db\BaseTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

abstract class AbstractSubscriptionAdminTable extends BaseTable {

    protected array $required_columns = [];

    protected array $json_columns = [];

    protected string $default_orderby = 'id';

    protected string $default_order = 'DESC';

    abstract public function get_create_sql(): string;

    abstract protected function sanitize_row( array $data ): array;

    public function get_table_name(): string {
        global $wpdb;

        return $wpdb->prefix . $this->table_name;
    }

    public function create_table(): bool {
        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        dbDelta( $this->get_create_sql() );

        return true;
    }

    public function find( int $id ): ?array {
        $row = $this->get( $id, false );

        return is_array( $row ) ? $this->normalize_row( $row ) : null;
    }

    public function find_where( array $conditions, int $limit, int $offset ): array {
        $rows = (array) $this->get_by( $conditions, $limit, $this->default_orderby, $this->default_order, $offset, false );

        return array_map( [ $this, 'normalize_row' ], $rows );
    }

    protected function validate_data( $data ) {
        $data = is_array( $data ) ? $data : [];

        foreach ( $this->required_columns as $column ) {
            if ( ! array_key_exists( $column, $data ) ) {
                return false;
            }

            $value = $data[ $column ];

            if ( is_string( $value ) && '' === trim( $value ) ) {
                return false;
            }

            if ( in_array( $column, [ 'admin_user_id', 'subscription_id', 'invoice_id' ], true ) && (int) $value <= 0 ) {
                return false;
            }
        }

        return $data;
    }

    protected function sanitize_data( $data ): array {
        $row = $this->sanitize_row( is_array( $data ) ? $data : [] );

        foreach ( $this->json_columns as $column ) {
            if ( ! array_key_exists( $column, $row ) ) {
                continue;
            }

            if ( null === $row[ $column ] ) {
                $row[ $column ] = wp_json_encode( [] );
                continue;
            }

            if ( is_array( $row[ $column ] ) || is_object( $row[ $column ] ) ) {
                $row[ $column ] = wp_json_encode( $row[ $column ] );
            }
        }

        return $row;
    }

    protected function normalize_row( array $row ): array {
        $row = wp_parse_args( $row, $this->get_defaults() );

        foreach ( $this->json_columns as $column ) {
            if ( ! array_key_exists( $column, $row ) ) {
                continue;
            }

            if ( is_array( $row[ $column ] ) ) {
                continue;
            }

            $decoded = json_decode( (string) $row[ $column ], true );
            $row[ $column ] = is_array( $decoded ) ? $decoded : [];
        }

        if ( isset( $row['id'] ) ) {
            $row['id'] = (int) $row['id'];
        }

        return $row;
    }

    protected function field( array &$output, array $data, string $key, callable $sanitize ): void {
        if ( array_key_exists( $key, $data ) ) {
            $output[ $key ] = $sanitize( $data[ $key ] );
        }
    }
}
