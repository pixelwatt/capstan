<?php
/**
 * Tests that each real upgrade step can run twice, from every earlier schema.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\Upgrade;

use Capstan\Storage\Tables;
use Capstan\Tests\Integration\CommittingTestCase;
use Capstan\Tests\Integration\Support\Request;
use Capstan\Tests\Integration\Support\Rows;
use Capstan\Upgrade\Step;
use Capstan\Upgrade\Steps;
use PHPUnit\Framework\AssertionFailedError;

/**
 * Carried from CAP-01 to issue 2, item 5: each real step run twice. From step 1 on, every step in
 * Steps::all() runs against a real database, and then runs again with no error and no change, from
 * every earlier released schema (decision 45). And decision 75: a site whose mode is remote keeps its
 * version, and once it is switched to local the missing steps run.
 *
 * No step ships yet. The tests of Steps::all() skip until one does, and say so. The check they use
 * is proven here now, against steps of the test's own: a step that is safe to run again passes it,
 * and steps that are not fail it.
 */
final class StepsTest extends CommittingTestCase {

	/**
	 * Tables the test's own steps make, without the site's prefix.
	 */
	private const PROBE_TABLES = array( 'capstan_probe_one', 'capstan_probe_two' );

	/**
	 * Removes the test's own tables.
	 */
	public function tear_down(): void {
		global $wpdb;
		foreach ( self::PROBE_TABLES as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The test's own table.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
		}
		parent::tear_down();
	}

	/**
	 * Every table of Capstan's on this site, by its name with the site's prefix.
	 *
	 * @return list<string>
	 */
	private function capstan_tables(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The schema itself.
		return array_values( array_map( 'strval', $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'capstan_' ) . '%' ) ) ) );
	}

	/**
	 * The site's schema and stored data, as one value that changes when either does: each of
	 * Capstan's tables, its definition and every row, and Capstan's options.
	 */
	private function snapshot(): string {
		global $wpdb;
		$parts = array();
		foreach ( $this->capstan_tables() as $table ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The schema and the rows themselves.
			$parts[ $table ] = array(
				'definition' => $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $table ), ARRAY_N )[1] ?? null,
				'rows'       => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table ), ARRAY_A ),
			);
		}
		$parts['options'] = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name LIKE %s AND option_name NOT IN (%s, %s) ORDER BY option_name', $wpdb->options, 'capstan\_%', 'capstan_upgrade_lock', 'capstan_upgrade_failure' ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return (string) wp_json_encode( $parts );
	}

	/**
	 * Drops every table of Capstan's on this site, as a site that has never run a step has none.
	 */
	private function drop_capstan_tables(): void {
		global $wpdb;
		foreach ( $this->capstan_tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Back to a schema with no step run.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $table ) );
		}
	}

	/**
	 * Holds steps to decision 45 and to Step::run(): from every earlier schema, each missing step
	 * runs once and then again, with no error the second time and no change.
	 *
	 * @param array<int, Step> $steps The steps, keyed by number from 1.
	 */
	private function assert_each_step_runs_twice_from_every_earlier_schema( array $steps ): void {
		global $wpdb;
		$tables = new Tables( $wpdb->prefix );
		$count  = count( $steps );
		for ( $start = 0; $start < $count; $start++ ) {
			$this->drop_capstan_tables();
			for ( $number = 1; $number <= $start; $number++ ) {
				$steps[ $number ]->run( $tables );
			}
			for ( $number = $start + 1; $number <= $count; $number++ ) {
				$steps[ $number ]->run( $tables );
				$once = $this->snapshot();
				try {
					$steps[ $number ]->run( $tables );
				} catch ( \Throwable $error ) {
					$this->fail( "From schema $start, step $number raised when it ran again: " . get_class( $error ) );
				}
				$this->assertSame( $once, $this->snapshot(), "From schema $start, step $number changed something when it ran again." );
			}
		}
	}

	/**
	 * A step of the test's own, made of a callback.
	 *
	 * @param \Closure $change What it does, given the tables.
	 */
	private static function step( \Closure $change ): Step {
		return new class( $change ) implements Step {

			/**
			 * Constructor.
			 *
			 * @param \Closure $change What it does, given the tables.
			 */
			public function __construct( private readonly \Closure $change ) {
			}

			/**
			 * Makes the change.
			 *
			 * @param Tables $tables Names tables with the site's prefix.
			 */
			public function run( Tables $tables ): void {
				( $this->change )( $tables );
			}
		};
	}

	/**
	 * Every step Capstan ships runs twice, from every earlier schema, with no error and no change.
	 */
	public function test_each_shipped_step_runs_twice_from_every_earlier_schema(): void {
		$steps = Steps::all();
		if ( array() === $steps ) {
			$this->markTestSkipped( 'Capstan ships no upgrade step yet. This test runs each one from step 1 on.' );
		}

		$this->assert_each_step_runs_twice_from_every_earlier_schema( $steps );

		// Leave the site at the schema the code ships, for the tests after this one.
		global $wpdb;
		$this->drop_capstan_tables();
		foreach ( $steps as $step ) {
			$step->run( new Tables( $wpdb->prefix ) );
		}
	}

	/**
	 * Decision 75: a site whose data mode is remote runs no step and keeps its version; once its mode
	 * is local, the missing steps run on its next load.
	 */
	public function test_a_remote_site_keeps_its_version_until_it_is_local(): void {
		$shipped = count( Steps::all() );
		if ( 0 === $shipped ) {
			$this->markTestSkipped( 'Capstan ships no upgrade step yet, so no site is missing one.' );
		}
		Rows::delete( 'capstan_schema_version' );
		Rows::put( 'capstan_data_mode', 'remote' );

		Request::run( 'schema' );

		$this->assertNull( Rows::get( 'capstan_schema_version' ), 'No step ran, and the version stayed where it was.' );

		Rows::put( 'capstan_data_mode', 'local' );
		Request::run( 'schema' );

		$this->assertSame( (string) $shipped, Rows::get( 'capstan_schema_version' ), 'The missing steps ran once the mode was local.' );
	}

	/**
	 * The check passes steps that are safe to run again: they make a table if it is missing, and add
	 * a column if it is missing.
	 */
	public function test_the_check_passes_steps_that_are_safe_to_run_again(): void {
		$this->assert_each_step_runs_twice_from_every_earlier_schema( $this->safe_steps() );
	}

	/**
	 * The check fails a step that changes a row each time it runs, and leaves the table's definition
	 * as it was.
	 */
	public function test_the_check_fails_a_step_that_changes_data_when_run_again(): void {
		$steps    = $this->safe_steps();
		$steps[3] = self::step(
			static function ( Tables $tables ): void {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A step of the test's own.
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET label = CONCAT(label, %s) WHERE id = 1', $tables->name( 'probe_one' ), 'x' ) );
			}
		);

		$this->expectException( AssertionFailedError::class );
		$this->assert_each_step_runs_twice_from_every_earlier_schema( $steps );
	}

	/**
	 * The check fails a step that raises when it runs again.
	 */
	public function test_the_check_fails_a_step_that_raises_when_run_again(): void {
		$steps    = $this->safe_steps();
		$steps[2] = self::step(
			static function ( Tables $tables ): void {
				global $wpdb;
				$wpdb->suppress_errors( true );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A step of the test's own.
				$done = $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN extra INT NULL', $tables->name( 'probe_one' ) ) );
				$wpdb->suppress_errors( false );
				if ( false === $done ) {
					throw new \RuntimeException( 'The column could not be added.' );
				}
			}
		);

		$this->expectException( AssertionFailedError::class );
		$this->assert_each_step_runs_twice_from_every_earlier_schema( $steps );
	}

	/**
	 * The check fails a step that changes a table's definition each time it runs.
	 */
	public function test_the_check_fails_a_step_that_changes_a_table_each_time(): void {
		$steps    = $this->safe_steps();
		$steps[2] = self::step(
			static function ( Tables $tables ): void {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A step of the test's own.
				$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i AUTO_INCREMENT = %d', $tables->name( 'probe_one' ), wp_rand( 1000, 999999 ) ) );
			}
		);

		$this->expectException( AssertionFailedError::class );
		$this->assert_each_step_runs_twice_from_every_earlier_schema( $steps );
	}

	/**
	 * Three steps that are each safe to run again.
	 *
	 * @return array<int, Step>
	 */
	private function safe_steps(): array {
		return array(
			1 => self::step(
				static function ( Tables $tables ): void {
					global $wpdb;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A step of the test's own.
					$wpdb->query( $wpdb->prepare( 'CREATE TABLE IF NOT EXISTS %i (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, label VARCHAR(200) NOT NULL)', $tables->name( 'probe_one' ) ) );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A step of the test's own.
					$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (id, label) VALUES (1, %s)', $tables->name( 'probe_one' ), 'first' ) );
				}
			),
			2 => self::step(
				static function ( Tables $tables ): void {
					global $wpdb;
					$table = $tables->name( 'probe_one' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A step of the test's own.
					if ( null === $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'extra' ) ) ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A step of the test's own.
						$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN extra INT NULL', $table ) );
					}
				}
			),
			3 => self::step(
				static function ( Tables $tables ): void {
					global $wpdb;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A step of the test's own.
					$wpdb->query( $wpdb->prepare( 'CREATE TABLE IF NOT EXISTS %i (id BIGINT UNSIGNED NOT NULL PRIMARY KEY)', $tables->name( 'probe_two' ) ) );
				}
			),
		);
	}
}
