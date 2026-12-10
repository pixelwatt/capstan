<?php
/**
 * The configuration WordPress's test library reads, for the integration suite.
 *
 * The test library empties the database it is given and installs WordPress in it on every run. So
 * the suite has a database of its own, on the same server as the site that wp-env runs, and this
 * file never names the site's database. The bootstrap creates the database before WordPress loads.
 *
 * WordPress's installer reads this file in a process of its own, without the bootstrap, so
 * everything it needs is worked out here.
 *
 * @package Capstan
 */

declare( strict_types=1 );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- These are WordPress's own constants and variables.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- A configuration file sets the table prefix.

/*
 * One database for the single-site run and one for the multisite run, so that the two can run at
 * the same time. WordPress's test library reads WP_MULTISITE the same way.
 */
define( 'DB_NAME', '1' === getenv( 'WP_MULTISITE' ) ? 'capstan_tests_multisite' : 'capstan_tests' );

if ( DB_NAME === getenv( 'WORDPRESS_DB_NAME' ) ) {
	fwrite( STDERR, "The integration suite will not run in the site's own database.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}

// Inside wp-env's containers the server is the "mysql" service, and these are its credentials.
define( 'DB_HOST', false !== getenv( 'WORDPRESS_DB_HOST' ) ? getenv( 'WORDPRESS_DB_HOST' ) : 'mysql' );
define( 'DB_USER', false !== getenv( 'WORDPRESS_DB_USER' ) ? getenv( 'WORDPRESS_DB_USER' ) : 'root' );
define( 'DB_PASSWORD', false !== getenv( 'WORDPRESS_DB_PASSWORD' ) ? getenv( 'WORDPRESS_DB_PASSWORD' ) : 'password' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_';

// Where WordPress itself is, inside wp-env's containers.
define( 'ABSPATH', '/var/www/html/' );

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Capstan integration tests' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );

define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );

/*
 * The test addon loads only where WordPress reports a local environment, so the suite declares one.
 *
 * A new request (Support/load-site.php) says what its site declares before it reads this file: it
 * defines WP_ENVIRONMENT_TYPE itself, or it defines CAPSTAN_TESTS_DECLARE_NO_ENVIRONMENT, for a
 * site that declares nothing, as most live sites do. Nothing is declared here then.
 */
if ( ! defined( 'WP_ENVIRONMENT_TYPE' ) && ! defined( 'CAPSTAN_TESTS_DECLARE_NO_ENVIRONMENT' ) ) {
	define( 'WP_ENVIRONMENT_TYPE', 'local' );
}

/*
 * Fixed values, for a database that holds nothing worth protecting. They exist so that cookies and
 * nonces can be made at all.
 */
define( 'AUTH_KEY', 'capstan integration tests: auth key' );
define( 'SECURE_AUTH_KEY', 'capstan integration tests: secure auth key' );
define( 'LOGGED_IN_KEY', 'capstan integration tests: logged in key' );
define( 'NONCE_KEY', 'capstan integration tests: nonce key' );
define( 'AUTH_SALT', 'capstan integration tests: auth salt' );
define( 'SECURE_AUTH_SALT', 'capstan integration tests: secure auth salt' );
define( 'LOGGED_IN_SALT', 'capstan integration tests: logged in salt' );
define( 'NONCE_SALT', 'capstan integration tests: nonce salt' );
