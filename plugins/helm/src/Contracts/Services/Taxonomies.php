<?php
/**
 * Service interface: Taxonomies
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
 * Taxonomies, their terms and proposed terms.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Taxonomies {

	/**
	 * The enabled taxonomies and their terms.
	 *
	 * Who: Anyone.
	 *
	 * Route: helm/v1 GET /taxonomies
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Taxonomy|CoreRecords\Deleted>
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * Propose a term that is not listed.
	 *
	 * Who: A member who may propose terms. Capability: helm.terms.propose.
	 *
	 * Route: helm/v1 POST /taxonomies/{taxonomy}/proposals
	 *
	 * @param string      $taxonomy    The taxonomy's id.
	 * @param string      $listing     The listing's id.
	 * @param string      $name        The term asked for.
	 * @param string|null $parent_term The parent term's id.
	 * @return Records\TermProposal
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function propose_term( string $taxonomy, string $listing, string $name, ?string $parent_term = null ): Records\TermProposal;

	/**
	 * Cancel a proposal.
	 *
	 * Who: Its author.
	 *
	 * Route: helm/v1 DELETE /proposals/{id}
	 *
	 * @param string $id The record's id.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function cancel_proposal( string $id ): void;

	/**
	 * Define a custom taxonomy.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 POST /taxonomies
	 *
	 * @param array<string, mixed> $input The fields sent.
	 * @return Records\Taxonomy
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function create( array $input ): Records\Taxonomy;

	/**
	 * Change a taxonomy, or switch it on or off.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 PATCH /taxonomies/{taxonomy}
	 *
	 * @param string               $taxonomy The taxonomy's id.
	 * @param array<string, mixed> $changes  Only the fields being changed.
	 * @param int                  $version  The version the changes started from (rule 7).
	 * @return Records\Taxonomy
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update( string $taxonomy, array $changes, int $version ): Records\Taxonomy;

	/**
	 * Add a term.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 POST /taxonomies/{taxonomy}/terms
	 *
	 * @param string               $taxonomy The taxonomy's id.
	 * @param array<string, mixed> $input    The fields sent.
	 * @return Records\Term
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function add_term( string $taxonomy, array $input ): Records\Term;

	/**
	 * Change a term.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 PATCH /terms/{id}
	 *
	 * @param string               $id      The record's id.
	 * @param array<string, mixed> $changes Only the fields being changed.
	 * @param int                  $version The version the changes started from (rule 7).
	 * @return Records\Term
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update_term( string $id, array $changes, int $version ): Records\Term;

	/**
	 * Remove a term.
	 *
	 * Who: A site admin.
	 *
	 * Route: helm/v1 DELETE /terms/{id}
	 *
	 * @param string $id The record's id.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function delete_term( string $id ): void;
}
