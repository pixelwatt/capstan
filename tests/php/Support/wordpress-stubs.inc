<?php
/**
 * A stand-in for the few WordPress functions Capstan calls while it boots and draws its notices.
 *
 * Only for a test that runs in a process of its own: it defines global functions, which would clash
 * with WordPress. It is not WordPress. Each function records what it was asked in $capstan_wp, so a
 * test can see what Capstan did.
 *
 * Kept as .inc so that the coding standards and PHPStan, which know WordPress's real functions, do
 * not read it as a second definition of them.
 *
 * @package Capstan
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || define( 'ABSPATH', sys_get_temp_dir() . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['capstan_wp'] = array(
	'options'  => array(),
	'writes'   => array(),
	'actions'  => array(),
	'fired'    => array(),
	'notices'  => array(),
	'domains'  => array(),
	'asked'    => array(),
	'caps'     => array(),
	'db'       => array(),
	'errors'   => array(),
);

/**
 * The options table, and any statement sent past the options API.
 */
final class Capstan_Test_Wpdb {

	public string $prefix     = 'wp_';
	public string $options    = 'wp_options';
	public string $last_error = '';

	public function __call( string $name, array $args ) {
		$GLOBALS['capstan_wp']['db'][] = $name;
		return 'prepare' === $name ? (string) $args[0] : null;
	}
}
$GLOBALS['wpdb'] = new Capstan_Test_Wpdb();

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['capstan_wp']['actions'][ $hook ][] = $callback;
	return true;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_action( $hook, $callback, $priority, $args );
}
function do_action( $hook, ...$args ) {
	$GLOBALS['capstan_wp']['fired'][] = array( $hook, $args );
	foreach ( $GLOBALS['capstan_wp']['actions'][ $hook ] ?? array() as $callback ) {
		$callback( ...$args );
	}
}
function did_action( $hook ) {
	return count( array_filter( $GLOBALS['capstan_wp']['fired'], static fn( $fired ) => $fired[0] === $hook ) );
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
function is_admin() {
	return true;
}
function get_option( $name, $fallback = false ) {
	return array_key_exists( $name, $GLOBALS['capstan_wp']['options'] ) ? $GLOBALS['capstan_wp']['options'][ $name ] : $fallback;
}
function add_option( $name, $value = '', $deprecated = '', $autoload = null ) {
	$GLOBALS['capstan_wp']['writes'][] = array( 'add', $name );
	if ( array_key_exists( $name, $GLOBALS['capstan_wp']['options'] ) ) {
		return false;
	}
	$GLOBALS['capstan_wp']['options'][ $name ] = $value;
	return true;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['capstan_wp']['writes'][]         = array( 'update', $name );
	$GLOBALS['capstan_wp']['options'][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	$GLOBALS['capstan_wp']['writes'][] = array( 'delete', $name );
	unset( $GLOBALS['capstan_wp']['options'][ $name ] );
	return true;
}
function wp_cache_delete( $key, $group = '' ) {
	return true;
}
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	return json_encode( $value, $flags, $depth );
}
function wp_trigger_error( $function_name, $message, $level = E_USER_NOTICE ) {
	$GLOBALS['capstan_wp']['errors'][] = $message;
}
function current_user_can( $capability, ...$args ) {
	$GLOBALS['capstan_wp']['asked'][] = $capability;
	return in_array( $capability, $GLOBALS['capstan_wp']['caps'], true );
}
function __( $text, $domain = 'default' ) {
	$GLOBALS['capstan_wp']['domains'][] = $domain;
	return $text;
}
function _x( $text, $context, $domain = 'default' ) {
	return __( $text, $domain );
}
function _n( $single, $plural, $number, $domain = 'default' ) {
	$GLOBALS['capstan_wp']['domains'][] = $domain;
	return 1 === $number ? $single : $plural;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $text ) {
	return esc_html( $text );
}
function esc_html__( $text, $domain = 'default' ) {
	return esc_html( __( $text, $domain ) );
}
function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, $decimals );
}
/*
 * The site's plugins folder. A test sets $capstan_wp['plugin_dir'] to make a folder of its own
 * fixtures stand for it. These two follow WordPress's own, less its handling of symbolic links.
 */
function wp_normalize_path( $path ) {
	$path = str_replace( '\\', '/', (string) $path );
	return (string) preg_replace( '|(?<=.)/+|', '/', $path );
}
function plugin_basename( $file ) {
	$file       = wp_normalize_path( $file );
	$plugin_dir = wp_normalize_path( $GLOBALS['capstan_wp']['plugin_dir'] ?? '/nowhere/wp-content/plugins' );
	$file       = (string) preg_replace( '#^' . preg_quote( $plugin_dir, '#' ) . '/#', '', $file );
	return trim( $file, '/' );
}
function wp_admin_notice( $message, $args = array() ) {
	$GLOBALS['capstan_wp']['notices'][] = array(
		'message' => $message,
		'args'    => $args,
	);
}
