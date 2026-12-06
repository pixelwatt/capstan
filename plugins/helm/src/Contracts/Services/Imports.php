<?php
/**
 * Service interface: Imports
 *
 * @package Helm
 */

declare( strict_types=1 );

namespace Helm\Contracts\Services;

use Capstan\Contracts\Exceptions;
use Helm\Contracts\Records;

/**
 * Bulk imports from a CSV file.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Imports {

	/**
	 * Start a bulk import from a CSV file. It returns the preview.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 POST /imports
	 *
	 * @param string      $file      The path of the uploaded file on this server.
	 * @param string|null $directory The directory's id.
	 * @return Records\Import
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function create( string $file, ?string $directory = null ): Records\Import;

	/**
	 * An import's progress and result.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 GET /imports/{id}
	 *
	 * @param string $id The record's id.
	 * @return Records\Import
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function get( string $id ): Records\Import;

	/**
	 * Run a previewed import.
	 *
	 * Send publish, each match's choice, and what to do with each unknown term.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 POST /imports/{id}/run
	 *
	 * @param string               $id    The record's id.
	 * @param array<string, mixed> $input The fields sent.
	 * @return Records\Import
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function run( string $id, array $input ): Records\Import;
}
