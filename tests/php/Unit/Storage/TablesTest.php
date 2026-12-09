<?php
/**
 * Tests for table names.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Storage;

use Capstan\Storage\Tables;
use PHPUnit\Framework\TestCase;

/**
 * Multisite and Identifiers, in capstan-core.md: tables use the site's own prefix, then capstan_.
 */
final class TablesTest extends TestCase {

	/**
	 * A table name is the sites prefix then capstan then the table.
	 */
	public function test_a_table_name_is_the_sites_prefix_then_capstan_then_the_table(): void {
		$this->assertSame( 'wp_capstan_orgs', ( new Tables( 'wp_' ) )->name( 'orgs' ) );
	}

	/**
	 * Two sites on one network name different tables.
	 */
	public function test_two_sites_on_one_network_name_different_tables(): void {
		$first  = ( new Tables( 'wp_' ) )->name( 'orgs' );
		$second = ( new Tables( 'wp_2_' ) )->name( 'orgs' );

		$this->assertSame( 'wp_2_capstan_orgs', $second );
		$this->assertNotSame( $first, $second );
	}

	/**
	 * Names that are not a plain table name.
	 *
	 * @return array<string, array{string}>
	 */
	public static function unsafe_names(): array {
		return array(
			'a quote'      => array( "orgs'" ),
			'a statement'  => array( 'orgs; DROP TABLE wp_users' ),
			'a backtick'   => array( 'orgs`' ),
			'another site' => array( '../wp_2_capstan_orgs' ),
			'empty'        => array( '' ),
			'a newline'    => array( "orgs\n" ),
		);
	}

	/**
	 * A table name ends up in SQL, so one that could break out of it is refused.
	 *
	 * @dataProvider unsafe_names
	 * @param string $name The name.
	 */
	public function test_a_name_that_could_break_out_of_sql_is_refused( string $name ): void {
		$this->expectException( \InvalidArgumentException::class );
		( new Tables( 'wp_' ) )->name( $name );
	}
}
