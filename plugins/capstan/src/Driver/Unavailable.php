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
 * local data, or have data written locally.
 *
 * It overrides nothing but the refusal, and must stay that way.
 */
final class Unavailable extends Base {

	/**
	 * The error for every service.
	 *
	 * @param string $service The service's name, as the entry point's method spells it.
	 */
	protected function refusal( string $service ): NotBuilt {
		return NotBuilt::driver( $service );
	}
}
