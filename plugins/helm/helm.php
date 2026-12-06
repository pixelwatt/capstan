<?php
/**
 * Plugin Name:       HELM
 * Description:       A public directory of organizations, built on Capstan.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Requires Plugins:  capstan
 * Author:            Rob Clark
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       helm
 *
 * @package Helm
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'HELM_VERSION', '0.1.0' );
define( 'HELM_PLUGIN_FILE', __FILE__ );
define( 'HELM_REQUIRES_CAPSTAN_API', '1' );

/*
 * Classes live under src/ and follow PSR-4, so the plugin installs from a release zip with no build step.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Helm\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
