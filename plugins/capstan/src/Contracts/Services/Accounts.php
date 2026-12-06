<?php
/**
 * Service interface: Accounts
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Services;

use Capstan\Contracts\Exceptions;
use Capstan\Contracts\Records;

/**
 * The signed-in person's own account.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Accounts {

	/**
	 * Profile, preferences and the caller's orgs with roles and capabilities.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 GET /me
	 *
	 * @return Records\Account
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function me(): Records\Account;

	/**
	 * Change the name and the attribution preference.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 PATCH /me
	 *
	 * @param array<string, mixed> $changes Only the fields being changed.
	 * @param int                  $version The version the changes started from (rule 7).
	 * @return Records\Account
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update_me( array $changes, int $version ): Records\Account;

	/**
	 * Close the account.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 DELETE /me
	 *
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function close_me(): void;
}
