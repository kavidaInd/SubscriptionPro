<?php
/**
 * Plugin Name:       SubscriptionPro
 * Plugin URI:        https://subscriptionpro.in
 * Description:       A modular WordPress application framework cloned from the SubscriptionPro architecture and stripped of the security product modules.
 * Version:           1.0.2
 * Requires at least: 5.6
 * Requires PHP:      8.1
 * Author:            Vikas Bhardwaj
 * Author URI:        https://subscriptionpro.in
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       subscriptionpro
 * Domain Path:       /languages
 * Network:           true
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SUBSCRIPTIONPRO_VERSION', '1.0.2' );
define( 'SUBSCRIPTIONPRO_URL', plugin_dir_url( __FILE__ ) );
define( 'SUBSCRIPTIONPRO_PATH', plugin_dir_path( __FILE__ ) );
define( 'SUBSCRIPTIONPRO_BASENAME', plugin_basename( __FILE__ ) );
define( 'SUBSCRIPTIONPRO_MIN_PHP', '8.1' );
define( 'SUBSCRIPTIONPRO_MIN_WP', '5.6' );
define( 'SUBSCRIPTIONPRO_DB_VERSION', '1.0.0' );

spl_autoload_register(
    static function ( string $class ): void {
        $prefix   = 'SubscriptionPro\\';
        $base_dir = __DIR__ . '/includes/';

        if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
            return;
        }

        $relative   = substr( $class, strlen( $prefix ) );
        $parts      = explode( '\\', $relative );
        $class_name = array_pop( $parts );
        $dir        = $base_dir . ( $parts ? strtolower( implode( '/', $parts ) ) . '/' : '' );
        $kebab      = strtolower( preg_replace( '/(?<!^)[A-Z]/', '-$0', $class_name ) );
        $candidates = [
            $dir . 'class-' . $kebab . '.php',
            $dir . 'interface-' . $kebab . '.php',
            $dir . 'trait-' . $kebab . '.php',
            $dir . 'abstract-' . $kebab . '.php',
        ];

        if ( str_starts_with( $kebab, 'interface-' ) ) {
            $candidates[] = $dir . $kebab . '.php';
        }

        foreach ( $candidates as $file ) {
            if ( file_exists( $file ) ) {
                require_once $file;
                return;
            }
        }
    }
);

require_once SUBSCRIPTIONPRO_PATH . 'includes/class-plugin.php';
require_once SUBSCRIPTIONPRO_PATH . 'includes/lifecycle.php';

/**
 * Main accessor for the framework plugin.
 */
function subscriptionpro(): Plugin {
    return Plugin::get_instance();
}

function subscriptionpro_get_option( string $key, $default = false ) {
    return subscriptionpro()->get_option( $key, $default );
}

function subscriptionpro_update_option( string $key, $value ): bool {
    return subscriptionpro()->update_option( $key, $value );
}

function subscriptionpro_get_capability(): string {
    return subscriptionpro()->get_capability();
}

add_action( 'plugins_loaded', __NAMESPACE__ . '\\subscriptionpro', 5 );

register_activation_hook( __FILE__, __NAMESPACE__ . '\\subscriptionpro_activate' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\subscriptionpro_deactivate' );
register_uninstall_hook( __FILE__, __NAMESPACE__ . '\\subscriptionpro_uninstall' );
