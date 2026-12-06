<?php
/**
 * Service interface: Locations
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
 * An org's locations and their hours.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Locations {

	/**
	 * The org's locations with their hours.
	 *
	 * Who: Anyone.
	 *
	 * Route: capstan/v1 GET /orgs/{id}/locations
	 *
	 * @param string    $org   The org's id.
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Location|Records\Deleted>
	 * @throws Exceptions\NotFound When the record does not exist, or the caller may not know that it does.
	 */
	public function find( string $org, ListQuery $query ): Page;

	/**
	 * Add a location.
	 *
	 * Who: A member who may edit the org. Capability: capstan.org.edit.
	 *
	 * Route: capstan/v1 POST /orgs/{id}/locations
	 *
	 * @param string               $org   The org's id.
	 * @param array<string, mixed> $input The fields sent.
	 * @return Records\Location
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function create( string $org, array $input ): Records\Location;

	/**
	 * Change a location.
	 *
	 * Who: A member who may edit the org. Capability: capstan.org.edit.
	 *
	 * Route: capstan/v1 PATCH /locations/{id}
	 *
	 * @param string               $id      The record's id.
	 * @param array<string, mixed> $changes Only the fields being changed.
	 * @param int                  $version The version the changes started from (rule 7).
	 * @return Records\Location
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update( string $id, array $changes, int $version ): Records\Location;

	/**
	 * Remove a location.
	 *
	 * Who: A member who may edit the org. Capability: capstan.org.edit.
	 *
	 * Route: capstan/v1 DELETE /locations/{id}
	 *
	 * @param string $id The record's id.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function delete( string $id ): void;
}
