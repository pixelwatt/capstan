<?php
/**
 * The local driver.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Driver;

/**
 * The local driver, which answers from the site's own database.
 *
 * It has no service yet. Each brief that builds one overrides that service's method here.
 */
final class Local extends Base {

	/**
	 * The local driver keeps Capstan's data in the site's own database.
	 */
	public function uses_site_database(): bool {
		return true;
	}

	/**
	 * The error for a service the local driver has not built.
	 *
	 * @param string $service The service's name, as the entry point's method spells it.
	 */
	protected function refusal( string $service ): NotBuilt {
		return NotBuilt::service( $service );
	}
}
