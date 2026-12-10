<?php
/**
 * Bootstrap for the integration suite, which runs inside WordPress with a real database.
 *
 * It runs in the WordPress container that wp-env starts: `npm run test:integration`. It installs
 * WordPress in a database of its own, which it empties first, so every run starts from nothing and
 * Capstan upgrades from nothing. The four plugins are active, as they are on the site wp-env runs.
 * With WP_MULTISITE=1 the install is a network, and a second site is added to it.
 *
 * @package Capstan
 */

declare( strict_types=1 );

use Capstan\Tests\Integration\Sites;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- WordPress's test library names these.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- No WordPress is loaded to report through yet.

/*
 * PHPUnit reads this file inside a function, so the table prefix that the configuration sets has to
 * be named as a global first. WordPress's own bootstrap does the same.
 */
global $table_prefix;

$capstan_repo   = dirname( __DIR__, 3 );
$capstan_loader = require $capstan_repo . '/vendor/autoload.php';

/*
 * On a site each plugin loads its own classes, with the autoloader in its main file. Composer knows
 * the same namespaces, for the unit tests, and would load the classes from the repository's folder
 * and not from the plugins folder. So Composer forgets them here, and a plugin whose own autoloader
 * is broken fails in this suite as it would on a site. The tests' own classes stay with Composer.
 */
foreach ( array( 'Capstan\\Events\\', 'Capstan\\TestAddon\\', 'Capstan\\', 'Helm\\' ) as $capstan_prefix ) {
	$capstan_loader->setPsr4( $capstan_prefix, array() );
}

$capstan_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( false === $capstan_tests_dir || ! is_readable( $capstan_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress's test library was not found. The integration suite runs inside the WordPress that wp-env starts: npm run test:integration\n" );
	exit( 1 );
}

define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $capstan_repo . '/vendor/yoast/phpunit-polyfills' );

// WordPress's bootstrap reads the same file, once, so this is the only time it runs in this process.
require_once WP_TESTS_CONFIG_FILE_PATH;

/*
 * Every run starts from an empty database. WordPress's installer drops only the tables it knows, so
 * a second site's tables or one of Capstan's own would otherwise be left from the run before, and
 * an upgrade step would meet a table that a new site does not have.
 */
// phpcs:disable WordPress.DB.RestrictedFunctions -- WordPress is not loaded yet, and wpdb cannot make the database it connects to.
mysqli_report( MYSQLI_REPORT_OFF );
$capstan_server = mysqli_connect( DB_HOST, DB_USER, DB_PASSWORD );
if (
	false === $capstan_server
	|| ! mysqli_query( $capstan_server, 'DROP DATABASE IF EXISTS `' . DB_NAME . '`' )
	|| ! mysqli_query( $capstan_server, 'CREATE DATABASE `' . DB_NAME . '`' )
) {
	fwrite( STDERR, 'The database for the integration suite could not be made: ' . ( false === $capstan_server ? mysqli_connect_error() : mysqli_error( $capstan_server ) ) . "\n" );
	exit( 1 );
}
mysqli_close( $capstan_server );
// phpcs:enable WordPress.DB.RestrictedFunctions

/*
 * The four plugins are active, and WordPress loads them itself, in the order it would on a site.
 * On a network the same list answers for every site.
 */
$GLOBALS['wp_tests_options'] = array(
	'active_plugins' => array(
		'capstan-events/capstan-events.php',
		'capstan-test-addon/capstan-test-addon.php',
		'capstan/capstan.php',
		'helm/helm.php',
	),
);

require_once $capstan_tests_dir . '/includes/bootstrap.php';

/*
 * The suite proves nothing about a site if the plugins are not the ones WordPress loaded from its
 * plugins folder, so that is checked once, here.
 */
foreach ( array( 'capstan', 'helm', 'capstan-events', 'capstan-test-addon' ) as $capstan_plugin ) {
	$capstan_main_file = wp_normalize_path( WP_PLUGIN_DIR . '/' . $capstan_plugin . '/' . $capstan_plugin . '.php' );
	if ( ! in_array( $capstan_main_file, array_map( 'wp_normalize_path', get_included_files() ), true ) ) {
		fwrite( STDERR, "WordPress did not load the plugin $capstan_plugin from its plugins folder.\n" );
		exit( 1 );
	}
}
$capstan_core_file = (string) ( new ReflectionClass( Capstan\Plugin::class ) )->getFileName();
if ( ! str_starts_with( wp_normalize_path( $capstan_core_file ), wp_normalize_path( WP_PLUGIN_DIR ) . '/' ) ) {
	fwrite( STDERR, "Capstan's classes were loaded from $capstan_core_file, and not from the plugins folder.\n" );
	exit( 1 );
}

if ( is_multisite() ) {
	Sites::add_second();
}
