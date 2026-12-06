<?php
/**
 * Service interface: Roles
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Services;

use Capstan\Contracts\Exceptions;
use Capstan\Contracts\ListQuery;
use Capstan\Contracts\Page;
use Capstan\Contracts\Records;

/**
 * The roles a member can hold.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Roles {

	/**
	 * The roles a member can hold, with their capabilities.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 GET /roles
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Role|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function find( ListQuery $query ): Page;
}
