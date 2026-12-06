<?php
/**
 * Service interface: Orgs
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
 * Organizations.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Orgs {

	/**
	 * The org's public fields. A member also gets the private ones.
	 *
	 * Who: Anyone.
	 *
	 * Route: capstan/v1 GET /orgs/{id}
	 *
	 * @param string $id The record's id.
	 * @return Records\Organization
	 * @throws Exceptions\NotFound When the record does not exist, or the caller may not know that it does.
	 */
	public function get( string $id ): Records\Organization;

	/**
	 * The caller's own orgs.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 GET /orgs
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Organization|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * Change the org's fields, social accounts and contact email.
	 *
	 * Who: A member who may edit the org. Capability: capstan.org.edit.
	 *
	 * Route: capstan/v1 PATCH /orgs/{id}
	 *
	 * @param string               $id      The record's id.
	 * @param array<string, mixed> $changes Only the fields being changed.
	 * @param int                  $version The version the changes started from (rule 7).
	 * @return Records\Organization
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update( string $id, array $changes, int $version ): Records\Organization;

	/**
	 * Create an org directly.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /orgs
	 *
	 * @param array<string, mixed> $input The fields sent.
	 * @return Records\Organization
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function create( array $input ): Records\Organization;

	/**
	 * Suspend an org.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /orgs/{id}/suspend
	 *
	 * @param string      $id   The record's id.
	 * @param string|null $note Shown to the people affected.
	 * @return Records\Organization
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function suspend( string $id, ?string $note = null ): Records\Organization;

	/**
	 * Archive an org.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /orgs/{id}/archive
	 *
	 * @param string      $id   The record's id.
	 * @param string|null $note Shown to the people affected.
	 * @return Records\Organization
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function archive( string $id, ?string $note = null ): Records\Organization;

	/**
	 * Lift a suspension, or restore an archived or deleted org.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /orgs/{id}/restore
	 *
	 * @param string      $id   The record's id.
	 * @param string|null $note Shown to the people affected.
	 * @return Records\Organization
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function restore( string $id, ?string $note = null ): Records\Organization;

	/**
	 * Delete an org, softly for 30 days.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 DELETE /orgs/{id}
	 *
	 * @param string $id The record's id.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function delete( string $id ): void;
}
