<?php
/**
 * Service interface: Templates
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
 * Email templates and the global layout.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Templates {

	/**
	 * Every message template and the layout.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 GET /templates
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\EmailTemplate|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * One template.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 GET /templates/{key}
	 *
	 * @param string $key The key.
	 * @return Records\EmailTemplate
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function get( string $key ): Records\EmailTemplate;

	/**
	 * Save a template.
	 *
	 * Refused when a required variable is missing.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 PUT /templates/{key}
	 *
	 * @param string               $key     The key.
	 * @param array<string, mixed> $input   The fields sent.
	 * @param int                  $version The version the changes started from (rule 7).
	 * @return Records\EmailTemplate
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function save( string $key, array $input, int $version ): Records\EmailTemplate;

	/**
	 * Return a template to its default.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /templates/{key}/reset
	 *
	 * @param string $key The key.
	 * @return Records\EmailTemplate
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function reset( string $key ): Records\EmailTemplate;

	/**
	 * Show a template with sample values.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /templates/{key}/preview
	 *
	 * @param string               $key   The key.
	 * @param array<string, mixed> $draft An unsaved subject and body, to use in place of the saved ones.
	 * @return array<string, mixed>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function preview( string $key, array $draft = array() ): array;

	/**
	 * Send the template, with sample values, to the caller.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /templates/{key}/send-test
	 *
	 * @param string               $key   The key.
	 * @param array<string, mixed> $draft An unsaved subject and body, to use in place of the saved ones.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function send_test( string $key, array $draft = array() ): void;
}
