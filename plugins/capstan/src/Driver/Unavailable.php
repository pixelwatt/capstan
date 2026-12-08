<?php
/**
 * Stands in where the data mode names a driver that does not exist.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Driver;

/**
 * Stands in where the data mode names a driver that does not exist.
 *
 * The remote driver is not in version 1 (decision 53). On a site whose mode is anything but local,
 * the registry still works, so the site and wp-admin load, and every service refuses. Nothing here
 * falls back to the site's own tables: a site told that its data lives elsewhere must not be served
 * local data, or have data written locally. No upgrade step runs there either (decision 75).
 *
 * It builds no service, and must stay that way.
 */
final class Unavailable extends Base {

	/**
	 * This site's data is not kept in its own database.
	 */
	public function uses_site_database(): bool {
		return false;
	}

	/**
	 * The error for every service.
	 *
	 * @param string $service The service's name, as the entry point's method spells it.
	 */
	protected function refusal( string $service ): NotBuilt {
		return NotBuilt::driver( $service );
	}
}
