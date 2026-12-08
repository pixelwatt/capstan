<?php
/**
 * The admin notices for what went wrong while Capstan loaded.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Admin;

use Capstan\Registration\AddonList;
use Capstan\Upgrade\Outcome;

/**
 * The admin notices for what went wrong while Capstan loaded: an upgrade that failed, and each addon
 * that is switched off.
 *
 * They are drawn by WordPress's own wp_admin_notice(), so no class name is written here.
 */
final class Notices {

	/**
	 * Constructor.
	 *
	 * @param Outcome   $upgrade     What the upgrader did on this request.
	 * @param AddonList $addons      The addons that announced themselves.
	 * @param string    $api_version The API version this copy of Capstan has.
	 */
	public function __construct(
		private readonly Outcome $upgrade,
		private readonly AddonList $addons,
		private readonly string $api_version,
	) {
	}

	/**
	 * Prints the notices. Hooked to admin_notices.
	 */
	public function render(): void {
		/*
		 * Both notices are put right by updating or repairing a plugin, so they go to the people who
		 * manage plugins on this site. This shows a message and guards no Capstan data, so it is not
		 * a decision for the one permission check. Settled in issue #1.
		 */
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		foreach ( $this->messages() as $message ) {
			wp_admin_notice( esc_html( $message ), array( 'type' => 'error' ) );
		}
	}

	/**
	 * The text of each notice.
	 *
	 * @return list<string>
	 */
	private function messages(): array {
		$messages = array();

		if ( Outcome::FAILED === $this->upgrade->state ) {
			// What the step raised is never shown: its message can hold stored data.
			if ( null === $this->upgrade->failed_step ) {
				$messages[] = __( 'Capstan could not update its data on this site. The schema version was left where it was, and Capstan will try again the next time the site loads.', 'capstan' );
			} else {
				$messages[] = sprintf(
					/* translators: %d: the number of the upgrade step that failed. */
					__( 'Capstan could not update its data on this site: upgrade step %d failed. The schema version was left where it was, and Capstan will try the step again the next time the site loads.', 'capstan' ),
					$this->upgrade->failed_step
				);
			}
		}

		foreach ( $this->addons->refused() as $addon ) {
			$messages[] = sprintf(
				/* translators: 1: the addon's name. 2: the Capstan API version the addon needs. 3: the Capstan API version this site has. */
				__( 'The addon "%1$s" needs Capstan API version %2$s, and this site has version %3$s. The addon is switched off until Capstan is updated.', 'capstan' ),
				$addon->name(),
				$addon->requires_api(),
				$this->api_version
			);
		}

		return $messages;
	}
}
