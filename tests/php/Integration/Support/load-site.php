<?php
/**
 * Loads WordPress from the suite's database as a new request to one site would, and prints what a
 * probe found there. Run by Request::run(), in a process of its own.
 *
 * Arguments, as one JSON object: "path", the site's path such as "/" or "/second/"; "environment",
 * what WP_ENVIRONMENT_TYPE is, or null for a site that declares no environment type at all; "cli",
 * whether to load as WP-CLI does, with a stand-in for the WP_CLI class that records each command
 * added; and "probe", what to report.
 *
 * @package Capstan
 */

declare( strict_types=1 );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A request of its own, for a test.

$capstan_request = json_decode( (string) ( $argv[1] ?? '{}' ), true );
if ( ! is_array( $capstan_request ) ) {
	fwrite( STDERR, "load-site.php takes one JSON object.\n" );
	exit( 2 );
}

/*
 * What the site declares is settled before the suite's configuration is read, and the configuration
 * then declares nothing of its own. An "environment" that is null is a site that declares no
 * environment type: the constant stays undefined, and WordPress reports what it reports for such a
 * site. An "environment" that is left out is a local site, as the suite's own is.
 */
if ( array_key_exists( 'environment', $capstan_request ) && null === $capstan_request['environment'] ) {
	define( 'CAPSTAN_TESTS_DECLARE_NO_ENVIRONMENT', true );
} else {
	define( 'WP_ENVIRONMENT_TYPE', (string) ( $capstan_request['environment'] ?? 'local' ) );
}
define( 'DISABLE_WP_CRON', true );
global $table_prefix;
require dirname( __DIR__ ) . '/wp-tests-config.php';

if ( '1' === getenv( 'WP_MULTISITE' ) ) {
	define( 'MULTISITE', true );
	define( 'SUBDOMAIN_INSTALL', false );
	define( 'DOMAIN_CURRENT_SITE', WP_TESTS_DOMAIN );
	define( 'PATH_CURRENT_SITE', '/' );
	define( 'SITE_ID_CURRENT_SITE', 1 );
	define( 'BLOG_ID_CURRENT_SITE', 1 );
}

$capstan_path              = (string) ( $capstan_request['path'] ?? '/' );
$_SERVER['HTTP_HOST']      = WP_TESTS_DOMAIN;
$_SERVER['SERVER_NAME']    = WP_TESTS_DOMAIN;
$_SERVER['REQUEST_URI']    = $capstan_path;
$_SERVER['PHP_SELF']       = $capstan_path . 'index.php';
$_SERVER['SERVER_PORT']    = '80';
$_SERVER['REQUEST_METHOD'] = 'GET';

// WordPress and the plugins read a WP_CLI that is false as they read one that is not defined.
define( 'WP_CLI', ! empty( $capstan_request['cli'] ) );
if ( WP_CLI ) {
	$GLOBALS['capstan_wp_cli_commands'] = array();
	require __DIR__ . '/wp-cli-stand-in.php';
}

/**
 * How many callbacks each hook has now, by name.
 *
 * @return array<string, int>
 */
function capstan_request_hook_counts(): array {
	$counts = array();
	foreach ( $GLOBALS['wp_filter'] as $hook => $wp_hook ) {
		$counts[ (string) $hook ] = array_sum( array_map( 'count', $wp_hook->callbacks ) );
	}
	return $counts;
}

/*
 * The hooks that gained a callback while the test addon's file loaded, whoever's the callback is:
 * WordPress fires plugin_loaded after each plugin's file, so the counts after the plugin before it,
 * or after the must-use plugins, are the counts before it.
 */
$GLOBALS['capstan_hooks_before']   = array();
$GLOBALS['capstan_hooks_by_addon'] = array();

/*
 * The same plugins as the suite, active the same way: the suite's bootstrap answers for the option,
 * so the database holds no list of them.
 */
$GLOBALS['wp_filter'] = array(
	'muplugins_loaded'          => array(
		PHP_INT_MAX => array(
			array(
				'function'      => static function (): void {
					$GLOBALS['capstan_hooks_before'] = capstan_request_hook_counts();
				},
				'accepted_args' => 0,
			),
		),
	),
	'plugin_loaded'             => array(
		PHP_INT_MAX => array(
			array(
				'function'      => static function ( string $plugin ): void {
					$now = capstan_request_hook_counts();
					if ( str_ends_with( wp_normalize_path( $plugin ), '/capstan-test-addon/capstan-test-addon.php' ) ) {
						foreach ( $now as $hook => $count ) {
							if ( $count > ( $GLOBALS['capstan_hooks_before'][ $hook ] ?? 0 ) ) {
								$GLOBALS['capstan_hooks_by_addon'][] = $hook;
							}
						}
					}
					$GLOBALS['capstan_hooks_before'] = $now;
				},
				'accepted_args' => 1,
			),
		),
	),
	'pre_option_active_plugins' => array(
		10 => array(
			array(
				'function'      => static fn (): array => array(
					'capstan-events/capstan-events.php',
					'capstan-test-addon/capstan-test-addon.php',
					'capstan/capstan.php',
					'helm/helm.php',
				),
				'accepted_args' => 1,
			),
		),
	),
);

ob_start();
require ABSPATH . 'wp-settings.php';
$capstan_noise = (string) ob_get_clean();

/**
 * The hooks the test addon added to, by name: those that gained a callback while its file loaded,
 * and those that hold a callback of its own now.
 *
 * @return list<string>
 */
function capstan_request_test_addon_hooks(): array {
	$found = $GLOBALS['capstan_hooks_by_addon'];
	foreach ( $GLOBALS['wp_filter'] as $hook => $wp_hook ) {
		foreach ( $wp_hook->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				$owner    = null;
				if ( is_string( $function ) ) {
					$owner = $function;
				} elseif ( is_array( $function ) ) {
					$owner = is_object( $function[0] ) ? get_class( $function[0] ) : (string) $function[0];
				} elseif ( $function instanceof Closure ) {
					$owner = (string) ( new ReflectionFunction( $function ) )->getFileName();
				}
				if ( null !== $owner && ( str_starts_with( $owner, 'Capstan\\TestAddon\\' ) || str_contains( $owner, '/capstan-test-addon/' ) ) ) {
					$found[] = (string) $hook;
				}
			}
		}
	}
	$found = array_values( array_diff( array_unique( $found ), array( 'plugin_loaded', 'muplugins_loaded' ) ) );
	sort( $found );
	return $found;
}

$capstan_found = array(
	'blog'  => get_current_blog_id(),
	'noise' => $capstan_noise,
);

switch ( $capstan_request['probe'] ?? '' ) {
	case 'schema':
		try {
			capstan()->site()->discovery();
			$capstan_found['refusal'] = null;
		} catch ( Throwable $capstan_error ) {
			$capstan_found['refusal'] = get_class( $capstan_error );
		}
		$capstan_found['version'] = get_option( 'capstan_schema_version', null );
		break;

	case 'seed':
		try {
			$capstan_known            = ( new Capstan\TestAddon\Seeder( Capstan\TestAddon\Fixtures\Fixtures::all() ) )->seed();
			$capstan_found['refused'] = null;
			$capstan_found['callers'] = $capstan_known->callers();
		} catch ( Capstan\TestAddon\Refused $capstan_refused ) {
			$capstan_found['refused'] = $capstan_refused->getMessage();
		}
		break;

	case 'test-addon':
		$capstan_found['environment'] = wp_get_environment_type();
		$capstan_found['loaded']      = defined( 'CAPSTAN_TEST_ADDON_VERSION' );
		$capstan_found['active']      = in_array( 'capstan-test-addon/capstan-test-addon.php', (array) get_option( 'active_plugins' ), true );
		$capstan_found['deactivated'] = did_action( 'deactivate_capstan-test-addon/capstan-test-addon.php' );
		$capstan_found['commands']    = WP_CLI ? $GLOBALS['capstan_wp_cli_commands'] : null;
		$capstan_found['hooks']       = capstan_request_test_addon_hooks();
		$capstan_found['routes']      = array_values( array_filter( array_keys( rest_get_server()->get_routes() ), static fn ( string $route ): bool => str_contains( $route, 'capstan-test' ) ) );
		break;
}

echo "\nCAPSTAN-REQUEST " . wp_json_encode( $capstan_found ) . "\n";
