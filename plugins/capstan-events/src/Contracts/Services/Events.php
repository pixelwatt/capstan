<?php
/**
 * Service interface: Events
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
 * Event records.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Events {

	/**
	 * Published events, by org, series and date range.
	 *
	 * Who: Anyone.
	 *
	 * Route: capstan-events/v1 GET /events
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Event|CoreRecords\Deleted>
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * One event.
	 *
	 * Who: Anyone.
	 *
	 * Route: capstan-events/v1 GET /events/{id}
	 *
	 * @param string $id The record's id.
	 * @return Records\Event
	 * @throws Exceptions\NotFound When the record does not exist, or the caller may not know that it does.
	 */
	public function get( string $id ): Records\Event;

	/**
	 * Create an event for their org.
	 *
	 * Who: A member who may manage events. Capability: events.event.edit.
	 *
	 * Route: capstan-events/v1 POST /events
	 *
	 * @param array<string, mixed> $input The fields sent.
	 * @return Records\Event
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function create( array $input ): Records\Event;

	/**
	 * Edit an event.
	 *
	 * On a pulled event, each edited field is marked as overridden.
	 *
	 * Who: A member who may manage events. Capability: events.event.edit.
	 *
	 * Route: capstan-events/v1 PATCH /events/{id}
	 *
	 * @param string               $id      The record's id.
	 * @param array<string, mixed> $changes Only the fields being changed.
	 * @param int                  $version The version the changes started from (rule 7).
	 * @return Records\Event
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update( string $id, array $changes, int $version ): Records\Event;

	/**
	 * Mark an event as cancelled.
	 *
	 * Who: A member who may manage events. Capability: events.event.edit.
	 *
	 * Route: capstan-events/v1 POST /events/{id}/cancel
	 *
	 * @param string $id The record's id.
	 * @return Records\Event
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function cancel( string $id ): Records\Event;

	/**
	 * Remove an event their org created.
	 *
	 * Who: A member who may manage events. Capability: events.event.edit.
	 *
	 * Route: capstan-events/v1 DELETE /events/{id}
	 *
	 * @param string $id The record's id.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function delete( string $id ): void;
}
