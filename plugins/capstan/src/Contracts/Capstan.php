<?php
/**
 * The entry point to Capstan's services.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts;

/**
 * The entry point to Capstan's services, returned by capstan().
 *
 * Addons, dashboard sections and admin screens reach Capstan only through this.
 * A local driver and a remote driver each implement it, and nothing above it knows which one is active.
 */
interface Capstan {

	/**
	 * Discovery, the session and form tokens.
	 */
	public function site(): Services\Site;

	/**
	 * The roles a member can hold.
	 */
	public function roles(): Services\Roles;

	/**
	 * The signed-in person's own account.
	 */
	public function accounts(): Services\Accounts;

	/**
	 * Organizations.
	 */
	public function orgs(): Services\Orgs;

	/**
	 * Locations and their hours.
	 */
	public function locations(): Services\Locations;

	/**
	 * Edit history.
	 */
	public function history(): Services\History;

	/**
	 * API keys.
	 */
	public function credentials(): Services\Credentials;

	/**
	 * Members and invitations.
	 */
	public function members(): Services\Members;

	/**
	 * The approval queue.
	 */
	public function requests(): Services\Requests;

	/**
	 * Notifications.
	 */
	public function notifications(): Services\Notifications;

	/**
	 * Versioned documents.
	 */
	public function documents(): Services\Documents;

	/**
	 * Uploaded images.
	 */
	public function uploads(): Services\Uploads;

	/**
	 * Contacts and their activity.
	 */
	public function contacts(): Services\Contacts;

	/**
	 * The audit log.
	 */
	public function audit(): Services\Audit;

	/**
	 * Email templates.
	 */
	public function templates(): Services\Templates;

	/**
	 * Email preferences and the mail log.
	 */
	public function mail(): Services\Mail;

	/**
	 * The settings that govern rules.
	 */
	public function settings(): Services\Settings;

	/**
	 * The one permission check.
	 */
	public function access(): Access;

	/**
	 * The caller that services act for.
	 */
	public function callers(): Callers;

	/**
	 * The one event dispatcher.
	 */
	public function dispatcher(): Dispatcher;

	/**
	 * Where addons register what they add.
	 */
	public function registry(): Registration\Registry;
}
