<?php
/**
 * Tests for where the test addon may run.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\TestAddon;

use Capstan\TestAddon\Environment;
use PHPUnit\Framework\TestCase;

/**
 * Settled on issue 2, part a of the guard: the test addon loads only where WordPress reports
 * "local". "development" is refused too, because WordPress means it for development sites that can
 * be reached from the internet, and so are "staging" and "production".
 */
final class EnvironmentTest extends TestCase {

	/**
	 * The one environment type the test addon runs in.
	 */
	public function test_a_local_site_is_allowed(): void {
		$this->assertTrue( Environment::allows( 'local' ) );
	}

	/**
	 * Every other type WordPress knows, and anything else, is refused.
	 *
	 * @dataProvider refused
	 * @param string $type What wp_get_environment_type() might report.
	 */
	public function test_every_other_environment_is_refused( string $type ): void {
		$this->assertFalse( Environment::allows( $type ) );
	}

	/**
	 * Types that are not "local", including near misses.
	 *
	 * @return array<string, array{string}>
	 */
	public static function refused(): array {
		return array(
			'development'          => array( 'development' ),
			'staging'              => array( 'staging' ),
			'production'           => array( 'production' ),
			'empty'                => array( '' ),
			'upper case'           => array( 'LOCAL' ),
			'with a space'         => array( 'local ' ),
			'with a newline'       => array( "local\n" ),
			'local as a prefix'    => array( 'localhost' ),
			'local inside another' => array( 'not-local' ),
		);
	}
}
