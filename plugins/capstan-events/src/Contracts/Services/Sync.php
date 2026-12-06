<?php
/**
 * Service interface: Sync
 *
 * @package Capstan\Events
 */

declare( strict_types=1 );

namespace Capstan\Events\Contracts\Services;

use Capstan\Contracts\Exceptions;

/**
 * Site-wide sync and the daily calendar check.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Sync {

	/**
	 * Sync every feed.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan-events/v1 POST /sync
	 *
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function sync_all(): void;

	/**
	 * Run the daily check of calendar events against event records.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan-events/v1 POST /check
	 *
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function check_calendar(): void;
}
