<?php
/**
 * The admin notices for what went wrong while Capstan loaded.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Admin;

use Capstan\Registration\AddonList;
use Capstan\Registration\Refusal;
use Capstan\Upgrade\Outcome;
use Capstan\Upgrade\Upgrader;

/**
 * The admin notices for what went wrong while Capstan loaded: an upgrade that has not finished, a
 * site whose data is newer than the code, and each addon that is switched off.
 *
 * They appear on WordPress's own screens, such as Plugins, so they are drawn by WordPress's own
 * wp_admin_notice() and no class name is written here (decision 76).
 */
final class Notices {

	/**
	 * Constructor.
	 *
	 * @param Outcome|null $upgrade     What the upgrader found or did on this request, which includes a failure the site
	 *                                  remembers from an earlier one. Null when no upgrade runs on this site, because its
	 *                                  data is not kept in its own database.
	 * @param AddonList    $addons      The addons that announced themselves.
	 * @param string       $api_version The API version this copy of Capstan has.
	 */
	public function __construct(
		private readonly ?Outcome $upgrade,
		private readonly AddonList $addons,
		private readonly string $api_version,
	) {
	}

	/**
	 * Prints the notices. Hooked to admin_notices.
	 */
	public function render(): void {
		/*
		 * Each notice is put right by updating or repairing a plugin, so they go to the people who
		 * manage plugins on this site (decision 77). This shows a message and guards no Capstan data,
		 * so it is not a decision for the one permission check.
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

		$upgrade = $this->upgrade_message();
		if ( null !== $upgrade ) {
			$messages[] = $upgrade;
		}

		foreach ( $this->addons->refusals() as $refusal ) {
			$messages[] = $this->addon_message( $refusal );
		}

		return $messages;
	}

	/**
	 * The notice about the site's schema, or null when there is nothing to say.
	 *
	 * A site that another request is upgrading, with no failure remembered, gets none: nothing is wrong.
	 */
	private function upgrade_message(): ?string {
		if ( null === $this->upgrade ) {
			return null;
		}

		if ( Outcome::AHEAD === $this->upgrade->state ) {
			return __( 'This site\'s Capstan data was written by a newer version of Capstan than the one installed. Update Capstan. Until then, Capstan\'s features are unavailable on this site.', 'capstan' );
		}

		$minutes = intdiv( Upgrader::RETRY_AFTER, MINUTE_IN_SECONDS );

		/*
		 * A failure the site remembers is shown on every request until its step succeeds, whether this
		 * request tried the step, waited, or found another request at work. What the step raised is
		 * never shown: its message can hold stored data.
		 */
		if ( null !== $this->upgrade->failure ) {
			return sprintf(
				/* translators: 1: the number of the upgrade step that did not finish. 2: a number of minutes. */
				_n(
					'Capstan could not update its data on this site: upgrade step %1$d did not finish. Capstan tries again no sooner than %2$d minute after a failed attempt. Until the update succeeds, Capstan\'s features are unavailable on this site.',
					'Capstan could not update its data on this site: upgrade step %1$d did not finish. Capstan tries again no sooner than %2$d minutes after a failed attempt. Until the update succeeds, Capstan\'s features are unavailable on this site.',
					$minutes,
					'capstan'
				),
				$this->upgrade->failure->step,
				$minutes
			);
		}

		if ( Outcome::FAILED === $this->upgrade->state ) {
			// The run failed before it knew which step was next: the stored schema version, or the record of failures, could not be read.
			return __( 'Capstan could not update its data on this site, because it could not read which version the data is at. Until that is put right, Capstan\'s features are unavailable on this site.', 'capstan' );
		}

		return null;
	}

	/**
	 * The notice for one addon that is switched off.
	 *
	 * @param Refusal $refusal The addon, and why it is switched off.
	 */
	private function addon_message( Refusal $refusal ): string {
		$addon = $refusal->addon;

		if ( Refusal::NAME_TAKEN === $refusal->reason ) {
			// The two addons share a name, so the class is all that tells an admin which one this is. An anonymous class's name carries a file path after a null byte, which is left out.
			$class = explode( "\0", get_class( $addon ) )[0];

			return sprintf(
				/* translators: 1: the addon's name. 2: the name of the PHP class that announced it a second time. */
				__( 'A second addon announced the name "%1$s", which another addon already has. Addon names are unique, so the second one, the PHP class %2$s, is switched off.', 'capstan' ),
				$addon->name(),
				$class
			);
		}

		if ( Refusal::UNREADABLE === $refusal->reason ) {
			return sprintf(
				/* translators: 1: the addon's name. 2: the Capstan API version the addon says it needs, as the addon wrote it. */
				__( 'The addon "%1$s" says it needs Capstan API version "%2$s", which cannot be read. The version is a whole number, such as 1. The addon is switched off until its author corrects it.', 'capstan' ),
				$addon->name(),
				$addon->requires_api()
			);
		}

		return sprintf(
			/* translators: 1: the addon's name. 2: the Capstan API version the addon needs. 3: the Capstan API version this site has. */
			__( 'The addon "%1$s" needs Capstan API version %2$s, and this site has version %3$s. The addon is switched off until Capstan is updated.', 'capstan' ),
			$addon->name(),
			$addon->requires_api(),
			$this->api_version
		);
	}
}
