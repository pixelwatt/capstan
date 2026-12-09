<?php
/**
 * Raised when a service that is not built yet is asked for.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Driver;

/**
 * Raised when a service that is not built yet is asked for.
 *
 * It is not one of the contract's errors, so it is not a ContractException and adds no error code:
 * a caller that reaches it has found unfinished code, not a refusal. Its message is for a developer
 * and is not translated, so that it can be raised before WordPress has loaded any translation.
 */
final class NotBuilt extends \LogicException {

	/**
	 * A service the local driver does not have yet.
	 *
	 * @param string $service The service's name, as the entry point's method spells it.
	 */
	public static function service( string $service ): self {
		return new self( sprintf( 'Capstan\'s %s service is not built yet.', $service ) );
	}

	/**
	 * A service asked for on a site whose data mode has no driver.
	 *
	 * The stored mode is left out of the message, because it can hold anything.
	 *
	 * @param string $service The service's name, as the entry point's method spells it.
	 */
	public static function driver( string $service ): self {
		return new self( sprintf( 'This site\'s data mode is not "local", and the remote driver is not built yet, so Capstan\'s %s service cannot answer.', $service ) );
	}
}
