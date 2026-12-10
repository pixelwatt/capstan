<?php
/**
 * Reads option rows as the database holds them.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\Support;

/**
 * Reads and writes option rows as the database holds them, past the options API and its cache, on
 * the test's own connection. Every statement commits, in a CommittingTestCase.
 */
final class Rows {

	/**
	 * The value of a row, or null when there is no row.
	 *
	 * @param string   $option The option's name.
	 * @param int|null $site   The site, or null for the current one.
	 */
	public static function get( string $option, ?int $site = null ): ?string {
		global $wpdb;
		$table = null === $site ? $wpdb->options : $wpdb->get_blog_prefix( $site ) . 'options';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The row itself.
		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $table, $option ) );
		return null === $value ? null : (string) $value;
	}

	/**
	 * Writes a row, replacing any, as another request would have written it.
	 *
	 * @param string   $option The option's name.
	 * @param string   $value  The value.
	 * @param int|null $site   The site, or null for the current one.
	 */
	public static function put( string $option, string $value, ?int $site = null ): void {
		global $wpdb;
		$table = null === $site ? $wpdb->options : $wpdb->get_blog_prefix( $site ) . 'options';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The row itself.
		$wpdb->query( $wpdb->prepare( 'REPLACE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $table, $option, $value, 'on' ) );
	}

	/**
	 * Removes a row.
	 *
	 * @param string   $option The option's name.
	 * @param int|null $site   The site, or null for the current one.
	 */
	public static function delete( string $option, ?int $site = null ): void {
		global $wpdb;
		$table = null === $site ? $wpdb->options : $wpdb->get_blog_prefix( $site ) . 'options';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The row itself.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s', $table, $option ) );
	}
}
