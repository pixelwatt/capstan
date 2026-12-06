<?php
/**
 * Plugin Name:       Capstan Events
 * Description:       Pulls each organization's events from outside calendars and writes them into the site's calendar plugin. Built on Capstan.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Requires Plugins:  capstan
 * Author:            Rob Clark
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       capstan-events
 *
 * @package Capstan\Events
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'CAPSTAN_EVENTS_VERSION', '0.1.0' );
define( 'CAPSTAN_EVENTS_PLUGIN_FILE', __FILE__ );
define( 'CAPSTAN_EVENTS_REQUIRES_CAPSTAN_API', '1' );

/*
 * Classes live under src/ and follow PSR-4, so the plugin installs from a release zip with no build step.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Capstan\\Events\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
