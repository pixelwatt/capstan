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
 * The admin notices for what Capstan found while it loaded: an upgrade that failed, an upgrade that
 * another request is running, a site whose data is newer than the code, and each addon that is
 * switched off.
 *
 * They appear on WordPress's own screens, such as Plugins, so they are drawn by WordPress's own
 * wp_admin_notice() and no class name is written here (decision 76).
 */
final class Notices {

	/**
	 * WordPress's notice type for something that went wrong.
	 */
	private const WRONG = 'error';

	/**
	 * WordPress's notice type for something under way, with nothing wrong.
	 */
	private const UNDER_WAY = 'info';

	/**
	 * Constructor.
	 *
	 * @param Outcome|null $upgrade     What the upgrader found or did on this request, which includes a failure the site
	 *                                  remembers from an earlier one, and that another request is upgrading. Null when no
	 *                                  upgrade runs on this site, because its data is not kept in its own database.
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
		foreach ( $this->notices() as $notice ) {
			wp_admin_notice( esc_html( $notice['message'] ), array( 'type' => $notice['type'] ) );
		}
	}

	/**
	 * Each notice: its text, and its type.
	 *
	 * @return list<array{type: 'error'|'info', message: string}>
	 */
	private function notices(): array {
		$notices = array();

		$upgrade = $this->upgrade_notice();
		if ( null !== $upgrade ) {
			$notices[] = $upgrade;
		}

		foreach ( $this->addons->refusals() as $refusal ) {
			$notices[] = array(
				'type'    => self::WRONG,
				'message' => $this->addon_message( $refusal ),
			);
		}

		return $notices;
	}

	/**
	 * The notice about the site's schema, or null when there is nothing to say.
	 *
	 * There is at most one. In each state it describes, Capstan's services refuse (decision 74), and
	 * the notice is what tells an admin why.
	 *
	 * @return array{type: 'error'|'info', message: string}|null
	 */
	private function upgrade_notice(): ?array {
		if ( null === $this->upgrade ) {
			return null;
		}

		$wrong = $this->upgrade_failure_message( $this->upgrade );
		if ( null !== $wrong ) {
			return array(
				'type'    => self::WRONG,
				'message' => $wrong,
			);
		}

		/*
		 * Another request is upgrading the site, and no failure is remembered (decision 79). Nothing
		 * is known to be wrong, so this is not an error notice. It also covers a run that died: until
		 * its lock is found stale, 15 minutes after it was last renewed, nothing else would say why
		 * Capstan's features are off. A remembered failure is shown in its place, by the notice above,
		 * until the step succeeds.
		 */
		if ( Outcome::BUSY === $this->upgrade->state ) {
			return array(
				'type'    => self::UNDER_WAY,
				'message' => __( 'Capstan is updating its data on this site. Until the update finishes, Capstan\'s features are unavailable on this site.', 'capstan' ),
			);
		}

		return null;
	}

	/**
	 * The text for an upgrade that went wrong, or null when none is known to have.
	 *
	 * @param Outcome $upgrade What the upgrader found or did on this request.
	 */
	private function upgrade_failure_message( Outcome $upgrade ): ?string {
		if ( Outcome::AHEAD === $upgrade->state ) {
			return __( 'This site\'s Capstan data was written by a newer version of Capstan than the one installed. Update Capstan. Until then, Capstan\'s features are unavailable on this site.', 'capstan' );
		}

		$minutes = intdiv( Upgrader::RETRY_AFTER, MINUTE_IN_SECONDS );

		/*
		 * A failure the site remembers is shown on every request until its step succeeds, whether this
		 * request tried the step, waited, or found another request at work. What the step raised is
		 * never shown: its message can hold stored data.
		 */
		if ( null !== $upgrade->failure ) {
			return sprintf(
				/* translators: 1: the number of the upgrade step that did not finish. 2: a number of minutes. */
				_n(
					'Capstan could not update its data on this site: upgrade step %1$d did not finish. Capstan tries again no sooner than %2$d minute after a failed attempt. Until the update succeeds, Capstan\'s features are unavailable on this site.',
					'Capstan could not update its data on this site: upgrade step %1$d did not finish. Capstan tries again no sooner than %2$d minutes after a failed attempt. Until the update succeeds, Capstan\'s features are unavailable on this site.',
					$minutes,
					'capstan'
				),
				$upgrade->failure->step,
				$minutes
			);
		}

		if ( Outcome::FAILED === $upgrade->state ) {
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
			// The two addons share a name, so the notice says where the second one is: its plugin folder, which an admin can find on the Plugins screen (decision 80).
			$folder = PluginFolder::of( $addon );
			if ( null !== $folder ) {
				return sprintf(
					/* translators: 1: the addon's name. 2: the name of the plugin folder that holds the addon which announced the name a second time. */
					__( 'A second addon announced the name "%1$s", which another addon already has. Addon names are unique, so the second one, in the plugin folder "%2$s", is switched off.', 'capstan' ),
					$addon->name(),
					$folder
				);
			}

			// The folder could not be worked out, so the class is all that is left to tell the two apart. An anonymous class's name carries a file path after a null byte, which is left out.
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
				__( 'The addon "%1$s" says it needs Capstan API version "%2$s", which cannot be read. The version is a whole number from 1 up, written without leading zeros, such as 1 or 12. The addon is switched off until its author corrects it.', 'capstan' ),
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
