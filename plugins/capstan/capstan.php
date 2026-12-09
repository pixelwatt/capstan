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
 * The API version, which an addon's minimum is compared against (decision 70). It is a whole number
 * from 1 up, written without leading zeros (decision 80), and only ever means a minimum, so an addon
 * that asks for 1 runs on 2. It rises by one each time the registration API or a service gains
 * something an addon can depend on. A change that would break addons is a new major version of
 * Capstan, and this check does not cover it.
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
 * Addons, dashboard sections and admin screens reach Capstan only through this. Every service refuses
 * until Capstan has checked, when plugins have loaded, that the site's schema is current. The registry
 * answers at any time.
 */
function capstan(): Capstan\Contracts\Capstan {
	return Capstan\Plugin::instance()->capstan();
}

/*
 * On each site's own requests: run the upgrade steps the site is missing, where its data is kept in
 * its own database, then let addons announce themselves.
 */
add_action( 'plugins_loaded', array( Capstan\Plugin::instance(), 'boot' ) );
