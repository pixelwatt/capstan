<?php
/**
 * Service interface: Documents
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
 * Versioned documents and who accepted them.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Documents {

	/**
	 * The documents this person has accepted.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 GET /me/acceptances
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Acceptance|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function my_acceptances( ListQuery $query ): Page;

	/**
	 * The current published version of each document.
	 *
	 * Who: Anyone.
	 *
	 * Route: capstan/v1 GET /documents
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Document|Records\Deleted>
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * One document's current version.
	 *
	 * Who: Anyone.
	 *
	 * Route: capstan/v1 GET /documents/{key}
	 *
	 * @param string $key The key.
	 * @return Records\Document
	 * @throws Exceptions\NotFound When the record does not exist, or the caller may not know that it does.
	 */
	public function get( string $key ): Records\Document;

	/**
	 * Accept the current version.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 POST /documents/{key}/acceptances
	 *
	 * @param string      $key     The key.
	 * @param string      $context Where the acceptance happens, such as signup.
	 * @param string|null $org     The org's id, where the request is about one.
	 * @return Records\Acceptance
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function accept( string $key, string $context, ?string $org = null ): Records\Acceptance;

	/**
	 * Publish a new version of a document.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /documents/{key}/versions
	 *
	 * @param string               $key   The key.
	 * @param array<string, mixed> $input The fields sent.
	 * @return Records\Document
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function publish( string $key, array $input ): Records\Document;
}
