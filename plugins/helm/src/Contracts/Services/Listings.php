<?php
/**
 * Service interface: Listings
 *
 * @package Helm
 */

declare( strict_types=1 );

namespace Helm\Contracts\Services;

use Capstan\Contracts\Exceptions;
use Capstan\Contracts\ListQuery;
use Capstan\Contracts\Page;
use Capstan\Contracts\Records as CoreRecords;
use Helm\Contracts\Records;

/**
 * Directory listings.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Listings {

	/**
	 * Published listings, with filters, a search term and a count for each filter option.
	 *
	 * Alphabetical by org name. During a search, names that match come ahead of matches in the short description.
	 *
	 * Who: Anyone.
	 *
	 * Route: helm/v1 GET /listings
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Listing|CoreRecords\Deleted>
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * One listing. It names its org and its directory.
	 *
	 * Who: Anyone.
	 *
	 * Route: helm/v1 GET /listings/{id}
	 *
	 * @param string $id The record's id.
	 * @return Records\Listing
	 * @throws Exceptions\NotFound When the record does not exist, or the caller may not know that it does.
	 */
	public function get( string $id ): Records\Listing;

	/**
	 * Change their org's listing.
	 *
	 * Who: A member who may edit listings. Capability: helm.listing.edit.
	 *
	 * Route: helm/v1 PATCH /listings/{id}
	 *
	 * @param string               $id      The record's id.
	 * @param array<string, mixed> $changes Only the fields being changed.
	 * @param int                  $version The version the changes started from (rule 7).
	 * @return Records\Listing
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update( string $id, array $changes, int $version ): Records\Listing;

	/**
	 * The listing's edit history.
	 *
	 * Who: A member who may edit listings. Capability: helm.listing.edit.
	 *
	 * Route: helm/v1 GET /listings/{id}/history
	 *
	 * @param string    $id    The record's id.
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<CoreRecords\HistoryEntry|CoreRecords\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function history( string $id, ListQuery $query ): Page;

	/**
	 * Report a problem with a listing.
	 *
	 * Raises or joins a helm.listing_report request. The caller is told only that it was received.
	 *
	 * Who: Anyone, with a form token and the captcha.
	 *
	 * Route: helm/v1 POST /listings/{id}/reports
	 *
	 * @param string               $id    The record's id.
	 * @param array<string, mixed> $input The fields sent.
	 * @return array<string, mixed>
	 * @throws Exceptions\NotFound When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid  When a field is rejected.
	 */
	public function report( string $id, array $input ): array;

	/**
	 * Create a listing for an org.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 POST /listings
	 *
	 * @param array<string, mixed> $input The fields sent.
	 * @return Records\Listing
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function create( array $input ): Records\Listing;

	/**
	 * Hide a listing.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 POST /listings/{id}/suspend
	 *
	 * @param string      $id   The record's id.
	 * @param string|null $note Shown to the people affected.
	 * @return Records\Listing
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function suspend( string $id, ?string $note = null ): Records\Listing;

	/**
	 * Bring a suspended listing back.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 POST /listings/{id}/restore
	 *
	 * @param string      $id   The record's id.
	 * @param string|null $note Shown to the people affected.
	 * @return Records\Listing
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function restore( string $id, ?string $note = null ): Records\Listing;
}
