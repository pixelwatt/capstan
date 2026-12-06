<?php
/**
 * Service interface: Audit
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
 * The audit log. Site admins only.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Audit {

	/**
	 * The audit log.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 GET /audit
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\AuditEntry|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function find( ListQuery $query ): Page;
}
