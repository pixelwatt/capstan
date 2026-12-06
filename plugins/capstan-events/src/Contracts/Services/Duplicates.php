<?php
/**
 * Service interface: Duplicates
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
 * Likely duplicate events within one org.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Duplicates {

	/**
	 * Likely duplicates within their org.
	 *
	 * Who: A member who may manage events. Capability: events.event.edit.
	 *
	 * Route: capstan-events/v1 GET /duplicates
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\DuplicatePair|CoreRecords\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * Keep one record, mark the two as different, or reopen the pair.
	 *
	 * Who: A member who may manage events. Capability: events.event.edit.
	 *
	 * Route: capstan-events/v1 POST /duplicates/{id}/resolve
	 *
	 * @param string      $id     The record's id.
	 * @param string      $action One of keep, different and reopen.
	 * @param string|null $keep   With keep: the id of the record to keep.
	 * @return Records\DuplicatePair
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function resolve( string $id, string $action, ?string $keep = null ): Records\DuplicatePair;
}
