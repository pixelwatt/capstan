<?php
/**
 * Service interface: Members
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
 * An org's members and invitations.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Members {

	/**
	 * The org's members, by name.
	 *
	 * A caller who may manage members also gets each member's email, status and roles, and the open invitations.
	 *
	 * Who: A member.
	 *
	 * Route: capstan/v1 GET /orgs/{id}/members
	 *
	 * @param string    $org   The org's id.
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Membership|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function find( string $org, ListQuery $query ): Page;

	/**
	 * Invite a person by email.
	 *
	 * Raises a capstan.invitation request. The invitation is created and emailed when an admin approves it.
	 *
	 * Who: A member who may manage members. Capability: capstan.members.manage.
	 *
	 * Route: capstan/v1 POST /orgs/{id}/invitations
	 *
	 * @param string $org   The org's id.
	 * @param string $email The email address.
	 * @param string $role  The role's key.
	 * @return Records\Request
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function invite( string $org, string $email, string $role ): Records\Request;

	/**
	 * Withdraw an invitation.
	 *
	 * Who: A member who may manage members. Capability: capstan.members.manage.
	 *
	 * Route: capstan/v1 DELETE /invitations/{id}
	 *
	 * @param string $id The record's id.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function withdraw_invitation( string $id ): void;

	/**
	 * Accept an invitation.
	 *
	 * Who: Signed in, with the invitation's token.
	 *
	 * Route: capstan/v1 POST /invitations/accept
	 *
	 * @param string $token The token from the emailed link.
	 * @return Records\Membership
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function accept_invitation( string $token ): Records\Membership;

	/**
	 * Leave the org.
	 *
	 * Who: A member.
	 *
	 * Route: capstan/v1 DELETE /orgs/{id}/members/me
	 *
	 * @param string $org The org's id.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function leave( string $org ): void;

	/**
	 * Add a member directly.
	 *
	 * Give account for an existing person, or email for a new one.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 POST /orgs/{id}/members
	 *
	 * @param string               $org   The org's id.
	 * @param array<string, mixed> $input The fields sent.
	 * @return Records\Membership
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function add( string $org, array $input ): Records\Membership;

	/**
	 * Change a member's roles, or suspend them.
	 *
	 * Nobody can grant a role that holds a capability they lack.
	 *
	 * Who: A member who may manage members, for roles. A site admin, for status. Capability: capstan.members.manage.
	 *
	 * Route: capstan/v1 PATCH /orgs/{id}/members/{member}
	 *
	 * @param string               $org     The org's id.
	 * @param string               $member  The membership's id.
	 * @param array<string, mixed> $changes Only the fields being changed.
	 * @return Records\Membership
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update( string $org, string $member, array $changes ): Records\Membership;

	/**
	 * Remove a member.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 DELETE /orgs/{id}/members/{member}
	 *
	 * @param string $org    The org's id.
	 * @param string $member The membership's id.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function remove( string $org, string $member ): void;
}
