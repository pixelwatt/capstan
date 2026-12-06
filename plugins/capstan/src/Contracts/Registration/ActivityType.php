<?php
/**
 * Turns an event into a line in a person's activity.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * Turns an event into a line in a person's activity.
 */
final class ActivityType {

	/**
	 * Constructor.
	 *
	 * @param string $key     The type's key.
	 * @param string $event   The event it comes from.
	 * @param string $wording The wording shown for it.
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $event,
		public readonly string $wording,
	) {
	}
}
