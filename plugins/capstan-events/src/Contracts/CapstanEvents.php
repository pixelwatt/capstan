<?php
/**
 * The entry point to Capstan Events' services, returned by capstan_events().
 *
 * @package Capstan\Events
 */

declare( strict_types=1 );

namespace Capstan\Events\Contracts;

/**
 * The entry point to Capstan Events' services, returned by capstan_events().
 *
 * A local driver and a remote driver each implement it.
 */
interface CapstanEvents {

	/**
	 * Event records.
	 */
	public function events(): Services\Events;

	/**
	 * The sources a feed can pull from.
	 */
	public function sources(): Services\Sources;

	/**
	 * Event feeds.
	 */
	public function feeds(): Services\Feeds;

	/**
	 * Likely duplicate events.
	 */
	public function duplicates(): Services\Duplicates;

	/**
	 * Site-wide sync and the daily calendar check.
	 */
	public function sync(): Services\Sync;

	/**
	 * The addon's settings.
	 */
	public function settings(): Services\Settings;
}
