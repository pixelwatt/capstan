<?php
/**
 * Service interface: Directories
 *
 * @package Helm
 */

declare( strict_types=1 );

namespace Helm\Contracts\Services;

use Capstan\Contracts\ListQuery;
use Capstan\Contracts\Page;
use Capstan\Contracts\Records as CoreRecords;
use Helm\Contracts\Records;

/**
 * The site's directories.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Directories {

	/**
	 * The site's directories.
	 *
	 * Who: Anyone.
	 *
	 * Route: helm/v1 GET /directories
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Directory|CoreRecords\Deleted>
	 */
	public function find( ListQuery $query ): Page;
}
