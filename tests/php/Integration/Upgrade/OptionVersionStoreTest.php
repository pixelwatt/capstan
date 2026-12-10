<?php
/**
 * Tests for the schema version's conditional move, against a real options table.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\Upgrade;

use Capstan\Tests\Integration\CommittingTestCase;
use Capstan\Tests\Integration\Support\Between;
use Capstan\Tests\Integration\Support\Rows;
use Capstan\Upgrade\OptionVersionStore;

/**
 * Carried from CAP-01 to issue 2, item 2: OptionVersionStore::advance( $from ) moves
 * capstan_schema_version from N−1 to N only while it still holds N−1, including the first move,
 * when the option does not exist yet. A second connection that calls advance() with the same $from
 * gets false and changes nothing. A warm object cache never hides a newer stored version from
 * reload().
 *
 * The stored version only moves forward, one step at a time (Schema versions and upgrades,
 * capstan-core.md).
 */
final class OptionVersionStoreTest extends CommittingTestCase {

	/**
	 * The option.
	 */
	private const OPTION = 'capstan_schema_version';

	/**
	 * Starts each test on a site that has run no step: there is no row.
	 */
	public function set_up(): void {
		parent::set_up();
		Rows::delete( self::OPTION );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Moves the version in a named request.
	 *
	 * @param int    $from    The version the request names.
	 * @param string $request The request.
	 */
	private function advance_in( int $from, string $request ): bool {
		return $this->as_another_request( static fn (): bool => ( new OptionVersionStore() )->advance( $from ), $request );
	}

	/**
	 * The version as the database holds it, read by a request that has cached nothing.
	 */
	private function stored(): int {
		static $fresh = 0;
		++$fresh;
		return $this->as_another_request( static fn (): int => ( new OptionVersionStore() )->reload(), 'fresh-' . $fresh );
	}

	/**
	 * Moves a site that has run no step to the given version, one step at a time.
	 *
	 * @param int $version The version.
	 */
	private function reach( int $version ): void {
		for ( $from = 0; $from < $version; $from++ ) {
			$this->assertTrue( $this->advance_in( $from, 'setup' ), "The site moved from $from." );
		}
	}

	/**
	 * A site with no row is at 0.
	 */
	public function test_a_site_that_has_run_no_step_is_at_zero(): void {
		$this->assertSame( 0, ( new OptionVersionStore() )->reload() );
		$this->assertSame( 0, ( new OptionVersionStore() )->read() );
	}

	/**
	 * The first move, when the option does not exist yet, makes it and moves it to 1.
	 */
	public function test_the_first_move_creates_the_option_at_one(): void {
		$this->assertNull( Rows::get( self::OPTION ) );

		$this->assertTrue( $this->advance_in( 0, 'a' ) );

		$this->assertNotNull( Rows::get( self::OPTION ) );
		$this->assertSame( 1, $this->stored() );
	}

	/**
	 * A move names the version it starts from, and moves it to the next.
	 */
	public function test_each_move_goes_one_step_from_the_version_named(): void {
		$this->reach( 3 );

		$this->assertTrue( $this->advance_in( 3, 'a' ) );

		$this->assertSame( 4, $this->stored() );
	}

	/**
	 * A second connection that calls advance() with the same $from gets false and changes nothing.
	 */
	public function test_a_second_move_from_the_same_version_is_refused(): void {
		$this->reach( 2 );

		$this->assertTrue( $this->advance_in( 2, 'a' ) );
		$this->assertFalse( $this->advance_in( 2, 'b' ) );

		$this->assertSame( 3, $this->stored() );
	}

	/**
	 * The first move, from two connections: the second gets false and changes nothing.
	 */
	public function test_a_second_first_move_is_refused(): void {
		$this->assertTrue( $this->advance_in( 0, 'a' ) );
		$this->assertFalse( $this->advance_in( 0, 'b' ) );

		$this->assertSame( 1, $this->stored() );
	}

	/**
	 * Two connections make the first move together, each finding no row before the other writes.
	 */
	public function test_of_two_first_moves_made_together_one_applies(): void {
		$a_moved = null;
		$between = new Between(
			self::OPTION,
			function () use ( &$a_moved ): void {
				$a_moved = $this->advance_in( 0, 'a' );
			}
		);
		try {
			$b_moved = $this->advance_in( 0, 'b' );
		} finally {
			$between->stop();
		}

		$this->assertTrue( $between->ran, 'Request a ran between b\'s read and its write.' );
		$this->assertTrue( $a_moved );
		$this->assertFalse( $b_moved );
		$this->assertSame( 1, $this->stored() );
	}

	/**
	 * Two connections move the version from the same value together, each reading it before the
	 * other writes: one applies.
	 */
	public function test_of_two_moves_from_one_version_made_together_one_applies(): void {
		$this->reach( 1 );
		$a_moved = null;
		$between = new Between(
			self::OPTION,
			function () use ( &$a_moved ): void {
				$a_moved = $this->advance_in( 1, 'a' );
			}
		);
		try {
			$b_moved = $this->advance_in( 1, 'b' );
		} finally {
			$between->stop();
		}

		$this->assertTrue( $between->ran );
		$this->assertTrue( $a_moved );
		$this->assertFalse( $b_moved );
		$this->assertSame( 2, $this->stored() );
	}

	/**
	 * A request that was overtaken cannot move the version back: a move from a version the site has
	 * passed is refused and leaves it where it is.
	 *
	 * @dataProvider passed
	 * @param int $from A version below the stored one.
	 */
	public function test_a_move_from_a_version_the_site_has_passed_changes_nothing( int $from ): void {
		$this->reach( 3 );

		$this->assertFalse( $this->advance_in( $from, 'late' ) );

		$this->assertSame( 3, $this->stored() );
	}

	/**
	 * Versions below 3.
	 *
	 * @return array<string, array{int}>
	 */
	public static function passed(): array {
		return array(
			'from 0' => array( 0 ),
			'from 1' => array( 1 ),
			'from 2' => array( 2 ),
		);
	}

	/**
	 * A move from a version the site has not reached is refused, and cannot skip a step.
	 */
	public function test_a_move_from_a_version_ahead_of_the_site_changes_nothing(): void {
		$this->reach( 1 );

		$this->assertFalse( $this->advance_in( 2, 'a' ) );
		$this->assertFalse( $this->advance_in( 5, 'a' ) );

		$this->assertSame( 1, $this->stored() );
	}

	/**
	 * A move from 1 on a site with no row makes no row.
	 */
	public function test_a_move_from_one_on_a_site_with_no_row_changes_nothing(): void {
		$this->assertFalse( $this->advance_in( 1, 'a' ) );

		$this->assertNull( Rows::get( self::OPTION ) );
	}

	/**
	 * There is no version below 0.
	 */
	public function test_a_move_from_below_zero_is_refused(): void {
		$this->expectException( \InvalidArgumentException::class );
		( new OptionVersionStore() )->advance( -1 );
	}

	/**
	 * A warm object cache never hides a newer stored version from reload().
	 */
	public function test_a_warm_cache_never_hides_a_newer_version_from_reload(): void {
		$this->reach( 1 );
		$first = new OptionVersionStore();
		$this->assertSame( 1, $first->read(), 'This request has read, and cached, version 1.' );
		$this->assertSame( 1, (int) get_option( self::OPTION ), 'This request\'s cache holds version 1.' );

		$this->assertTrue( $this->advance_in( 1, 'other' ) );

		$this->assertSame( 2, $first->reload() );
	}

	/**
	 * After a request moves the version itself, the version it reads is the new one.
	 */
	public function test_a_request_reads_the_version_it_moved(): void {
		$store = new OptionVersionStore();
		$store->read();

		$this->assertTrue( $store->advance( 0 ) );

		$this->assertSame( 1, $store->read() );
		$this->assertSame( 1, $store->reload() );
	}
}
