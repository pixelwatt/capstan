<?php
/**
 * Service interface: Feeds
 *
 * @package Capstan\Events
 */

declare( strict_types=1 );

namespace Capstan\Events\Contracts\Services;

use Capstan\Contracts\Exceptions;
use Capstan\Contracts\ListQuery;
use Capstan\Contracts\Page;
use Capstan\Contracts\Records as CoreRecords;
use Capstan\Events\Contracts\Records;

/**
 * An org's event feeds.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Feeds {

	/**
	 * Their org's feeds and each one's state.
	 *
	 * Who: A member who may manage feeds. Capability: events.feed.manage.
	 *
	 * Route: capstan-events/v1 GET /feeds
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Feed|CoreRecords\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * Add a feed.
	 *
	 * Refused unless its connection test passes. It stays pending until an admin approves it, which raises an events.new_feed request.
	 *
	 * Who: A member who may manage feeds. Capability: events.feed.manage.
	 *
	 * Route: capstan-events/v1 POST /feeds
	 *
	 * @param array<string, mixed> $input The fields sent.
	 * @return Records\Feed
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function create( array $input ): Records\Feed;

	/**
	 * Edit a feed's settings.
	 *
	 * Who: A member who may manage feeds. Capability: events.feed.manage.
	 *
	 * Route: capstan-events/v1 PATCH /feeds/{id}
	 *
	 * @param string               $id      The record's id.
	 * @param array<string, mixed> $changes Only the fields being changed.
	 * @param int                  $version The version the changes started from (rule 7).
	 * @return Records\Feed
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 * @throws Exceptions\Conflict     When someone else changed one of the same fields.
	 */
	public function update( string $id, array $changes, int $version ): Records\Feed;

	/**
	 * Remove a feed.
	 *
	 * For Eventbrite this deletes its events.
	 *
	 * Who: A member who may manage feeds. Capability: events.feed.manage.
	 *
	 * Route: capstan-events/v1 DELETE /feeds/{id}
	 *
	 * @param string $id The record's id.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function delete( string $id ): void;

	/**
	 * Test a feed's settings before it is saved.
	 *
	 * Rate limited. In the wizard, name the draft request so that a key held against it can be used.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan-events/v1 POST /feed-tests
	 *
	 * @param string               $source   The source's key.
	 * @param array<string, mixed> $settings The values for the source's fields.
	 * @param string|null          $org      The org's id, where the request is about one.
	 * @param string|null          $request  A draft request whose held key may be used.
	 * @return Records\FeedTestResult
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function test_settings( string $source, array $settings, ?string $org = null, ?string $request = null ): Records\FeedTestResult;

	/**
	 * Run the connection test.
	 *
	 * Who: A member who may manage feeds. Capability: events.feed.manage.
	 *
	 * Route: capstan-events/v1 POST /feeds/{id}/test
	 *
	 * @param string $id The record's id.
	 * @return Records\FeedTestResult
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function test( string $id ): Records\FeedTestResult;

	/**
	 * Pause a feed.
	 *
	 * Who: A member who may manage feeds. Capability: events.feed.manage.
	 *
	 * Route: capstan-events/v1 POST /feeds/{id}/pause
	 *
	 * @param string      $id   The record's id.
	 * @param string|null $note Shown to the people affected.
	 * @return Records\Feed
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function pause( string $id, ?string $note = null ): Records\Feed;

	/**
	 * Resume a feed the member paused.
	 *
	 * A site admin can resume any pause.
	 *
	 * Who: A member who may manage feeds. Capability: events.feed.manage.
	 *
	 * Route: capstan-events/v1 POST /feeds/{id}/resume
	 *
	 * @param string $id The record's id.
	 * @return Records\Feed
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function resume( string $id ): Records\Feed;

	/**
	 * Ask an admin to resume a feed the admin paused.
	 *
	 * Raises an events.feed_resume request.
	 *
	 * Who: A member who may manage feeds. Capability: events.feed.manage.
	 *
	 * Route: capstan-events/v1 POST /feeds/{id}/resume-requests
	 *
	 * @param string $id The record's id.
	 * @return CoreRecords\Request
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function request_resume( string $id ): CoreRecords\Request;

	/**
	 * Run a manual sync, within the daily limit.
	 *
	 * Who: A member who may manage feeds. Capability: events.feed.manage.
	 *
	 * Route: capstan-events/v1 POST /feeds/{id}/sync
	 *
	 * @param string $id The record's id.
	 * @return Records\Feed
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function sync( string $id ): Records\Feed;

	/**
	 * Activate a feed a member added.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan-events/v1 POST /feeds/{id}/approve
	 *
	 * @param string $id The record's id.
	 * @return Records\Feed
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\NotFound     When the record does not exist, or the caller may not know that it does.
	 */
	public function approve( string $id ): Records\Feed;
}
