<?php
/**
 * Plugin Name:       Capstan
 * Description:       Accounts, organizations, members, permissions, approvals and notifications. The base that HELM and Capstan Events run on.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Author:            Rob Clark
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       capstan
 *
 * @package Capstan
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'CAPSTAN_VERSION', '0.1.0' );
define( 'CAPSTAN_PLUGIN_FILE', __FILE__ );

/*
 * The API version addons compare against. It rises only when the registration API changes in a way that breaks an addon.
 */
define( 'CAPSTAN_API_VERSION', '1' );

/*
 * Classes live under src/ and follow PSR-4, so the plugin installs from a release zip with no build step.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Capstan\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * The entry point to Capstan's services.
 *
 * Addons, dashboard sections and admin screens reach Capstan only through this.
 */
function capstan(): Capstan\Contracts\Capstan {
	return Capstan\Plugin::instance()->capstan();
}

/*
 * On each site's own requests: run the upgrade steps the site is missing, then let addons announce themselves.
 */
add_action( 'plugins_loaded', array( Capstan\Plugin::instance(), 'boot' ) );
