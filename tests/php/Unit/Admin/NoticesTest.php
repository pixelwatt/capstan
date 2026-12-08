<?php
/**
 * Tests for the admin notices Capstan shows while it loads.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Admin;

use Capstan\Admin\Notices;
use Capstan\Registration\AddonList;
use Capstan\Registration\Registrations;
use Capstan\Storage\Tables;
use Capstan\Tests\Support\FakeAddon;
use Capstan\Tests\Support\FixedClock;
use Capstan\Tests\Support\Journal;
use Capstan\Tests\Support\LockRow;
use Capstan\Tests\Support\MemoryFailureStore;
use Capstan\Tests\Support\MemoryLock;
use Capstan\Tests\Support\MemoryVersionStore;
use Capstan\Tests\Support\RecordingStep;
use Capstan\Upgrade\Failure;
use Capstan\Upgrade\Outcome;
use Capstan\Upgrade\Upgrader;
use PHPUnit\Framework\TestCase;

/**
 * Review finding 4 on pull request 15: who sees the notices, and each message.
 *
 * Settled on issue 1: the notices go to people who hold activate_plugins. Decisions 70 to 73 and 76:
 * a failed step's notice comes from what the site remembers and stays until the step succeeds, a
 * downgraded site is told to update Capstan, an addon switched off is named with the reason, and the
 * notices are WordPress's own.
 *
 * Each test runs in a process of its own, with tests/php/Support/wordpress-stubs.inc standing in for
 * the WordPress functions the notices call. It is not WordPress: a real wp-admin is for the
 * integration suite (issue 2).
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class NoticesTest extends TestCase {

	/**
	 * The time.
	 */
	private const T0 = 1_800_000_000;

	/**
	 * A message a step raises, which must never reach a notice (decision 72).
	 */
	private const SECRET = 'SECRET-row-holds-jane@example.org';

	/**
	 * Loads the stand-in for WordPress.
	 */
	protected function setUp(): void {
		require_once dirname( __DIR__, 2 ) . '/Support/wordpress-stubs.inc';
	}

	/**
	 * What WordPress was asked to show, for a person who holds the given capabilities.
	 *
	 * @param Outcome|null   $upgrade What the upgrader did, or null where no upgrade runs.
	 * @param AddonList|null $addons  The addons that announced themselves.
	 * @param string[]       $caps    What the person may do.
	 * @return list<array{message: string, args: array<string, mixed>}>
	 */
	private function shown( ?Outcome $upgrade, ?AddonList $addons = null, array $caps = array( 'activate_plugins' ) ): array {
		$GLOBALS['capstan_wp']['caps']    = $caps;
		$GLOBALS['capstan_wp']['notices'] = array();

		( new Notices( $upgrade, $addons ?? new AddonList( '1', new Registrations() ), '1' ) )->render();

		/**
		 * What wp_admin_notice() was given.
		 *
		 * @var list<array{message: string, args: array<string, mixed>}> $notices
		 */
		$notices = $GLOBALS['capstan_wp']['notices'];
		return $notices;
	}

	/**
	 * The text of each notice shown.
	 *
	 * @param list<array{message: string, args: array<string, mixed>}> $notices What was shown.
	 * @return list<string>
	 */
	private static function texts( array $notices ): array {
		return array_map( static fn( array $notice ): string => $notice['message'], $notices );
	}

	/**
	 * Runs the upgrader once over memory, as one request.
	 *
	 * @param int                $count    How many steps ship.
	 * @param MemoryVersionStore $versions The site's version.
	 * @param MemoryFailureStore $failures What the site remembers.
	 * @param LockRow|null       $row      The site's lock.
	 * @param int                $now      The time.
	 * @param int|null           $failing  The step that raises, if any.
	 */
	private static function upgrade( int $count, MemoryVersionStore $versions, MemoryFailureStore $failures, ?LockRow $row = null, int $now = self::T0, ?int $failing = null ): Outcome {
		$journal = new Journal();
		$steps   = array();
		for ( $number = 1; $number <= $count; $number++ ) {
			$steps[ $number ] = new RecordingStep( $number, $journal );
		}
		if ( null !== $failing ) {
			$steps[ $failing ]->fails   = true;
			$steps[ $failing ]->message = self::SECRET;
		}
		$clock = new FixedClock( $now );
		return ( new Upgrader( $steps, $versions, new MemoryLock( $row ?? new LockRow(), $clock ), $failures, new Tables( 'wp_' ), $clock ) )->run();
	}

	/**
	 * The notice for a step that failed on this request.
	 */
	private function failed_notice(): string {
		$texts = self::texts( $this->shown( self::upgrade( 3, new MemoryVersionStore( 0 ), new MemoryFailureStore(), null, self::T0, 2 ) ) );
		$this->assertCount( 1, $texts );
		return $texts[0];
	}

	/**
	 * Settled on issue 1: a person who cannot activate plugins sees no notice.
	 */
	public function test_a_person_who_cannot_activate_plugins_sees_no_notice(): void {
		$addons = new AddonList( '1', new Registrations() );
		$addons->add( new FakeAddon( '2', 'newer' ) );
		$ahead = self::upgrade( 1, new MemoryVersionStore( 4 ), new MemoryFailureStore() );

		$this->assertSame( array(), $this->shown( $ahead, $addons, array() ) );
		$this->assertSame( array(), $this->shown( $ahead, $addons, array( 'manage_options', 'edit_posts', 'capstan_manage' ) ) );
		$this->assertContains( 'activate_plugins', $GLOBALS['capstan_wp']['asked'] );
	}

	/**
	 * Settled on issue 1: a person who can activate plugins sees every notice.
	 */
	public function test_a_person_who_can_activate_plugins_sees_every_notice(): void {
		$addons = new AddonList( '1', new Registrations() );
		$addons->add( new FakeAddon( '2', 'newer' ) );
		$addons->add( new FakeAddon( '1.0', 'dotted' ) );
		$ahead = self::upgrade( 1, new MemoryVersionStore( 4 ), new MemoryFailureStore() );

		$this->assertCount( 3, $this->shown( $ahead, $addons, array( 'activate_plugins' ) ) );
	}

	/**
	 * A site with nothing wrong shows nothing.
	 */
	public function test_a_site_with_nothing_wrong_shows_nothing(): void {
		$addons = new AddonList( '1', new Registrations() );
		$addons->add( new FakeAddon( '1', 'fine' ) );

		$this->assertSame( array(), $this->shown( self::upgrade( 2, new MemoryVersionStore( 0 ), new MemoryFailureStore() ), $addons ) );
		$this->assertSame( array(), $this->shown( self::upgrade( 2, new MemoryVersionStore( 2 ), new MemoryFailureStore() ), $addons ) );
	}

	/**
	 * Decision 72: a failed step's notice never holds what the step raised, and no longer says that
	 * Capstan tries again on the next load.
	 */
	public function test_a_failed_step_shows_a_notice_without_the_errors_message(): void {
		$text = $this->failed_notice();

		$this->assertStringNotContainsString( self::SECRET, $text );
		$this->assertStringNotContainsString( 'jane@example.org', $text );
		$this->assertDoesNotMatchRegularExpression( '/next (page )?load/i', $text, 'Capstan waits 15 minutes before it tries again.' );
	}

	/**
	 * Decision 72: the notice shows on a request that ran no step, because it comes from what the
	 * site remembers.
	 */
	public function test_the_failure_notice_shows_on_a_request_that_ran_no_step(): void {
		$versions = new MemoryVersionStore( 0 );
		$failures = new MemoryFailureStore();
		self::upgrade( 3, $versions, $failures, null, self::T0, 2 );

		$later = self::upgrade( 3, $versions, $failures, null, self::T0 + 120 );

		$this->assertSame( Outcome::WAITING, $later->state );
		$texts = self::texts( $this->shown( $later ) );
		$this->assertCount( 1, $texts );
		$this->assertStringNotContainsString( self::SECRET, $texts[0] );
	}

	/**
	 * Decision 72: the notice stays while another request is upgrading the site, until the step succeeds.
	 */
	public function test_the_failure_notice_stays_while_another_request_upgrades(): void {
		$failures = new MemoryFailureStore( new Failure( 2, self::T0 - 3600 ) );

		$busy = self::upgrade( 3, new MemoryVersionStore( 1 ), $failures, LockRow::held_elsewhere( 2, self::T0 ) );

		$this->assertSame( Outcome::BUSY, $busy->state );
		$this->assertCount( 1, $this->shown( $busy ) );
	}

	/**
	 * Decision 72: once the step succeeds, the notice is gone.
	 */
	public function test_the_failure_notice_goes_once_the_step_succeeds(): void {
		$versions = new MemoryVersionStore( 0 );
		$failures = new MemoryFailureStore();
		self::upgrade( 3, $versions, $failures, null, self::T0, 2 );

		$retried = self::upgrade( 3, $versions, $failures, null, self::T0 + 900 );

		$this->assertTrue( $retried->is_current() );
		$this->assertSame( array(), $this->shown( $retried ) );
	}

	/**
	 * Decision 72: a run that died inside a step shows the failure notice.
	 */
	public function test_a_run_that_died_shows_the_failure_notice(): void {
		$outcome = self::upgrade( 3, new MemoryVersionStore( 1 ), new MemoryFailureStore(), LockRow::held_elsewhere( 2, self::T0 - 60, true ) );

		$this->assertCount( 1, $this->shown( $outcome ) );
	}

	/**
	 * Decision 73: a site ahead of the code is told to update Capstan, in a notice of its own.
	 */
	public function test_a_site_ahead_of_the_code_is_told_to_update_capstan(): void {
		$texts = self::texts( $this->shown( self::upgrade( 1, new MemoryVersionStore( 4 ), new MemoryFailureStore() ) ) );

		$this->assertCount( 1, $texts );
		$this->assertMatchesRegularExpression( '/update/i', $texts[0] );
		$this->assertStringContainsString( 'Capstan', $texts[0] );
		$this->assertNotSame( $this->failed_notice(), $texts[0] );
	}

	/**
	 * Decision 75: where no upgrade runs, there is no upgrade notice.
	 */
	public function test_no_upgrade_notice_where_no_upgrade_runs(): void {
		$this->assertSame( array(), $this->shown( null ) );
	}

	/**
	 * The notice for one addon switched off, by what it declared and its name.
	 *
	 * @param string $requires What the addon declared.
	 * @param string $name     Its name.
	 * @param bool   $twice    Whether another addon announced the same name first.
	 */
	private function addon_notice( string $requires, string $name, bool $twice = false ): string {
		$addons = new AddonList( '1', new Registrations() );
		if ( $twice ) {
			$addons->add( new FakeAddon( '1', $name ) );
		}
		$addons->add( new FakeAddon( $requires, $name ) );

		$texts = self::texts( $this->shown( self::upgrade( 0, new MemoryVersionStore( 0 ), new MemoryFailureStore() ), $addons ) );
		$this->assertCount( 1, $texts );
		return $texts[0];
	}

	/**
	 * Decision 70: an addon that needs a newer version is named, with the version it needs.
	 */
	public function test_an_addon_that_needs_a_newer_version_is_named_with_what_it_needs(): void {
		$text = $this->addon_notice( '7', 'Directory' );

		$this->assertStringContainsString( 'Directory', $text );
		$this->assertStringContainsString( '7', $text );
	}

	/**
	 * Decision 70: an unreadable declaration has its own notice, which is not the one for needing a
	 * newer version.
	 *
	 * @dataProvider \Capstan\Tests\Unit\Registration\AddonListTest::unreadable_declarations
	 * @param string $declared What the addon declared.
	 */
	public function test_an_unreadable_declaration_has_its_own_notice( string $declared ): void {
		$unreadable = $this->addon_notice( $declared, 'Directory' );
		$newer      = $this->addon_notice( '7', 'Directory' );

		$this->assertStringContainsString( 'Directory', $unreadable );
		$this->assertNotSame( str_replace( '7', '', $newer ), str_replace( $declared, '', $unreadable ) );
		$this->assertDoesNotMatchRegularExpression( '/\bnewer\b/i', $unreadable, 'An unreadable declaration does not say the addon needs a newer version.' );
	}

	/**
	 * Decision 71: a second addon with a taken name is named, in a notice of its own.
	 */
	public function test_a_second_addon_with_a_taken_name_has_its_own_notice(): void {
		$taken      = $this->addon_notice( '1', 'Directory', true );
		$newer      = $this->addon_notice( '7', 'Directory' );
		$unreadable = $this->addon_notice( 'abc', 'Directory' );

		$this->assertStringContainsString( 'Directory', $taken );
		$this->assertNotSame( $newer, $taken );
		$this->assertNotSame( $unreadable, $taken );
	}

	/**
	 * Escape on the way out: an addon's name is printed as text, never as markup.
	 */
	public function test_an_addons_name_is_escaped(): void {
		$text = $this->addon_notice( '7', '<img src=x onerror=alert(1)>' );

		$this->assertStringNotContainsString( '<img', $text );
		$this->assertStringContainsString( '&lt;img', $text );
	}

	/**
	 * Every string a person reads is translatable, with Capstan's text domain.
	 */
	public function test_every_notice_is_translated_with_capstans_text_domain(): void {
		$GLOBALS['capstan_wp']['domains'] = array();
		$addons                           = new AddonList( '1', new Registrations() );
		$addons->add( new FakeAddon( '2', 'newer' ) );
		$addons->add( new FakeAddon( 'abc', 'unread' ) );
		$addons->add( new FakeAddon( '1', 'taken' ) );
		$addons->add( new FakeAddon( '1', 'taken' ) );
		$this->shown( self::upgrade( 1, new MemoryVersionStore( 4 ), new MemoryFailureStore() ), $addons );
		$this->failed_notice();

		$this->assertNotSame( array(), $GLOBALS['capstan_wp']['domains'] );
		$this->assertSame( array( 'capstan' ), array_values( array_unique( $GLOBALS['capstan_wp']['domains'] ) ) );
	}

	/**
	 * Decision 76: the notices are WordPress's own, with one of its notice types.
	 */
	public function test_the_notices_are_wordpress_notices_with_a_type(): void {
		$addons = new AddonList( '1', new Registrations() );
		$addons->add( new FakeAddon( '2', 'newer' ) );

		$notices = $this->shown( self::upgrade( 1, new MemoryVersionStore( 4 ), new MemoryFailureStore() ), $addons );

		$this->assertNotSame( array(), $notices );
		foreach ( $notices as $notice ) {
			$this->assertContains( $notice['args']['type'] ?? null, array( 'error', 'warning', 'info', 'success' ) );
		}
	}
}
