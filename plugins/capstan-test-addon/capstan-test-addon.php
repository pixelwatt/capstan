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
 * Classes live under src/ and follow PSR-4, so the plugin installs from a release zip with no build step.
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
