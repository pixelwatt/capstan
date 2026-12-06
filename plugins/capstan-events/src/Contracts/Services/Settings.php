<?php
/**
 * Service interface: Settings
 *
 * @package Capstan\Events
 */

declare( strict_types=1 );

namespace Capstan\Events\Contracts\Services;

use Capstan\Contracts\Exceptions;
use Capstan\Events\Contracts\Records;

/**
 * The settings that govern rules.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Settings {

	/**
	 * Pull frequency, sources, key modes and the recurring window.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan-events/v1 GET /settings
	 *
	 * @return Records\Settings
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function get(): Records\Settings;

	/**
	 * Change the Events settings.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan-events/v1 PATCH /settings
	 *
	 * @param array<string, mixed> $changes Only the fields being changed.
	 * @param int                  $version The version the changes started from (rule 7).
	 * @return Records\Settings
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update( array $changes, int $version ): Records\Settings;
}
