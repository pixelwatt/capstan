<?php
/**
 * The one event dispatcher.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts;

/**
 * The one event dispatcher (rule 15).
 *
 * Services emit named events. Notifications, the audit log and activity subscribe to them.
 * The names and what each carries are listed in contract/registry/events.json.
 */
interface Dispatcher {

	/**
	 * Emits one event for the current caller.
	 *
	 * @param string                 $name    A name from the event registry, such as org.approved.
	 * @param Records\Reference|null $subject The record it concerns.
	 * @param string|null            $org     The org's id.
	 * @param array<string, mixed>   $data    What this event adds, as the registry lists it.
	 */
	public function dispatch( string $name, ?Records\Reference $subject = null, ?string $org = null, array $data = array() ): Records\Event;

	/**
	 * Calls a listener each time an event of this name is emitted.
	 *
	 * @param string                        $name     A name from the event registry.
	 * @param callable(Records\Event): void $listener What to call.
	 */
	public function listen( string $name, callable $listener ): void;
}
