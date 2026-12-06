<?php
/**
 * Service interface: Notifications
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
 * A person's notifications and how they arrive.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Notifications {

	/**
	 * Which notification types arrive on which channel.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 GET /me/notification-preferences
	 *
	 * @return Records\NotificationPreferences
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function preferences(): Records\NotificationPreferences;

	/**
	 * Save the notification preferences.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 PUT /me/notification-preferences
	 *
	 * @param array<string, mixed> $input The fields sent.
	 * @return Records\NotificationPreferences
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function save_preferences( array $input ): Records\NotificationPreferences;

	/**
	 * The caller's notifications.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 GET /notifications
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\Notification|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function find( ListQuery $query ): Page;

	/**
	 * Mark one, several or all as read.
	 *
	 * Who: Signed in.
	 *
	 * Route: capstan/v1 POST /notifications/read
	 *
	 * @param string[] $ids The ids to mark.
	 * @param bool     $all Whether to apply it to everything.
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function mark_read( array $ids = array(), bool $all = false ): void;
}
