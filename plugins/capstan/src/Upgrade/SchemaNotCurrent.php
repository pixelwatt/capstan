<?php
/**
 * Raised when a service is asked for while the site's schema is not current.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * Raised when a service is asked for while the site's schema is not the one this copy ships
 * (decision 74).
 *
 * That is so after a failed upgrade step, while another request is upgrading the site, on a site
 * whose data was written by a newer copy of Capstan, and before Capstan has checked the schema,
 * which it does when plugins have loaded.
 *
 * It is not one of the contract's errors yet, so it is not a ContractException and has no error code
 * and no HTTP status. Both are to be decided when errors are mapped to responses. Until then its
 * message is for a developer and is not translated, so that it can be raised before WordPress has
 * loaded any translation.
 */
final class SchemaNotCurrent extends \RuntimeException {

	/**
	 * The refusal for one service.
	 *
	 * @param string $service The service's name, as the entry point's method spells it.
	 */
	public static function service( string $service ): self {
		return new self(
			sprintf(
				'The schema of Capstan\'s data on this site is not current, so Capstan\'s %s service cannot answer. Capstan checks the schema when plugins have loaded, and refuses every service until it has.',
				$service
			)
		);
	}
}
