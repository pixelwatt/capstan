<?php
/**
 * Tests for how the site's schema version is read from its option.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Upgrade;

use Capstan\Upgrade\OptionVersionStore;
use PHPUnit\Framework\TestCase;

/**
 * Review two, finding 2 on pull request 15: what is stored in the version's option and is not a
 * version is never read as 0, which would run every step again on a site that already has them.
 *
 * Each test runs in a process of its own, over tests/php/Support/wordpress-stubs.inc, which stands in
 * for get_option(). The conditional move of the version, against a real options table, is for the
 * integration suite (issue 2).
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class OptionVersionStoreTest extends TestCase {

	/**
	 * The option that holds the site's schema version.
	 */
	private const VERSION = 'capstan_schema_version';

	/**
	 * Loads the stand-in for WordPress.
	 */
	protected function setUp(): void {
		require_once dirname( __DIR__, 2 ) . '/Support/wordpress-stubs.inc';
	}

	/**
	 * A site that has run no step stores no version, and is at 0.
	 */
	public function test_a_site_with_no_version_stored_is_at_zero(): void {
		$GLOBALS['capstan_wp']['options'] = array();

		$this->assertSame( 0, ( new OptionVersionStore() )->read() );
	}

	/**
	 * Versions written the one way the move writes them.
	 *
	 * @return array<string, array{string, int}>
	 */
	public static function versions(): array {
		return array(
			'one'    => array( '1', 1 ),
			'three'  => array( '3', 3 ),
			'twelve' => array( '12', 12 ),
		);
	}

	/**
	 * A whole number written in digits is read as that number.
	 *
	 * @dataProvider versions
	 * @param string $stored   What the option holds.
	 * @param int    $expected The version.
	 */
	public function test_a_stored_whole_number_is_read( string $stored, int $expected ): void {
		$GLOBALS['capstan_wp']['options'] = array( self::VERSION => $stored );

		$this->assertSame( $expected, ( new OptionVersionStore() )->read() );
	}

	/**
	 * What an option might hold that is not a version.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function not_versions(): array {
		return array(
			'letters'      => array( 'abc' ),
			'an address'   => array( 'jane@example.org' ),
			'a decimal'    => array( '1.0' ),
			'leading zero' => array( '03' ),
			'negative'     => array( '-1' ),
			'padded'       => array( ' 3' ),
			'a newline'    => array( "3\n" ),
			'an array'     => array( array( 3 ) ),
		);
	}

	/**
	 * Review two, finding 2: what is not a version raises, and is never read as 0.
	 *
	 * @dataProvider not_versions
	 * @param mixed $stored What the option holds.
	 */
	public function test_a_stored_value_that_is_not_a_version_raises( $stored ): void {
		$GLOBALS['capstan_wp']['options'] = array( self::VERSION => $stored );

		$this->expectException( \UnexpectedValueException::class );

		( new OptionVersionStore() )->read();
	}
}
