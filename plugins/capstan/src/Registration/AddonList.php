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
 * The addons that announced themselves on this request, and the one place they are checked.
 *
 * An addon's register() is called from here and nowhere else, and only after every check passes. An
 * addon that fails one is kept with the reason, so that the notice can name it, and is never handed
 * the registry.
 *
 * The checks, in this order:
 *
 * 1. Its name is not taken. A name belongs to the first addon that announces it, whether or not that
 *    addon was accepted (decisions 71 and 80).
 * 2. The API version it says it needs is a whole number from 1 up, written without leading zeros
 *    (decisions 70 and 80).
 * 3. That number is no higher than the API version this copy of Capstan has. The version only ever
 *    means a minimum, so an addon that asks for 1 runs on 2.
 */
final class AddonList implements Addons {

	/**
	 * The API version this copy of Capstan has.
	 *
	 * @var int
	 */
	private int $api_version;

	/**
	 * Every addon that announced itself, accepted or not, in order.
	 *
	 * @var list<Addon>
	 */
	private array $announced = array();

	/**
	 * The addons whose register() was called, in the order they announced themselves.
	 *
	 * @var list<Addon>
	 */
	private array $accepted = array();

	/**
	 * The addons that are switched off, each with the reason, in the order they announced themselves.
	 *
	 * @var list<Refusal>
	 */
	private array $refusals = array();

	/**
	 * Whether the action that addons announce themselves on has finished.
	 *
	 * @var bool
	 */
	private bool $closed = false;

	/**
	 * Constructor.
	 *
	 * @param string   $api_version The API version this copy of Capstan has: a whole number from 1 up, written in digits with no leading zero.
	 * @param Registry $registry    What an accepted addon registers with.
	 * @throws \InvalidArgumentException When Capstan's own API version is not written that way.
	 */
	public function __construct(
		string $api_version,
		private readonly Registry $registry,
	) {
		$number = self::version_number( $api_version );
		if ( null === $number ) {
			throw new \InvalidArgumentException( 'Capstan\'s API version is a whole number from 1 up, written without leading zeros.' );
		}
		$this->api_version = $number;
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
		if ( in_array( $addon, $this->announced, true ) ) {
			return;
		}

		$reason = $this->reason_to_refuse( $addon );

		$this->announced[] = $addon;
		if ( null !== $reason ) {
			$this->refusals[] = new Refusal( $addon, $reason );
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
	 * The addons that are switched off, for any reason, in the order they announced themselves.
	 *
	 * @return list<Addon>
	 */
	public function refused(): array {
		$addons = array();
		foreach ( $this->refusals as $refusal ) {
			$addons[] = $refusal->addon;
		}
		return $addons;
	}

	/**
	 * The addons that are switched off, each with the reason, in the order they announced themselves.
	 *
	 * @return list<Refusal>
	 */
	public function refusals(): array {
		return $this->refusals;
	}

	/**
	 * Why an addon is switched off, or null when it is accepted.
	 *
	 * @param Addon $addon An addon that has not announced itself before.
	 * @return 'needs_newer'|'unreadable'|'name_taken'|null
	 */
	private function reason_to_refuse( Addon $addon ): ?string {
		$name = $addon->name();
		foreach ( $this->announced as $earlier ) {
			if ( $earlier->name() === $name ) {
				return Refusal::NAME_TAKEN;
			}
		}

		$needed = self::version_number( $addon->requires_api() );
		if ( null === $needed ) {
			return Refusal::UNREADABLE;
		}
		if ( $needed > $this->api_version ) {
			return Refusal::NEEDS_NEWER;
		}
		return null;
	}

	/**
	 * Reads an API version, which is a whole number from 1 up, written in digits with no leading
	 * zero and nothing else (decisions 70 and 80).
	 *
	 * So "1", "10" and "12" are read, and "0", "01", "1.0", "v1", " 1", "abc" and an empty string are
	 * not. Each version therefore has one written form, and no two declarations that differ mean the
	 * same version. PHP's version_compare() is not used: it ranks 1.0 above 1, and ranks a word
	 * below every number.
	 *
	 * @param string $version The version as it was declared.
	 * @return int|null Null when it cannot be read.
	 */
	private static function version_number( string $version ): ?int {
		if ( 1 !== preg_match( '/\A[1-9][0-9]*\z/', $version ) ) {
			return null;
		}
		// A number too long for an integer becomes the largest one, which is still above any version Capstan has.
		return (int) $version;
	}
}
