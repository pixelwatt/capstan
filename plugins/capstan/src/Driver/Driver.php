<?php
/**
 * What Capstan's own boot code may ask of a driver.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Driver;

use Capstan\Contracts\Capstan;

/**
 * What Capstan's own boot code may ask of a driver, beyond the services.
 *
 * This is not part of what capstan() returns. Nothing above a service may know where the data lives,
 * so an addon, a dashboard section or an admin screen never sees this interface.
 */
interface Driver extends Capstan {

	/**
	 * Whether this driver keeps Capstan's data in the site's own database.
	 *
	 * Upgrade steps run, and the schema has to be current, only where it does (decision 75). The
	 * code that decides both asks this, and never reads the data mode.
	 */
	public function uses_site_database(): bool;
}
