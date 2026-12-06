<?php
/**
 * A kind of notification.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * A kind of notification.
 */
final class NotificationType {

	/**
	 * Constructor.
	 *
	 * @param string               $key         The type's key.
	 * @param string               $label       The type's name, for the preferences screen.
	 * @param string               $event       The event that triggers it.
	 * @param 'required'|'service' $email_class A required type cannot be turned off.
	 * @param 'immediate'|'queued' $stream      Whether mail sends at once or through the queue.
	 * @param string[]             $channels    The channels it uses by default.
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $label,
		public readonly string $event,
		public readonly string $email_class,
		public readonly string $stream = 'queued',
		public readonly array $channels = array( 'inbox', 'email' ),
	) {
	}
}
