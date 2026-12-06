<?php
/**
 * Service interface: Credentials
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
 * API keys held for an org or a draft request. No method returns a key's value.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Credentials {

	/**
	 * Which key slots are filled, and when. Never the keys.
	 *
	 * Who: A member who holds the capability the slot names.
	 *
	 * Route: capstan/v1 GET /orgs/{id}/credentials
	 *
	 * @param string    $org   The org's id.
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\CredentialSlot|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function find_for_org( string $org, ListQuery $query ): Page;

	/**
	 * Set or replace a key.
	 *
	 * Who: A member who holds the capability the slot names.
	 *
	 * Route: capstan/v1 PUT /orgs/{id}/credentials/{slot}
	 *
	 * @param string $org   The org's id.
	 * @param string $slot  The credential slot's key.
	 * @param string $value The key's value. Never logged and never returned.
	 * @return Records\CredentialSlot
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function set_for_org( string $org, string $slot, string $value ): Records\CredentialSlot;

	/**
	 * Remove a key.
	 *
	 * Who: A member who holds the capability the slot names.
	 *
	 * Route: capstan/v1 DELETE /orgs/{id}/credentials/{slot}
	 *
	 * @param string $org  The org's id.
	 * @param string $slot The credential slot's key.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function remove_for_org( string $org, string $slot ): void;

	/**
	 * Which keys the draft holds. Never the keys.
	 *
	 * Who: Its author, while it is a draft.
	 *
	 * Route: capstan/v1 GET /requests/{id}/credentials
	 *
	 * @param string    $request The request's id.
	 * @param ListQuery $query   Paging, syncing and filters.
	 * @return Page<Records\CredentialSlot|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function find_for_request( string $request, ListQuery $query ): Page;

	/**
	 * Set a key that the draft needs.
	 *
	 * It moves to the org on approval and is deleted when the request is cancelled or rejected.
	 *
	 * Who: Its author, while it is a draft.
	 *
	 * Route: capstan/v1 PUT /requests/{id}/credentials/{slot}
	 *
	 * @param string $request The request's id.
	 * @param string $slot    The credential slot's key.
	 * @param string $value   The key's value. Never logged and never returned.
	 * @return Records\CredentialSlot
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function set_for_request( string $request, string $slot, string $value ): Records\CredentialSlot;

	/**
	 * Remove a key from the draft.
	 *
	 * Who: Its author, while it is a draft.
	 *
	 * Route: capstan/v1 DELETE /requests/{id}/credentials/{slot}
	 *
	 * @param string $request The request's id.
	 * @param string $slot    The credential slot's key.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function remove_for_request( string $request, string $slot ): void;
}
