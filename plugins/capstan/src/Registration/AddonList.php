<?php
/**
 * The addons that announced themselves on this request.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Registration;

use Capstan\Contracts\Registration\Addon;
use Capstan\Contracts\Registration\Addons;
use Capstan\Contracts\Registration\Registry;

/**
 * The addons that announced themselves on this request, and the one place their API version is checked.
 *
 * An addon's register() is called from here and nowhere else, and only after the check passes. An
 * addon that fails it is kept, so that the notice can name it, and is never handed the registry.
 */
final class AddonList implements Addons {

	/**
	 * The addons whose register() was called, in the order they announced themselves.
	 *
	 * @var list<Addon>
	 */
	private array $accepted = array();

	/**
	 * The addons that need a newer API version than this site has.
	 *
	 * @var list<Addon>
	 */
	private array $refused = array();

	/**
	 * Whether the action that addons announce themselves on has finished.
	 *
	 * @var bool
	 */
	private bool $closed = false;

	/**
	 * Constructor.
	 *
	 * @param string   $api_version The API version this copy of Capstan has.
	 * @param Registry $registry    What an accepted addon registers with.
	 */
	public function __construct(
		private readonly string $api_version,
		private readonly Registry $registry,
	) {
	}

	/**
	 * Announces an addon.
	 *
	 * @param Addon $addon The addon.
	 * @throws \LogicException When the action that addons announce themselves on has finished.
	 */
	public function add( Addon $addon ): void {
		if ( $this->closed ) {
			throw new \LogicException( 'An addon announces itself while the capstan_register_addons action runs, and that action has finished.' );
		}
		if ( in_array( $addon, $this->accepted, true ) || in_array( $addon, $this->refused, true ) ) {
			return;
		}
		if ( ! $this->has( $addon->requires_api() ) ) {
			$this->refused[] = $addon;
			return;
		}
		$this->accepted[] = $addon;
		$addon->register( $this->registry );
	}

	/**
	 * Stops taking addons. Capstan calls this when the action has finished.
	 *
	 * Without it, an addon that kept this object could register later in the request, after other
	 * code had already read what was registered.
	 */
	public function close(): void {
		$this->closed = true;
	}

	/**
	 * The addons whose register() was called.
	 *
	 * @return list<Addon>
	 */
	public function accepted(): array {
		return $this->accepted;
	}

	/**
	 * The addons that are switched off because they need a newer API version.
	 *
	 * @return list<Addon>
	 */
	public function refused(): array {
		return $this->refused;
	}

	/**
	 * Whether this copy of Capstan has the API version an addon needs.
	 *
	 * A minimum that is not a plain version number cannot be compared, so it is treated as one that
	 * Capstan does not have. version_compare() on its own would rank such a string below every number.
	 *
	 * @param string $needed The lowest API version the addon works with.
	 */
	private function has( string $needed ): bool {
		if ( 1 !== preg_match( '/^\d+(\.\d+)*$/', $needed ) ) {
			return false;
		}
		return version_compare( $needed, $this->api_version, '<=' );
	}
}
