<?php
/**
 * The base of every integration test.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration;

/**
 * The base of every integration test.
 *
 * WordPress's own test case wraps each test in a transaction and rolls it back, so a test leaves
 * nothing behind. A test whose rule is about two requests at once cannot work inside a transaction:
 * use CommittingTestCase for that.
 */
abstract class TestCase extends \WP_UnitTestCase {

	/**
	 * The id of the second site, for a test that only makes sense on multisite.
	 *
	 * On a single site the test is marked as skipped, and the multisite run is where it counts.
	 */
	protected function second_site(): int {
		$second = Sites::second();
		if ( null === $second ) {
			$this->markTestSkipped( 'This test needs the second site, which exists in the multisite run.' );
		}
		return $second;
	}
}
