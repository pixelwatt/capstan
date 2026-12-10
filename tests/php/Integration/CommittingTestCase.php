<?php
/**
 * The base of a test about two requests at once.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration;

/**
 * The base of a test about two requests at once.
 *
 * WordPress's test case runs each test inside a transaction. A second connection cannot see into
 * it, and blocks when it writes a row the transaction has written. So a test of this kind commits
 * what it writes, as a request on a site does.
 *
 * Because nothing is rolled back, this class puts back what such a test is expected to change: the
 * options of Capstan and its addons, on each site. A test that commits anything else, such as a row
 * in a table, removes it in its own tear_down().
 */
abstract class CommittingTestCase extends TestCase {

	/**
	 * The option names this class puts back, as LIKE patterns: Capstan's and its addons'.
	 */
	private const KEPT = array( 'capstan\_%', 'helm\_%' );

	/**
	 * The other requests a test has run something as: each has a connection and an object cache.
	 *
	 * @var array<string, array{connection: \wpdb, cache: \WP_Object_Cache}>
	 */
	private array $requests = array();

	/**
	 * The options as they were before the test: for each options table, each row.
	 *
	 * @var array<string, list<array{option_name: string, option_value: string, autoload: string}>>
	 */
	private array $before = array();

	/**
	 * Takes the place of the transaction WordPress's test case starts before each test.
	 *
	 * An earlier test leaves the connection with autocommit off, so it is switched back on here.
	 */
	public function start_transaction(): void {
		global $wpdb;
		$wpdb->query( 'SET autocommit = 1' );
	}

	/**
	 * Remembers the options before the test.
	 */
	public function set_up(): void {
		parent::set_up();

		global $wpdb;
		$this->before = array();
		foreach ( $this->options_tables() as $table ) {
			$rows = array();
			foreach ( self::KEPT as $pattern ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The rows themselves, past the options API and its cache.
				$found = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value, autoload FROM %i WHERE option_name LIKE %s', $table, $pattern ), ARRAY_A );
				foreach ( (array) $found as $row ) {
					$rows[] = array(
						'option_name'  => (string) $row['option_name'],
						'option_value' => (string) $row['option_value'],
						'autoload'     => (string) $row['autoload'],
					);
				}
			}
			$this->before[ $table ] = $rows;
		}
	}

	/**
	 * Closes the other requests' connections and puts the options back.
	 */
	public function tear_down(): void {
		global $wpdb;

		foreach ( $this->requests as $request ) {
			$request['connection']->close();
		}
		$this->requests = array();

		foreach ( $this->before as $table => $rows ) {
			foreach ( self::KEPT as $pattern ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The rows themselves, past the options API and its cache.
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $table, $pattern ) );
			}
			foreach ( $rows as $row ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The rows themselves, past the options API and its cache.
				$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $table, $row['option_name'], $row['option_value'], $row['autoload'] ) );
			}
		}
		$this->before = array();
		self::flush_cache();

		parent::tear_down();
	}

	/**
	 * Runs a callback as another request would run it: on a database connection of its own and with
	 * an object cache of its own. Code that reads the global $wpdb, as Capstan's does, uses that
	 * connection for as long as the callback runs.
	 *
	 * The same name gives the same request each time within one test, so what that request has
	 * cached stays cached, as it does for the length of a real request. The test itself is the first
	 * request.
	 *
	 * @template T
	 * @param callable(): T $callback What the other request does.
	 * @param string        $name     Which other request, for a test with more than two.
	 * @return T
	 */
	protected function as_another_request( callable $callback, string $name = 'second' ): mixed {
		global $wpdb, $wp_object_cache;

		$first_connection = $wpdb;
		$first_cache      = $wp_object_cache;
		$is_new           = ! isset( $this->requests[ $name ] );

		if ( $is_new ) {
			$this->requests[ $name ] = array(
				'connection' => $this->connect(),
				'cache'      => new \WP_Object_Cache(),
			);
		}

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Standing in for a second request is the point, and both are put back below.
		$wpdb            = $this->requests[ $name ]['connection'];
		$wp_object_cache = $this->requests[ $name ]['cache'];
		try {
			if ( $is_new ) {
				// A new cache knows none of WordPress's groups yet.
				self::flush_cache();
			}
			return $callback();
		} finally {
			$wpdb            = $first_connection;
			$wp_object_cache = $first_cache;
		}
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * A second connection to the suite's database, that names the same tables as the first.
	 */
	private function connect(): \wpdb {
		global $wpdb;

		// phpcs:ignore WordPress.DB.RestrictedClasses.mysql__wpdb -- A second connection is what a second request has.
		$connection = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$connection->set_prefix( $wpdb->base_prefix );
		if ( is_multisite() ) {
			$connection->set_blog_id( $wpdb->blogid, $wpdb->siteid );
		}
		return $connection;
	}

	/**
	 * The options table of each site in the run.
	 *
	 * @return list<string>
	 */
	private function options_tables(): array {
		global $wpdb;

		$tables = array( $wpdb->get_blog_prefix( Sites::first() ) . 'options' );
		$second = Sites::second();
		if ( null !== $second ) {
			$tables[] = $wpdb->get_blog_prefix( $second ) . 'options';
		}
		return $tables;
	}
}
