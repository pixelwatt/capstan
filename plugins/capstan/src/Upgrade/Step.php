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
 *
 * A step makes its change directly, with $wpdb and the table names it is given. It calls no Capstan
 * service and emits no event (decision 78). Services are written for the schema this copy ships,
 * and a step runs on a schema that is not there yet. Every service refuses until the upgrade has
 * finished, the permission check, the callers and the dispatcher among them, so a step has no
 * caller and needs none.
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
	 * including after its last statement. A step that raised, or that the request died inside, is
	 * run again no sooner than 15 minutes later.
	 *
	 * It must finish well inside 15 minutes. A request that is longer than that inside one step is
	 * taken for dead, and another request then starts the same step beside it. A change to many
	 * rows runs in batches instead.
	 *
	 * @param Tables $tables Names Capstan's tables with the site's prefix.
	 * @throws \Throwable When the change cannot be finished.
	 */
	public function run( Tables $tables ): void;
}
