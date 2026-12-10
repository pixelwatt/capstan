<?php
/**
 * Loads WordPress from the suite's database as a new request to one site would, and prints what a
 * probe found there. Run by Request::run(), in a process of its own.
 *
 * Arguments, as one JSON object: "path", the site's path such as "/" or "/second/"; "environment",
 * what WP_ENVIRONMENT_TYPE is; "cli", whether to load as WP-CLI does, with a stand-in for the WP_CLI
 * class that records each command added; and "probe", what to report.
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
 * The environment is set before the suite's configuration, which also names it. Its second define()
 * is then refused with a warning, which is not this request's to report.
 */
define( 'WP_ENVIRONMENT_TYPE', (string) ( $capstan_request['environment'] ?? 'local' ) );
define( 'DISABLE_WP_CRON', true );
set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
	static fn ( int $errno, string $message ): bool => str_contains( $message, 'WP_ENVIRONMENT_TYPE' ) && str_contains( $message, 'already defined' ),
	E_WARNING
);
global $table_prefix;
require dirname( __DIR__ ) . '/wp-tests-config.php';
restore_error_handler();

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

/*
 * The same plugins as the suite, active the same way: the suite's bootstrap answers for the option,
 * so the database holds no list of them.
 */
$GLOBALS['wp_filter'] = array(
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
 * The hooks that have a callback from the test addon, by name.
 *
 * @return list<string>
 */
function capstan_request_test_addon_hooks(): array {
	$found = array();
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
	return array_values( array_unique( $found ) );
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
