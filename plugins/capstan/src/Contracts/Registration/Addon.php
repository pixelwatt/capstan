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
	 *
	 * Names are unique. A second addon that announces a name already taken is switched off with an
	 * admin notice (decision 71). The name belongs to the first addon that announces it, even when
	 * that addon is itself switched off (decision 80).
	 */
	public function name(): string;

	/**
	 * The addon's own version.
	 */
	public function version(): string;

	/**
	 * The lowest Capstan API version the addon works with: a whole number from 1 up, written in digits
	 * without leading zeros, such as "1" or "12".
	 *
	 * It only ever means a minimum, so an addon that asks for 1 runs on 2. Anything else, such as
	 * "1.0", "01" or "0", cannot be read, and switches the addon off with an admin notice that says
	 * so (decisions 70 and 80).
	 */
	public function requires_api(): string;

	/**
	 * Adds everything the addon contributes.
	 *
	 * @param Registry $registry Where to add it.
	 */
	public function register( Registry $registry ): void;
}
