<?php
/**
 * Tests for Capstan's admin notices, in a real wp-admin.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\Admin;

use Capstan\Admin\Notices;
use Capstan\Contracts\Registration\Addon;
use Capstan\Contracts\Registration\Registry;
use Capstan\Registration\AddonList;
use Capstan\Registration\Registrations;
use Capstan\Storage\Tables;
use Capstan\Tests\Integration\CommittingTestCase;
use Capstan\Tests\Integration\Support\Rows;
use Capstan\Tests\Support\FixedClock;
use Capstan\Tests\Support\Journal;
use Capstan\Tests\Support\RecordingStep;
use Capstan\Upgrade\OptionFailureStore;
use Capstan\Upgrade\OptionLock;
use Capstan\Upgrade\OptionVersionStore;
use Capstan\Upgrade\Outcome;
use Capstan\Upgrade\Upgrader;

/**
 * Carried from CAP-01 to issue 2, item 4: the notices in a real wp-admin. A user with
 * activate_plugins sees each notice on a core screen such as Plugins: a failed step, which stays on
 * later requests until the step succeeds; a site ahead of the code; an addon that needs a newer API
 * version; an unreadable declaration; and a taken name. A user without it, such as an editor, sees
 * none. The markup is WordPress's own wp_admin_notice() (decision 76), and it meets WCAG 2.2 AA.
 *
 * The upgrade outcomes come from the real upgrader over the real options table, with steps of the
 * test's own, because Capstan ships none yet. Each upgrader is one request.
 */
final class NoticesTest extends CommittingTestCase {

	/**
	 * A time.
	 */
	private const T0 = 1_800_000_000;

	/**
	 * A message a step raises, which must never reach a notice (decision 72).
	 */
	private const SECRET = 'SECRET-row-holds-jane@example.org';

	/**
	 * What the steps did.
	 *
	 * @var Journal
	 */
	private Journal $journal;

	/**
	 * The users the test made.
	 *
	 * @var list<int>
	 */
	private array $users = array();

	/**
	 * Starts each test on a site that has run no step, on the Plugins screen.
	 */
	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'capstan_schema_version', 'capstan_upgrade_failure', 'capstan_upgrade_lock' ) as $option ) {
			Rows::delete( $option );
		}
		self::flush_cache();
		$this->journal = new Journal();
		set_current_screen( 'plugins' );
	}

	/**
	 * Removes the users the test made, and leaves the screen.
	 */
	public function tear_down(): void {
		wp_set_current_user( 0 );
		foreach ( $this->users as $id ) {
			if ( is_multisite() ) {
				require_once ABSPATH . 'wp-admin/includes/ms.php';
				revoke_super_admin( $id );
				wpmu_delete_user( $id );
			} else {
				require_once ABSPATH . 'wp-admin/includes/user.php';
				wp_delete_user( $id );
			}
		}
		$this->users               = array();
		$GLOBALS['current_screen'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Leaves the screen the test set.
		parent::tear_down();
	}

	/**
	 * Signs in a person who can manage plugins: an administrator, and on a network a super admin,
	 * because WordPress gives a site's administrator activate_plugins only where the network allows.
	 */
	private function sign_in_plugin_manager(): void {
		$id = wp_insert_user(
			array(
				'user_login' => 'notices-admin-' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $id );
		$this->users[] = $id;
		if ( is_multisite() ) {
			grant_super_admin( $id );
		}
		wp_set_current_user( $id );
		$this->assertTrue( current_user_can( 'activate_plugins' ) );
	}

	/**
	 * Signs in an editor, who cannot manage plugins.
	 */
	private function sign_in_editor(): void {
		$id = wp_insert_user(
			array(
				'user_login' => 'notices-editor-' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		$this->assertIsInt( $id );
		$this->users[] = $id;
		wp_set_current_user( $id );
		$this->assertFalse( current_user_can( 'activate_plugins' ) );
	}

	/**
	 * One request's upgrade, with two steps of the test's own, over the site's real options.
	 *
	 * @param int    $time        The time of the request.
	 * @param bool   $second_fails Whether step 2 raises.
	 * @param string $request   Which request.
	 */
	private function upgrade( int $time, bool $second_fails, string $request ): Outcome {
		global $wpdb;
		$steps             = array(
			1 => new RecordingStep( 1, $this->journal ),
			2 => new RecordingStep( 2, $this->journal ),
		);
		$steps[2]->fails   = $second_fails;
		$steps[2]->message = self::SECRET;
		$clock             = new FixedClock( $time );
		$prefix            = $wpdb->prefix;
		return $this->as_another_request(
			static fn (): Outcome => ( new Upgrader( $steps, new OptionVersionStore(), new OptionLock( $clock ), new OptionFailureStore(), new Tables( $prefix ), $clock ) )->run(),
			$request
		);
	}

	/**
	 * What the notices print, and what each was given to wp_admin_notice().
	 *
	 * @param Outcome|null   $upgrade What the upgrader did on this request.
	 * @param AddonList|null $addons  The addons that announced themselves.
	 * @return array{html: string, notices: list<array{message: string, args: array<string, mixed>}>}
	 */
	private function render( ?Outcome $upgrade, ?AddonList $addons = null ): array {
		$notices  = array();
		$listener = static function ( $message, $args ) use ( &$notices ): void {
			$notices[] = array(
				'message' => (string) $message,
				'args'    => (array) $args,
			);
		};
		add_action( 'wp_admin_notice', $listener, 10, 2 );
		ob_start();
		try {
			( new Notices( $upgrade, $addons ?? $this->addons(), CAPSTAN_API_VERSION ) )->render();
		} finally {
			$html = (string) ob_get_clean();
			remove_action( 'wp_admin_notice', $listener, 10 );
		}
		return array(
			'html'    => $html,
			'notices' => $notices,
		);
	}

	/**
	 * Addons announced in order, and the list closed.
	 *
	 * @param Addon ...$addons The addons.
	 */
	private function addons( Addon ...$addons ): AddonList {
		$list = new AddonList( CAPSTAN_API_VERSION, new Registrations() );
		foreach ( $addons as $addon ) {
			$list->add( $addon );
		}
		$list->close();
		return $list;
	}

	/**
	 * An addon.
	 *
	 * @param string $name     Its name.
	 * @param string $requires The API version it needs.
	 */
	private static function addon( string $name, string $requires = '1' ): Addon {
		return new class( $name, $requires ) implements Addon {

			/**
			 * Constructor.
			 *
			 * @param string $name     Its name.
			 * @param string $requires The API version it needs.
			 */
			public function __construct( private readonly string $name, private readonly string $requires ) {
			}

			/**
			 * Its name.
			 */
			public function name(): string {
				return $this->name;
			}

			/**
			 * Its version.
			 */
			public function version(): string {
				return '1.0.0';
			}

			/**
			 * The API version it needs.
			 */
			public function requires_api(): string {
				return $this->requires;
			}

			/**
			 * Registers nothing.
			 *
			 * @param Registry $registry Where to register.
			 */
			public function register( Registry $registry ): void {
			}
		};
	}

	/**
	 * Holds a notice to WordPress's own markup, and to what WCAG 2.2 AA asks of it: the state is
	 * said in words, in a paragraph, inside the notice, and not by colour alone.
	 *
	 * @param string $html The printed notices.
	 * @param string $type The notice's type.
	 */
	private function assert_wordpress_notice( string $html, string $type ): void {
		$this->assertMatchesRegularExpression( '/<div[^>]*class="[^"]*\bnotice\b[^"]*\bnotice-' . $type . '\b/', $html );
		$this->assertMatchesRegularExpression( '/<p>\s*\S.*<\/p>/s', $html, 'The state is said in words, in a paragraph.' );
		$this->assertStringNotContainsString( 'style=', $html, 'Nothing is drawn with a colour of its own.' );
		$this->assertDoesNotMatchRegularExpression( '/\sid=/', $html, 'No id that a second notice could repeat.' );
	}

	/**
	 * A failed step shows an error notice, through wp_admin_notice(), without the error's message.
	 */
	public function test_a_failed_step_shows_a_notice_to_a_person_who_can_manage_plugins(): void {
		$failed = $this->upgrade( self::T0, true, 'first' );
		$this->assertSame( Outcome::FAILED, $failed->state, 'Step 2 failed.' );
		$this->sign_in_plugin_manager();

		$shown = $this->render( $failed );

		$this->assertCount( 1, $shown['notices'] );
		$this->assertSame( 'error', $shown['notices'][0]['args']['type'] ?? null );
		$this->assert_wordpress_notice( $shown['html'], 'error' );
		$this->assertStringNotContainsString( self::SECRET, $shown['html'] );
		$this->assertStringContainsString( 'Capstan', wp_strip_all_tags( $shown['html'] ) );
	}

	/**
	 * The failed step's notice stays on later requests, which run nothing, until the step succeeds.
	 */
	public function test_the_failed_steps_notice_stays_until_the_step_succeeds(): void {
		$this->upgrade( self::T0, true, 'first' );
		$this->sign_in_plugin_manager();

		$later = $this->upgrade( self::T0 + 60, true, 'later' );
		$this->assertSame( Outcome::WAITING, $later->state, 'A later request runs nothing inside 15 minutes.' );
		$this->assertCount( 1, $this->render( $later )['notices'], 'The notice is still there.' );

		$retried_and_failed = $this->upgrade( self::T0 + 901, true, 'retry' );
		$this->assertCount( 1, $this->render( $retried_and_failed )['notices'] );

		$succeeded = $this->upgrade( self::T0 + 1900, false, 'success' );
		$this->assertSame( Outcome::UPGRADED, $succeeded->state );
		$this->assertSame( array(), $this->render( $succeeded )['notices'], 'Once the step succeeds, the notice goes.' );

		$after = $this->upgrade( self::T0 + 1960, false, 'after' );
		$this->assertSame( Outcome::CURRENT, $after->state );
		$this->assertSame( array(), $this->render( $after )['notices'], 'And it does not come back on the next request.' );
	}

	/**
	 * A site ahead of the code is told to update Capstan.
	 */
	public function test_a_site_ahead_of_the_code_shows_a_notice(): void {
		Rows::put( 'capstan_schema_version', '5' );
		$ahead = $this->upgrade( self::T0, false, 'first' );
		$this->assertSame( Outcome::AHEAD, $ahead->state );
		$this->sign_in_plugin_manager();

		$shown = $this->render( $ahead );

		$this->assertCount( 1, $shown['notices'] );
		$this->assert_wordpress_notice( $shown['html'], (string) ( $shown['notices'][0]['args']['type'] ?? '' ) );
		$this->assertMatchesRegularExpression( '/update/i', wp_strip_all_tags( $shown['html'] ) );
	}

	/**
	 * An addon that needs a newer API version is named, with what it needs.
	 */
	public function test_an_addon_that_needs_a_newer_api_version_shows_a_notice(): void {
		$this->sign_in_plugin_manager();

		$shown = $this->render( null, $this->addons( self::addon( 'Acme Directory', '99' ) ) );

		$this->assertCount( 1, $shown['notices'] );
		$this->assert_wordpress_notice( $shown['html'], (string) ( $shown['notices'][0]['args']['type'] ?? '' ) );
		$this->assertStringContainsString( 'Acme Directory', wp_strip_all_tags( $shown['html'] ) );
		$this->assertStringContainsString( '99', wp_strip_all_tags( $shown['html'] ) );
	}

	/**
	 * An addon whose declaration cannot be read is named (decision 80).
	 */
	public function test_an_unreadable_declaration_shows_a_notice(): void {
		$this->sign_in_plugin_manager();

		$shown = $this->render( null, $this->addons( self::addon( 'Acme Directory', '1.0' ) ) );

		$this->assertCount( 1, $shown['notices'] );
		$this->assert_wordpress_notice( $shown['html'], (string) ( $shown['notices'][0]['args']['type'] ?? '' ) );
		$this->assertStringContainsString( 'Acme Directory', wp_strip_all_tags( $shown['html'] ) );
	}

	/**
	 * A second addon that announces a taken name is named (decision 71).
	 */
	public function test_a_taken_name_shows_a_notice(): void {
		$this->sign_in_plugin_manager();

		$shown = $this->render( null, $this->addons( self::addon( 'Acme Directory' ), self::addon( 'Acme Directory' ) ) );

		$this->assertCount( 1, $shown['notices'] );
		$this->assert_wordpress_notice( $shown['html'], (string) ( $shown['notices'][0]['args']['type'] ?? '' ) );
		$this->assertStringContainsString( 'Acme Directory', wp_strip_all_tags( $shown['html'] ) );
	}

	/**
	 * All of them at once: each is its own notice.
	 */
	public function test_each_notice_shows_on_its_own(): void {
		$failed = $this->upgrade( self::T0, true, 'first' );
		$this->sign_in_plugin_manager();
		$addons = $this->addons( self::addon( 'Needs More', '99' ), self::addon( 'Unreadable', '01' ), self::addon( 'Taken' ), self::addon( 'Taken' ) );

		$this->assertCount( 4, $this->render( $failed, $addons )['notices'] );
	}

	/**
	 * An editor, who cannot manage plugins, sees none of them.
	 */
	public function test_a_person_who_cannot_manage_plugins_sees_no_notice(): void {
		$failed = $this->upgrade( self::T0, true, 'first' );
		$addons = $this->addons( self::addon( 'Needs More', '99' ), self::addon( 'Unreadable', '01' ), self::addon( 'Taken' ), self::addon( 'Taken' ) );
		$this->sign_in_editor();

		$shown = $this->render( $failed, $addons );

		$this->assertSame( array(), $shown['notices'] );
		$this->assertSame( '', trim( $shown['html'] ) );

		Rows::put( 'capstan_schema_version', '5' );
		$this->assertSame( array(), $this->render( $this->upgrade( self::T0, false, 'ahead' ) )['notices'] );
	}

	/**
	 * Capstan's notices are hooked to admin_notices, which every core screen prints.
	 */
	public function test_the_notices_are_hooked_to_admin_notices(): void {
		$hooked = false;
		foreach ( $GLOBALS['wp_filter']['admin_notices']->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$hooked = $hooked || ( is_array( $callback['function'] ) && $callback['function'][0] instanceof Notices );
			}
		}
		$this->assertTrue( $hooked );
	}
}
