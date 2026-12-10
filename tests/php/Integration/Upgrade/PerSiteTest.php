<?php
/**
 * Tests for a schema version per site on multisite.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\Upgrade;

use Capstan\Storage\Tables;
use Capstan\Tests\Integration\CommittingTestCase;
use Capstan\Tests\Integration\Sites;
use Capstan\Tests\Integration\Support\Request;
use Capstan\Tests\Integration\Support\Rows;
use Capstan\Tests\Support\FixedClock;
use Capstan\Tests\Support\Journal;
use Capstan\Tests\Support\RecordingStep;
use Capstan\Upgrade\Failure;
use Capstan\Upgrade\OptionFailureStore;
use Capstan\Upgrade\OptionLock;
use Capstan\Upgrade\OptionVersionStore;
use Capstan\Upgrade\Outcome;
use Capstan\Upgrade\SchemaNotCurrent;
use Capstan\Upgrade\Steps;
use Capstan\Upgrade\Upgrader;

/**
 * Carried from CAP-01 to issue 2, item 3: a version per site on multisite. Each site keeps its own
 * capstan_schema_version, capstan_upgrade_failure and lock, under its own table prefix. After an
 * update, a site upgrades on its own first load and no other site's version moves. Nothing calls
 * switch_to_blog().
 *
 * Multisite, in capstan-core.md: settings are site options, never network options, and Capstan never
 * switches site context. Schema versions and upgrades: on multisite each site has its own schema
 * version and upgrades the first time it loads after an update.
 *
 * Where a test stands on the second site, the test switches to it, as WordPress would load a request
 * for that site. The code under test never switches.
 */
final class PerSiteTest extends CommittingTestCase {

	/**
	 * A time.
	 */
	private const T0 = 1_800_000_000;

	/**
	 * Capstan's three options about upgrades.
	 */
	private const OPTIONS = array( 'capstan_schema_version', 'capstan_upgrade_failure', 'capstan_upgrade_lock' );

	/**
	 * The second site.
	 *
	 * @var int
	 */
	private int $second = 0;

	/**
	 * Every switch of site while the code under test ran.
	 *
	 * @var int
	 */
	private int $switches = 0;

	/**
	 * Starts each test on a network where neither site has run a step.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->second = $this->second_site();
		foreach ( self::OPTIONS as $option ) {
			Rows::delete( $option, Sites::first() );
			Rows::delete( $option, $this->second );
		}
		self::flush_cache();
	}

	/**
	 * Goes back to the first site.
	 */
	public function tear_down(): void {
		while ( ms_is_switched() ) {
			restore_current_blog();
		}
		parent::tear_down();
	}

	/**
	 * Runs code under test on the current site, and counts each switch of site it makes.
	 *
	 * @template T
	 * @param callable(): T $callback The code under test.
	 * @return T
	 */
	private function watched( callable $callback ): mixed {
		$count = function (): void {
			++$this->switches;
		};
		add_action( 'switch_blog', $count );
		try {
			return $callback();
		} finally {
			remove_action( 'switch_blog', $count );
		}
	}

	/**
	 * Capstan's rows among the network's options, which must hold none.
	 *
	 * @return list<string>
	 */
	private function network_rows(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The rows themselves.
		return array_values( array_map( 'strval', $wpdb->get_col( $wpdb->prepare( 'SELECT meta_key FROM %i WHERE meta_key LIKE %s', $wpdb->sitemeta, 'capstan\_%' ) ) ) );
	}

	/**
	 * The second site's version moves in its own options table, and the first site's does not.
	 */
	public function test_each_site_keeps_its_own_version(): void {
		switch_to_blog( $this->second );
		$moved = $this->watched( static fn (): bool => ( new OptionVersionStore() )->advance( 0 ) );
		restore_current_blog();

		$this->assertTrue( $moved );
		$this->assertNotNull( Rows::get( 'capstan_schema_version', $this->second ), 'In the second site\'s options table.' );
		$this->assertNull( Rows::get( 'capstan_schema_version', Sites::first() ), 'Not in the first site\'s.' );
		$this->assertSame( 0, ( new OptionVersionStore() )->reload(), 'The first site is still at 0.' );
		$this->assertSame( array(), $this->network_rows(), 'Not a network option.' );
		$this->assertSame( 0, $this->switches );
	}

	/**
	 * A site's remembered failure is its own.
	 */
	public function test_each_site_keeps_its_own_failure(): void {
		switch_to_blog( $this->second );
		$this->watched(
			static function (): void {
				$store = new OptionFailureStore();
				$store->remember( new Failure( 1, self::T0 ), $store->reload() );
			}
		);
		restore_current_blog();

		$this->assertNotNull( Rows::get( 'capstan_upgrade_failure', $this->second ) );
		$this->assertNull( Rows::get( 'capstan_upgrade_failure', Sites::first() ) );
		$this->assertNull( ( new OptionFailureStore() )->reload(), 'The first site remembers nothing.' );
		$this->assertSame( array(), $this->network_rows() );
		$this->assertSame( 0, $this->switches );
	}

	/**
	 * A site's lock is its own: the second site upgrading does not hold back the first.
	 */
	public function test_each_site_keeps_its_own_lock(): void {
		switch_to_blog( $this->second );
		$second = $this->watched( static fn () => ( new OptionLock( new FixedClock( self::T0 ) ) )->acquire() );
		restore_current_blog();

		$first = $this->watched( static fn () => ( new OptionLock( new FixedClock( self::T0 ) ) )->acquire() );

		$this->assertTrue( $second->held );
		$this->assertTrue( $first->held, 'The first site\'s lock was free.' );
		$this->assertNotNull( Rows::get( 'capstan_upgrade_lock', $this->second ) );
		$this->assertNotNull( Rows::get( 'capstan_upgrade_lock', Sites::first() ) );
		$this->assertSame( array(), $this->network_rows() );
		$this->assertSame( 0, $this->switches );
	}

	/**
	 * An upgrade on the second site runs its steps there, and no other site's version moves.
	 */
	public function test_an_upgrade_on_one_site_moves_no_other_sites_version(): void {
		global $wpdb;
		$journal = new Journal();
		$steps   = array(
			1 => new RecordingStep( 1, $journal ),
			2 => new RecordingStep( 2, $journal ),
		);
		switch_to_blog( $this->second );
		$prefix  = $wpdb->prefix;
		$clock   = new FixedClock( self::T0 );
		$outcome = $this->watched( static fn (): Outcome => ( new Upgrader( $steps, new OptionVersionStore(), new OptionLock( $clock ), new OptionFailureStore(), new Tables( $prefix ), $clock ) )->run() );
		$version = ( new OptionVersionStore() )->reload();
		restore_current_blog();

		$this->assertSame( Outcome::UPGRADED, $outcome->state );
		$this->assertSame( 2, $version );
		$this->assertSame( $wpdb->get_blog_prefix( $this->second ), $prefix, 'The steps were given the second site\'s prefix.' );
		$this->assertSame( 0, ( new OptionVersionStore() )->reload(), 'The first site has not moved.' );
		$this->assertNull( Rows::get( 'capstan_schema_version', Sites::first() ) );
		$this->assertSame( 0, $this->switches );
	}

	/**
	 * Each site reads its own version on its own load: a site whose data is newer than the code is
	 * refused, and the other site, whose data is current, is not.
	 */
	public function test_each_site_checks_its_own_version_on_its_own_load(): void {
		Rows::put( 'capstan_schema_version', '5', $this->second );

		$first  = Request::run( 'schema', '/' );
		$second = Request::run( 'schema', Sites::SECOND_PATH );

		$this->assertSame( Sites::first(), $first['blog'] );
		$this->assertSame( $this->second, $second['blog'] );
		$this->assertSame( SchemaNotCurrent::class, $second['refusal'], 'The second site is ahead of the code.' );
		$this->assertNotSame( SchemaNotCurrent::class, $first['refusal'], 'The first site is current.' );
		$this->assertSame( '5', Rows::get( 'capstan_schema_version', $this->second ), 'No load moved a version ahead of the code.' );
		$this->assertSame( self::shipped(), self::version_of( Sites::first() ), 'The first site upgraded on its own load, to the version the code ships.' );
	}

	/**
	 * The same the other way round, so that neither answer is the first site's or the second's by
	 * accident.
	 */
	public function test_the_first_sites_version_is_its_own_on_its_own_load(): void {
		Rows::put( 'capstan_schema_version', '5', Sites::first() );

		$this->assertSame( SchemaNotCurrent::class, Request::run( 'schema', '/' )['refusal'] );
		$this->assertNotSame( SchemaNotCurrent::class, Request::run( 'schema', Sites::SECOND_PATH )['refusal'] );
	}

	/**
	 * A site added to the network after Capstan was active needs no extra step: its first load
	 * checks its schema and finds it current.
	 */
	public function test_a_site_added_later_is_current_on_its_first_load(): void {
		$found = Request::run( 'schema', Sites::SECOND_PATH );

		$this->assertNotSame( SchemaNotCurrent::class, $found['refusal'] );
		$this->assertSame( self::shipped(), self::version_of( $this->second ) );
	}

	/**
	 * After an update, a site upgrades on its own first load, and no other site's version moves.
	 * Both sites start from a schema with no step run, and only the second is loaded.
	 */
	public function test_a_site_upgrades_on_its_own_first_load_and_no_other_site_moves(): void {
		Request::run( 'schema', Sites::SECOND_PATH );

		$this->assertSame( self::shipped(), self::version_of( $this->second ), 'The second site is at the version the code ships.' );
		$this->assertNull( Rows::get( 'capstan_schema_version', Sites::first() ), 'The first site, which was not loaded, has not moved.' );
	}

	/**
	 * The schema version this copy of Capstan ships: the number of its last step.
	 */
	private static function shipped(): int {
		return count( Steps::all() );
	}

	/**
	 * A site's stored schema version, as the database holds it. A site with no row is at 0.
	 *
	 * @param int $site The site.
	 */
	private static function version_of( int $site ): int {
		$stored = Rows::get( 'capstan_schema_version', $site );
		return null === $stored ? 0 : (int) $stored;
	}
}
