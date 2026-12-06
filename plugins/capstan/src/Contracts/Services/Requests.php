<?php
/**
 * Service interface: Requests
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
 * The approval queue.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Requests {

	/**
	 * Start a request.
	 *
	 * A capstan.new_org request starts as a draft that the wizard fills. Other types start as pending.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 POST /requests
	 *
	 * @param string               $type    The request type's key.
	 * @param string|null          $org     The org's id, where the request is about one.
	 * @param array<string, mixed> $payload The proposed content.
	 * @return Records\Request
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function create( string $type, ?string $org = null, array $payload = array() ): Records\Request;

	/**
	 * The caller's own requests.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 GET /requests
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Request|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * One request and its status.
	 *
	 * Who: Its author.
	 *
	 * Route: capstan/v1 GET /requests/{id}
	 *
	 * @param string $id The record's id.
	 * @return Records\Request
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function get( string $id ): Records\Request;

	/**
	 * Save a wizard step, including the parts addons add.
	 *
	 * Who: Its author, while it is a draft.
	 *
	 * Route: capstan/v1 PATCH /requests/{id}
	 *
	 * @param string               $id      The record's id.
	 * @param array<string, mixed> $payload The parts of the payload being saved.
	 * @param int                  $version The version the changes started from (rule 7).
	 * @return Records\Request
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update( string $id, array $payload, int $version ): Records\Request;

	/**
	 * Send the draft for approval.
	 *
	 * Who: Its author.
	 *
	 * Route: capstan/v1 POST /requests/{id}/submit
	 *
	 * @param string $id The record's id.
	 * @return Records\Request
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function submit( string $id ): Records\Request;

	/**
	 * Cancel a request.
	 *
	 * Who: Its author.
	 *
	 * Route: capstan/v1 POST /requests/{id}/cancel
	 *
	 * @param string $id The record's id.
	 * @return Records\Request
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function cancel( string $id ): Records\Request;

	/**
	 * Approve a request.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /requests/{id}/approve
	 *
	 * @param string      $id   The record's id.
	 * @param string|null $note Shown to the people affected.
	 * @return Records\Request
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function approve( string $id, ?string $note = null ): Records\Request;

	/**
	 * Reject a request.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /requests/{id}/reject
	 *
	 * @param string      $id   The record's id.
	 * @param string|null $note Shown to the people affected.
	 * @return Records\Request
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function reject( string $id, ?string $note = null ): Records\Request;
}
