<?php
/**
 * Service interface: Uploads
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Services;

use Capstan\Contracts\Exceptions;
use Capstan\Contracts\Records;

/**
 * Images, sent first and referred to by id afterwards.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Uploads {

	/**
	 * Send an image.
	 *
	 * Who: A member, for one of their orgs.
	 *
	 * Route: capstan/v1 POST /uploads
	 *
	 * @param string $org  The org's id.
	 * @param string $file The path of the uploaded file on this server.
	 * @return Records\Upload
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function create( string $org, string $file ): Records\Upload;

	/**
	 * Remove an upload that nothing uses.
	 *
	 * Who: A member of the org it belongs to.
	 *
	 * Route: capstan/v1 DELETE /uploads/{id}
	 *
	 * @param string $id The record's id.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function delete( string $id ): void;
}
