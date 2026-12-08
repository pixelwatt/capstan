<?php
/**
 * Tests for the refusal of every service while the schema is not current.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Driver;

use Capstan\Contracts\Capstan;
use Capstan\Driver\Chooser;
use Capstan\Driver\Guarded;
use Capstan\Driver\NotBuilt;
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
use Capstan\Upgrade\Schema;
use Capstan\Upgrade\SchemaNotCurrent;
use Capstan\Upgrade\Upgrader;
use PHPUnit\Framework\TestCase;

/**
 * Decisions 73 and 74: while a site's schema is not current, every service refuses with one error,
 * the registry still answers and addons still register. That covers a failed step, an upgrade under
 * way in another request, a downgrade, and the moments before Capstan has checked.
 *
 * The outcomes come from the real upgrader, run over steps and stores kept in memory.
 */
final class GuardedTest extends TestCase {

	/**
	 * The time.
	 */
	private const T0 = 1_800_000_000;

	/**
	 * Every method of Contracts\Capstan but registry(). Read from the interface, so a service added
	 * later is covered without a change here.
	 *
	 * @return array<string, array{string}>
	 */
	public static function services(): array {
		return ChooserTest::services();
	}

	/**
	 * What the upgrader reports when the schema is not current, by situation.
	 *
	 * @return array<string, array{\Closure}>
	 */
	public static function not_current(): array {
		return array(
			'a step failed on this request'      => array(
				static function (): Outcome {
					$steps           = self::steps( 2 );
					$steps[2]->fails = true;
					return self::upgrade( $steps, new MemoryVersionStore( 0 ) );
				},
			),
			'a step failed a minute ago'         => array(
				static fn(): Outcome => self::upgrade(
					self::steps( 2 ),
					new MemoryVersionStore( 1 ),
					new LockRow(),
					new MemoryFailureStore( new Failure( 2, self::T0 - 60 ) )
				),
			),
			'another request is upgrading'       => array(
				static fn(): Outcome => self::upgrade( self::steps( 2 ), new MemoryVersionStore( 0 ), LockRow::held_elsewhere( 1, self::T0 ) ),
			),
			'the site is ahead of the code'      => array(
				static fn(): Outcome => self::upgrade( self::steps( 2 ), new MemoryVersionStore( 3 ) ),
			),
			'a dead run left the lock in a step' => array(
				static fn(): Outcome => self::upgrade( self::steps( 2 ), new MemoryVersionStore( 1 ), LockRow::held_elsewhere( 2, self::T0 - 60, true ) ),
			),
			'the stored version cannot be read'  => array(
				static function (): Outcome {
					$versions             = new MemoryVersionStore( 1 );
					$versions->unreadable = true;
					return self::upgrade( self::steps( 2 ), $versions );
				},
			),
		);
	}

	/**
	 * Steps that record nothing anyone reads.
	 *
	 * @param int $count How many.
	 * @return array<int, RecordingStep>
	 */
	private static function steps( int $count ): array {
		$journal = new Journal();
		$steps   = array();
		for ( $number = 1; $number <= $count; $number++ ) {
			$steps[ $number ] = new RecordingStep( $number, $journal );
		}
		return $steps;
	}

	/**
	 * Runs the upgrader once.
	 *
	 * @param array<int, RecordingStep> $steps    The steps.
	 * @param MemoryVersionStore        $versions The site's version.
	 * @param LockRow|null              $row      The site's lock.
	 * @param MemoryFailureStore|null   $failures What the site remembers.
	 */
	private static function upgrade( array $steps, MemoryVersionStore $versions, ?LockRow $row = null, ?MemoryFailureStore $failures = null ): Outcome {
		$clock = new FixedClock( self::T0 );
		return ( new Upgrader(
			$steps,
			$versions,
			new MemoryLock( $row ?? new LockRow(), $clock ),
			$failures ?? new MemoryFailureStore(),
			new Tables( 'wp_' ),
			$clock
		) )->run();
	}

	/**
	 * The entry point over the local driver.
	 *
	 * @param Schema        $schema   What the request knows of the schema.
	 * @param Registrations $registry The registry.
	 */
	private function local( Schema $schema, Registrations $registry ): Guarded {
		return new Guarded( Chooser::for_mode( 'local', $registry ), $schema );
	}

	/**
	 * Calls one service, and returns what it raised.
	 *
	 * @param Capstan $capstan The entry point.
	 * @param string  $service The method's name.
	 */
	private function raised( Capstan $capstan, string $service ): \Throwable {
		try {
			$answer = $capstan->{$service}();
		} catch ( \Throwable $raised ) {
			return $raised;
		}
		$this->fail( $service . '() answered with ' . get_debug_type( $answer ) . ' instead of refusing.' );
	}

	/**
	 * Decision 74: before the upgrader has run on this request, every service refuses with the one error.
	 *
	 * @dataProvider services
	 * @param string $service The method's name.
	 */
	public function test_every_service_refuses_before_the_schema_is_checked( string $service ): void {
		$raised = $this->raised( $this->local( new Schema(), new Registrations() ), $service );

		$this->assertInstanceOf( SchemaNotCurrent::class, $raised );
	}

	/**
	 * Decisions 73 and 74: in every situation where the schema is not current, every service refuses
	 * with the one error.
	 *
	 * @dataProvider not_current
	 * @param \Closure $situation Runs the upgrader into the situation, and returns what it reported.
	 */
	public function test_every_service_refuses_with_one_error_while_the_schema_is_not_current( \Closure $situation ): void {
		$outcome = $situation();
		$this->assertFalse( $outcome->is_current(), 'The situation was not set up: the upgrader reported ' . $outcome->state . '.' );
		$schema = new Schema();
		$schema->settle( $outcome );
		$capstan = $this->local( $schema, new Registrations() );

		$errors = array();
		foreach ( array_keys( self::services() ) as $service ) {
			$raised = $this->raised( $capstan, $service );
			$this->assertInstanceOf( SchemaNotCurrent::class, $raised, $service . '() did not refuse with the one error.' );
			$errors[ get_class( $raised ) ] = true;
		}
		$this->assertCount( 1, $errors );
	}

	/**
	 * Decision 78: the permission check, the callers and the dispatcher are services like the rest,
	 * and refuse while the schema is not current. The list of services is read from the interface,
	 * so this holds that they are on it.
	 */
	public function test_access_callers_and_dispatcher_are_among_the_services_that_refuse(): void {
		$this->assertArrayHasKey( 'access', self::services() );
		$this->assertArrayHasKey( 'callers', self::services() );
		$this->assertArrayHasKey( 'dispatcher', self::services() );

		$schema = new Schema();
		$schema->settle( self::upgrade( self::steps( 2 ), new MemoryVersionStore( 0 ), LockRow::held_elsewhere( 1, self::T0 ) ) );
		$capstan = $this->local( $schema, new Registrations() );
		foreach ( array( 'access', 'callers', 'dispatcher' ) as $service ) {
			$this->assertInstanceOf( SchemaNotCurrent::class, $this->raised( $capstan, $service ), $service . '() during another request\'s upgrade.' );
		}
	}

	/**
	 * Decision 74: the registry answers and addons register while the schema is not current.
	 *
	 * @dataProvider not_current
	 * @param \Closure $situation Runs the upgrader into the situation, and returns what it reported.
	 */
	public function test_the_registry_answers_and_addons_register_while_the_schema_is_not_current( \Closure $situation ): void {
		$schema = new Schema();
		$schema->settle( $situation() );
		$registry = new Registrations();
		$capstan  = $this->local( $schema, $registry );
		$addons   = new AddonList( '1', $capstan->registry() );
		$addon    = new FakeAddon( '1' );

		$addons->add( $addon );

		$this->assertSame( $registry, $capstan->registry() );
		$this->assertSame( array( $addon ), $addons->accepted() );
		$this->assertSame( array( $registry ), $addon->registered_with );
	}

	/**
	 * Once the upgrader finds the schema current, the guard lets each service through to the driver.
	 *
	 * @dataProvider services
	 * @param string $service The method's name.
	 */
	public function test_a_current_schema_lets_each_service_through( string $service ): void {
		foreach ( array( self::upgrade( self::steps( 2 ), new MemoryVersionStore( 2 ) ), self::upgrade( self::steps( 2 ), new MemoryVersionStore( 0 ) ) ) as $outcome ) {
			$this->assertTrue( $outcome->is_current() );
			$schema = new Schema();
			$schema->settle( $outcome );

			$raised = $this->raised( $this->local( $schema, new Registrations() ), $service );

			$this->assertInstanceOf( NotBuilt::class, $raised, 'The local driver has built no service yet, so getting through means NotBuilt.' );
		}
	}

	/**
	 * Decision 74: the refusal holds however early the entry point was made. One made before the
	 * upgrader ran refuses until the schema is found current, and follows what was found.
	 */
	public function test_an_entry_point_made_before_the_check_follows_what_the_check_found(): void {
		$ahead_schema   = new Schema();
		$ahead          = $this->local( $ahead_schema, new Registrations() );
		$current_schema = new Schema();
		$current        = $this->local( $current_schema, new Registrations() );

		$ahead_schema->settle( self::upgrade( self::steps( 1 ), new MemoryVersionStore( 2 ) ) );
		$current_schema->settle( self::upgrade( self::steps( 1 ), new MemoryVersionStore( 0 ) ) );

		$this->assertInstanceOf( SchemaNotCurrent::class, $this->raised( $ahead, 'orgs' ) );
		$this->assertInstanceOf( NotBuilt::class, $this->raised( $current, 'orgs' ) );
	}

	/**
	 * Decision 77: on a site whose mode is not local, every service still refuses, and the registry answers.
	 *
	 * @dataProvider services
	 * @param string $service The method's name.
	 */
	public function test_a_mode_other_than_local_refuses_every_service_behind_the_guard( string $service ): void {
		$registry = new Registrations();
		$capstan  = new Guarded( Chooser::for_mode( 'remote', $registry ), new Schema() );

		$this->raised( $capstan, $service );
		$this->assertSame( $registry, $capstan->registry() );
	}
}
