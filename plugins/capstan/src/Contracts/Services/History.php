<?php
/**
 * Service interface: History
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
 * Edit history, and reverting a change.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface History {

	/**
	 * The org's edit history.
	 *
	 * Who: A member who may edit the org. Capability: capstan.org.edit.
	 *
	 * Route: capstan/v1 GET /orgs/{id}/history
	 *
	 * @param string    $org   The org's id.
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\HistoryEntry|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function find_for_org( string $org, ListQuery $query ): Page;

	/**
	 * Restore the version before a change.
	 *
	 * Answers with the new entry that records the revert.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /history/{id}/revert
	 *
	 * @param string $id The record's id.
	 * @return Records\HistoryEntry
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function revert( string $id ): Records\HistoryEntry;
}
