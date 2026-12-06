<?php
/**
 * Service interface: Sources
 *
 * @package Capstan\Events
 */

declare( strict_types=1 );

namespace Capstan\Events\Contracts\Services;

use Capstan\Contracts\Exceptions;
use Capstan\Contracts\ListQuery;
use Capstan\Contracts\Page;
use Capstan\Contracts\Records as CoreRecords;
use Capstan\Events\Contracts\Records;

/**
 * The kinds of outside calendar a feed can pull from.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Sources {

	/**
	 * The sources a feed can use.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan-events/v1 GET /sources
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Source|CoreRecords\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function find( ListQuery $query ): Page;
}
