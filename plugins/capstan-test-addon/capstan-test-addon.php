<?php
/**
 * Plugin Name:       Capstan Test Addon
 * Description:       Registers one of everything an addon can register, and supplies callers and a reset for the contract tests. Never install it on a real site.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Requires Plugins:  capstan
 * Author:            Rob Clark
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       capstan-test-addon
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'CAPSTAN_TEST_ADDON_VERSION', '0.1.0' );
define( 'CAPSTAN_TEST_ADDON_PLUGIN_FILE', __FILE__ );

/*
 * Classes live under src/ and follow PSR-4, as in the other plugins. This one is never part of a release.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Capstan\\TestAddon\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/*
 * The test addon creates callers and records, so it runs only where WordPress reports a local
 * environment. Anywhere else it is switched off: the plugin stays active and this file stops here,
 * before anything is registered. All it leaves is a notice that says so.
 */
if ( ! Capstan\TestAddon\Environment::allows( wp_get_environment_type() ) ) {
	add_action( 'admin_notices', array( Capstan\TestAddon\SwitchedOff::class, 'render' ) );
	return;
}

/*
 * Callers and the known records are supplied by WP-CLI commands and by nothing else, so reaching
 * them takes a shell on the server and never a request to the site.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'capstan-test', Capstan\TestAddon\Cli\Command::class );
}
