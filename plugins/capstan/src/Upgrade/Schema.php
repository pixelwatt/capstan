<?php
/**
 * What this request knows about the site's schema.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * What this request knows about the site's schema: nothing yet, or what the upgrader found.
 *
 * The function capstan() answers as soon as Capstan's plugin file has loaded, which is before the
 * upgrader has run. The services are therefore not opened once, when the driver is chosen. Each call
 * asks here, and until the upgrader has reported that the schema is current, the answer is no.
 */
final class Schema {

	/**
	 * What the upgrader found, once it has run on this request.
	 *
	 * @var Outcome|null
	 */
	private ?Outcome $outcome = null;

	/**
	 * Records what the upgrader found. It is recorded once, so nothing reopens or closes the
	 * services part of the way through a request.
	 *
	 * @param Outcome $outcome What the upgrader found or did.
	 * @throws \LogicException When it was already recorded.
	 */
	public function settle( Outcome $outcome ): void {
		if ( null !== $this->outcome ) {
			throw new \LogicException( 'The state of the schema is recorded once on each request.' );
		}
		$this->outcome = $outcome;
	}

	/**
	 * Whether the upgrader has run on this request and found, or left, the schema at the version
	 * this copy ships.
	 */
	public function is_current(): bool {
		return null !== $this->outcome && $this->outcome->is_current();
	}
}
