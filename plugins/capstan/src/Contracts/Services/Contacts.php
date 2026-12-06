<?php
/**
 * Service interface: Contacts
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
 * Contacts and their activity. Site admins only in v1.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Contacts {

	/**
	 * Contacts.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 GET /contacts
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Contact|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * One contact's record.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 GET /contacts/{id}
	 *
	 * @param string $id The record's id.
	 * @return Records\Contact
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function get( string $id ): Records\Contact;

	/**
	 * A contact's activity timeline, newest first.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 GET /contacts/{id}/activity
	 *
	 * @param string    $id    The record's id.
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\ActivityEntry|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function activity( string $id, ListQuery $query ): Page;

	/**
	 * Set or lift the do not email flag.
	 *
	 * An admin cannot lift a flag the person set.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 PUT /contacts/{id}/do-not-email
	 *
	 * @param string      $id     The record's id.
	 * @param bool        $set    True to set the flag, false to lift it.
	 * @param string|null $reason Why: asked, bounced or complaint.
	 * @return Records\Contact
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function set_do_not_email( string $id, bool $set, ?string $reason = null ): Records\Contact;
}
