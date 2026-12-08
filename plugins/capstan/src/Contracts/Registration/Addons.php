<?php
/**
 * Where an addon announces itself.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * Where an addon announces itself.
 *
 * Capstan passes this to the capstan_register_addons action, which it fires once, on plugins_loaded.
 * An addon adds its listener when its plugin file loads. On a site where Capstan is absent the action
 * never fires, so the addon does nothing there.
 */
interface Addons {

	/**
	 * Announces an addon.
	 *
	 * Capstan calls the addon's register() when it has the API version the addon needs. Otherwise the
	 * addon is switched off: register() is never called, and an admin notice says why.
	 *
	 * @param Addon $addon The addon.
	 */
	public function add( Addon $addon ): void;
}
