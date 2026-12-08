<?php
/**
 * One numbered upgrade step.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

use Capstan\Storage\Tables;

/**
 * One numbered upgrade step: a single change to a table or to stored data.
 *
 * A step's number is its place in Steps::all(). Once released, a step is never edited, renumbered
 * or removed, because a site somewhere has already run it.
 */
interface Step {

	/**
	 * Makes the change.
	 *
	 * Returning says the change is complete, and the site's schema version then moves to this step.
	 * Raise an exception when the change cannot be finished: $wpdb reports a failed query by
	 * returning false, so check each result.
	 *
	 * It must be safe to run again, on a site where an earlier run stopped anywhere inside it,
	 * including after its last statement.
	 *
	 * @param Tables $tables Names Capstan's tables with the site's prefix.
	 * @throws \Throwable When the change cannot be finished.
	 */
	public function run( Tables $tables ): void;
}
