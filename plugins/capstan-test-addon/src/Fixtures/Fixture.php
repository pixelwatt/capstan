<?php
/**
 * One part of the known set of records.
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

namespace Capstan\TestAddon\Fixtures;

/**
 * One part of the known set of callers and records that a test run starts from.
 *
 * Each brief adds a fixture for the callers and records it introduces, to the list in Fixtures. A
 * fixture reaches Capstan's records through Capstan's services and never through its tables.
 */
interface Fixture {

	/**
	 * Whether the site already holds a record of the kind this fixture makes.
	 *
	 * It is asked before anything is made, on a site the test addon has not seeded. A yes means the
	 * records are not the test addon's, and nothing is made.
	 */
	public function site_holds_records(): bool;

	/**
	 * Makes this fixture's callers and records, and says what it made.
	 *
	 * @param Known $known What has been made so far, by the fixtures before this one. This one adds to it.
	 * @throws \RuntimeException When something could not be made.
	 */
	public function create( Known $known ): void;
}
