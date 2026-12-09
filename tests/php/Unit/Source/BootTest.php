<?php
/**
 * Tests for what Capstan does when plugins have loaded.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Source;

use Capstan\Contracts\Registration\Addons;
use Capstan\Driver\NotBuilt;
use Capstan\Tests\Support\FakeAddon;
use Capstan\Upgrade\SchemaNotCurrent;
use PHPUnit\Framework\TestCase;

/**
 * Review finding 4 on pull request 15: Plugin::boot() runs the upgrader, fires capstan_register_addons
 * once with an Addons, and adds the notice hook. Decisions 73 to 75 and 77, as the boot applies them.
 *
 * Each test runs in a process of its own. It loads capstan.php, which hooks boot() to plugins_loaded,
 * over tests/php/Support/wordpress-stubs.inc, and then fires plugins_loaded. That is not WordPress: the
 * real options table, wp-admin and multisite are for the integration suite (issue 2).
 *
 * No upgrade step ships yet, so the schema version this copy ships is 0. A site that stores a higher
 * one is a site ahead of the code.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class BootTest extends TestCase {

	/**
	 * The option that holds the site's schema version.
	 */
	private const VERSION = 'capstan_schema_version';

	/**
	 * The option that holds the mode.
	 */
	private const MODE = 'capstan_data_mode';

	/**
	 * The addons that announced themselves, and what the action handed each listener.
	 *
	 * @var list<mixed>
	 */
	private array $handed = array();

	/**
	 * Loads the stand-in for WordPress and then Capstan's plugin file, with the site's options.
	 *
	 * @param array<string, mixed> $options The site's options.
	 * @param FakeAddon|null       $addon   An addon that adds itself when Capstan fires the action.
	 */
	private function load( array $options, ?FakeAddon $addon = null ): void {
		require_once dirname( __DIR__, 2 ) . '/Support/wordpress-stubs.inc';
		$GLOBALS['capstan_wp']['options'] = $options;
		$GLOBALS['capstan_wp']['caps']    = array( 'activate_plugins' );

		require dirname( __DIR__, 4 ) . '/plugins/capstan/capstan.php';

		// An addon adds its listener when its own plugin file loads, before plugins_loaded.
		add_action(
			'capstan_register_addons',
			function ( $addons ) use ( $addon ): void {
				$this->handed[] = $addons;
				if ( null !== $addon && $addons instanceof Addons ) {
					$addons->add( $addon );
				}
			}
		);
	}

	/**
	 * Fires plugins_loaded, as WordPress does once all plugins have loaded.
	 */
	private function plugins_loaded(): void {
		do_action( 'plugins_loaded' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Stands in for WordPress firing its own hook.
	}

	/**
	 * What is hooked to an action.
	 *
	 * @param string $hook The action.
	 * @return array<mixed>
	 */
	private function hooked( string $hook ): array {
		$hooked = $GLOBALS['capstan_wp']['actions'][ $hook ] ?? array();
		return is_array( $hooked ) ? $hooked : array();
	}

	/**
	 * Fires admin_notices and returns the text of each notice shown.
	 *
	 * @return list<string>
	 */
	private function admin_notices(): array {
		$GLOBALS['capstan_wp']['notices'] = array();
		do_action( 'admin_notices' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Stands in for WordPress firing its own hook.
		return array_values( array_map( static fn( array $notice ): string => (string) $notice['message'], $GLOBALS['capstan_wp']['notices'] ) );
	}

	/**
	 * What one service raised.
	 *
	 * @param \Capstan\Contracts\Capstan $capstan The entry point.
	 */
	private function refusal( \Capstan\Contracts\Capstan $capstan ): \Throwable {
		try {
			$capstan->orgs();
		} catch ( \Throwable $raised ) {
			return $raised;
		}
		$this->fail( 'orgs() answered instead of refusing.' );
	}

	/**
	 * Capstan's plugin file hooks boot() to plugins_loaded, and boot() hooks the notices to admin_notices.
	 */
	public function test_boot_is_hooked_to_plugins_loaded_and_adds_the_notice_hook(): void {
		$this->load( array() );
		$this->assertNotEmpty( $this->hooked( 'plugins_loaded' ) );
		$this->assertEmpty( $this->hooked( 'admin_notices' ), 'Nothing is hooked to admin_notices before the boot.' );

		$this->plugins_loaded();

		$this->assertCount( 1, $this->hooked( 'admin_notices' ) );
	}

	/**
	 * Settled on issue 1: capstan_register_addons fires once on plugins_loaded, and hands its listeners an Addons.
	 */
	public function test_the_announcement_fires_once_with_an_addons(): void {
		$this->load( array() );

		$this->plugins_loaded();

		$fired = array_filter( $GLOBALS['capstan_wp']['fired'], static fn( array $fired ): bool => 'capstan_register_addons' === $fired[0] );
		$this->assertCount( 1, $fired );
		$this->assertCount( 1, $this->handed );
		$this->assertInstanceOf( Addons::class, $this->handed[0] );
	}

	/**
	 * An addon that adds itself on the action registers once, with the registry capstan() answers with.
	 */
	public function test_an_addon_that_adds_itself_registers_with_capstans_registry(): void {
		$addon = new FakeAddon( '1' );
		$this->load( array(), $addon );

		$this->plugins_loaded();

		$this->assertCount( 1, $addon->registered_with );
		$this->assertSame( capstan()->registry(), $addon->registered_with[0] );
	}

	/**
	 * The upgrader runs on boot. Before it, every service refuses. After it finds the schema current,
	 * the same entry point lets services through.
	 */
	public function test_the_upgrader_runs_on_boot_and_opens_the_services_when_the_schema_is_current(): void {
		$this->load( array() );
		$early = capstan();
		$this->assertInstanceOf( SchemaNotCurrent::class, $this->refusal( $early ), 'Before the boot, the schema is not checked.' );

		$this->plugins_loaded();

		$this->assertInstanceOf( NotBuilt::class, $this->refusal( $early ), 'The entry point taken before the boot now reaches the driver.' );
		$this->assertInstanceOf( NotBuilt::class, $this->refusal( capstan() ) );
		$this->assertSame( array(), $this->admin_notices() );
	}

	/**
	 * Decisions 73 and 74: a site ahead of the code shows its notice, runs no step, keeps its version,
	 * and refuses every service, also through an entry point taken before the boot. The registry
	 * answers and addons register.
	 */
	public function test_a_site_ahead_of_the_code_is_told_to_update_and_refuses_every_service(): void {
		$addon = new FakeAddon( '1' );
		$this->load( array( self::VERSION => '4' ), $addon );
		$early = capstan();

		$this->plugins_loaded();

		$notices = $this->admin_notices();
		$this->assertCount( 1, $notices );
		$this->assertMatchesRegularExpression( '/update/i', $notices[0] );
		$this->assertSame( '4', $GLOBALS['capstan_wp']['options'][ self::VERSION ] );
		$this->assertSame( array(), $GLOBALS['capstan_wp']['db'], 'Nothing is written past the options API.' );
		$this->assertSame( array(), array_filter( $GLOBALS['capstan_wp']['writes'], static fn( array $write ): bool => self::VERSION === $write[1] ) );
		$this->assertInstanceOf( SchemaNotCurrent::class, $this->refusal( $early ) );
		$this->assertInstanceOf( SchemaNotCurrent::class, $this->refusal( capstan() ) );
		$this->assertCount( 1, $addon->registered_with );
		$this->assertSame( capstan()->registry(), $addon->registered_with[0] );
	}

	/**
	 * Decision 75: on a site whose mode is not local, no step runs, no lock is taken, no notice shows,
	 * and the stored version is untouched, even when it is one the code cannot upgrade from. Addons
	 * still register (decision 77).
	 */
	public function test_a_site_whose_mode_is_not_local_runs_no_upgrade_and_shows_no_notice(): void {
		$addon = new FakeAddon( '1' );
		$this->load(
			array(
				self::MODE    => 'remote',
				self::VERSION => '4',
			),
			$addon
		);

		$this->plugins_loaded();

		$this->assertSame( array(), $this->admin_notices() );
		$this->assertSame( array(), $GLOBALS['capstan_wp']['db'], 'No lock is taken and nothing is written past the options API.' );
		$this->assertSame( array(), $GLOBALS['capstan_wp']['writes'], 'No option is written.' );
		$this->assertSame( '4', $GLOBALS['capstan_wp']['options'][ self::VERSION ] );
		$this->assertCount( 1, $addon->registered_with );
		$this->refusal( capstan() );
	}

	/**
	 * Decision 75: the same stored version that a remote site leaves alone is acted on once the mode
	 * is local. With no step shipped yet, acting on it means the notice for a site ahead of the code.
	 * That the missing steps run is for the integration suite, once step 1 ships.
	 */
	public function test_once_the_mode_is_local_the_stored_version_is_acted_on(): void {
		$this->load(
			array(
				self::MODE    => 'local',
				self::VERSION => '4',
			)
		);

		$this->plugins_loaded();

		$this->assertCount( 1, $this->admin_notices() );
	}

	/**
	 * Review two, finding 2: a stored version that is not a version is not taken for 0. The site shows
	 * one notice, writes nothing, refuses every service, and the stored value, which is data, reaches
	 * neither the notice nor the debug log. Addons still register.
	 */
	public function test_an_unreadable_stored_version_shows_one_notice_writes_nothing_and_refuses(): void {
		$stored = 'jane@example.org';
		$addon  = new FakeAddon( '1' );
		$this->load( array( self::VERSION => $stored ), $addon );
		$early = capstan();

		$this->plugins_loaded();

		$notices = $this->admin_notices();
		$this->assertCount( 1, $notices );
		$this->assertStringNotContainsString( $stored, $notices[0] );
		$this->assertSame( $stored, $GLOBALS['capstan_wp']['options'][ self::VERSION ] );
		$this->assertSame( array(), array_filter( $GLOBALS['capstan_wp']['writes'], static fn( array $write ): bool => self::VERSION === $write[1] ), 'The version is not written.' );
		$this->assertSame( array(), $GLOBALS['capstan_wp']['db'], 'Nothing is sent past the options API.' );
		$this->assertInstanceOf( SchemaNotCurrent::class, $this->refusal( $early ) );
		$this->assertInstanceOf( SchemaNotCurrent::class, $this->refusal( capstan() ) );
		try {
			( new \Capstan\Upgrade\OptionVersionStore() )->read();
			$this->fail( 'The store read the value as a version.' );
		} catch ( \UnexpectedValueException $raised ) {
			$message = $raised->getMessage();
		}
		foreach ( $GLOBALS['capstan_wp']['errors'] as $line ) {
			$this->assertStringNotContainsString( $stored, (string) $line, 'The debug line holds no stored data.' );
			if ( '' !== $message ) {
				$this->assertStringNotContainsString( $message, (string) $line, 'The debug line holds no error message: it can hold stored data.' );
			}
		}
		$this->assertCount( 1, $addon->registered_with );
	}

	/**
	 * Review four, finding 5, choice 10: with WordPress in debug mode, an upgrade that failed leaves
	 * one line for a developer that names the kind of error and the file and line it was raised at.
	 * The stand-in's wp_trigger_error() keeps every line, as WordPress does with WP_DEBUG on.
	 */
	public function test_a_failed_upgrade_leaves_one_debug_line_naming_the_kind_of_error_and_where(): void {
		$this->load( array( self::VERSION => 'abc' ) );

		$this->plugins_loaded();

		$errors = $GLOBALS['capstan_wp']['errors'];
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( \UnexpectedValueException::class, (string) $errors[0] );
		$this->assertMatchesRegularExpression( '/OptionVersionStore\.php line [1-9][0-9]*/', (string) $errors[0] );
	}

	/**
	 * Choice 22: Capstan closes the list when the announcement has finished, so an addon that kept
	 * the list and adds itself later is refused with a LogicException and never registers.
	 */
	public function test_an_addon_added_after_the_announcement_has_finished_is_refused(): void {
		$this->load( array() );
		$this->plugins_loaded();
		$late = new FakeAddon( '1', 'late' );

		$addons = $this->handed[0];
		$this->assertInstanceOf( Addons::class, $addons );
		try {
			$addons->add( $late );
			$this->fail( 'add() accepted an addon after the announcement had finished.' );
		} catch ( \LogicException $raised ) {
			$this->assertSame( array(), $late->registered_with );
		}
	}

	/**
	 * Settled on issue 1: an addon switched off is named in a notice, and its register() is never called.
	 */
	public function test_an_addon_switched_off_at_boot_is_named_in_a_notice(): void {
		$addon = new FakeAddon( '99', 'Faraway' );
		$this->load( array(), $addon );

		$this->plugins_loaded();

		$this->assertSame( array(), $addon->registered_with );
		$notices = $this->admin_notices();
		$this->assertCount( 1, $notices );
		$this->assertStringContainsString( 'Faraway', $notices[0] );
	}
}
