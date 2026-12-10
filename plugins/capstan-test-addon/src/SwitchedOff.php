<?php
/**
 * The notice on a site where the test addon is switched off.
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

namespace Capstan\TestAddon;

/**
 * The notice on a site where the test addon is switched off.
 *
 * Switched off means what it means for any addon: the plugin stays active and does nothing. This
 * notice is the only thing it adds to such a site.
 */
final class SwitchedOff {

	/**
	 * Prints the notice. Hooked to admin_notices.
	 */
	public static function render(): void {
		// The notice is put right by deleting a plugin, so it goes to the people who manage plugins on this site.
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		wp_admin_notice(
			esc_html__( 'Capstan Test Addon does nothing on this site, because the site does not report a local environment. The plugin is for tests only. Delete it.', 'capstan-test-addon' ),
			array( 'type' => 'warning' )
		);
	}
}
