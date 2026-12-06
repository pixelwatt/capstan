<?php
/**
 * What every addon implements.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * What every addon implements.
 *
 * Capstan never refers to an addon. An addon hands itself to Capstan, and Capstan calls register() once the API versions agree.
 */
interface Addon {

	/**
	 * The addon's name, as capabilities, events and request types prefix it: helm or events.
	 */
	public function name(): string;

	/**
	 * The addon's own version.
	 */
	public function version(): string;

	/**
	 * The lowest Capstan API version the addon works with.
	 */
	public function requires_api(): string;

	/**
	 * Adds everything the addon contributes.
	 *
	 * @param Registry $registry Where to add it.
	 */
	public function register( Registry $registry ): void;
}
