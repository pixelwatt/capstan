<?php
/**
 * An addon whose code sits in a plugin folder of its own, for the tests of the taken-name notice.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Fixtures;

use Capstan\Contracts\Registration\Addon;
use Capstan\Contracts\Registration\Registry;

/**
 * An addon declared in tests/php/Fixtures/plugins/acme-directory/src, as the plugins in this
 * repository keep their classes. With tests/php/Fixtures/plugins standing for the site's plugins, its
 * plugin folder is acme-directory, a name that appears nowhere in its class. The folder that holds the
 * file is src, which an admin would not find on the Plugins screen.
 */
final class AcmeDirectoryAddon implements Addon {

	/**
	 * Constructor.
	 *
	 * @param string $name The addon's name.
	 */
	public function __construct( private readonly string $name ) {
	}

	/**
	 * The addon's name.
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * The addon's own version.
	 */
	public function version(): string {
		return '1.0.0';
	}

	/**
	 * The lowest Capstan API version the addon works with.
	 */
	public function requires_api(): string {
		return '1';
	}

	/**
	 * Registers nothing.
	 *
	 * @param Registry $registry Where to add things.
	 */
	public function register( Registry $registry ): void {
	}
}
