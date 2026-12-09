<?php
/**
 * Tests for the choice of driver and for services that are not built yet.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Driver;

use Capstan\Contracts\Capstan;
use Capstan\Driver\Chooser;
use Capstan\Driver\NotBuilt;
use Capstan\Registration\Registrations;
use PHPUnit\Framework\TestCase;

/**
 * The mode chooses the driver (Identifiers, in capstan-core.md). Settled on issue 1: any mode but
 * local still answers registry(), and every other service raises an error that says the remote driver
 * is not built, with no fallback to local data. Added in the brief: a service that is not built yet
 * fails loudly and never returns an empty answer.
 */
final class ChooserTest extends TestCase {

	/**
	 * Every method of Contracts\Capstan but registry(), which is the one that works.
	 *
	 * Read from the interface, so a service added later is covered without a change here.
	 *
	 * @return array<string, array{string}>
	 */
	public static function services(): array {
		$services = array();
		foreach ( ( new \ReflectionClass( Capstan::class ) )->getMethods() as $method ) {
			if ( 'registry' !== $method->getName() ) {
				$services[ $method->getName() ] = array( $method->getName() );
			}
		}
		return $services;
	}

	/**
	 * Modes that are not exactly local.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function other_modes(): array {
		return array(
			'remote'        => array( 'remote' ),
			'capitalised'   => array( 'Local' ),
			'padded'        => array( ' local' ),
			'empty string'  => array( '' ),
			'a number'      => array( 1 ),
			'an array'      => array( array( 'local' ) ),
			'anything else' => array( 'hosted' ),
		);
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
		$this->fail( $service . '() answered with ' . get_debug_type( $answer ) . ' instead of failing.' );
	}

	/**
	 * The local mode gets an entry point whose registry works.
	 */
	public function test_the_local_mode_gets_an_entry_point_whose_registry_works(): void {
		$registry = new Registrations();

		$capstan = Chooser::for_mode( 'local', $registry );

		$this->assertInstanceOf( Capstan::class, $capstan );
		$this->assertSame( $registry, $capstan->registry() );
	}

	/**
	 * Every service the local driver has not built raises NotBuilt, which names it.
	 *
	 * @dataProvider services
	 * @param string $service The method's name.
	 */
	public function test_a_service_the_local_driver_has_not_built_fails_loudly_and_names_itself( string $service ): void {
		$raised = $this->raised( Chooser::for_mode( 'local', new Registrations() ), $service );

		$this->assertInstanceOf( NotBuilt::class, $raised );
		$this->assertStringContainsString( $service, $raised->getMessage() );
	}

	/**
	 * Any mode but local still hands back an entry point, and its registry works.
	 *
	 * @dataProvider other_modes
	 * @param mixed $mode The stored mode.
	 */
	public function test_a_mode_other_than_local_still_answers_registry( mixed $mode ): void {
		$registry = new Registrations();

		$capstan = Chooser::for_mode( $mode, $registry );

		$this->assertInstanceOf( Capstan::class, $capstan );
		$this->assertSame( $registry, $capstan->registry() );
	}

	/**
	 * Under any mode but local, every other service says the remote driver is not built.
	 *
	 * @dataProvider services
	 * @param string $service The method's name.
	 */
	public function test_a_mode_other_than_local_refuses_every_other_service_and_says_why( string $service ): void {
		$raised = $this->raised( Chooser::for_mode( 'remote', new Registrations() ), $service );

		$this->assertInstanceOf( NotBuilt::class, $raised );
		$this->assertStringContainsStringIgnoringCase( 'remote', $raised->getMessage() );
		$this->assertStringContainsString( $service, $raised->getMessage() );
	}

	/**
	 * Decision 75: the driver, and not the upgrader, says whether the data is in the site's own
	 * database. The local driver says it is.
	 */
	public function test_the_local_driver_says_it_uses_the_sites_database(): void {
		$this->assertTrue( Chooser::for_mode( 'local', new Registrations() )->uses_site_database() );
	}

	/**
	 * Decision 75: under any mode but local, the driver says the data is not in the site's database,
	 * so no upgrade step runs there.
	 *
	 * @dataProvider other_modes
	 * @param mixed $mode The stored mode.
	 */
	public function test_a_mode_other_than_local_says_it_does_not_use_the_sites_database( mixed $mode ): void {
		$this->assertFalse( Chooser::for_mode( $mode, new Registrations() )->uses_site_database() );
	}

	/**
	 * A mode that is not local never falls back to the local driver.
	 *
	 * @dataProvider other_modes
	 * @param mixed $mode The stored mode.
	 */
	public function test_a_mode_other_than_local_does_not_fall_back_to_local( mixed $mode ): void {
		$local = Chooser::for_mode( 'local', new Registrations() );
		$other = Chooser::for_mode( $mode, new Registrations() );

		$this->assertNotSame( get_class( $local ), get_class( $other ) );
	}
}
