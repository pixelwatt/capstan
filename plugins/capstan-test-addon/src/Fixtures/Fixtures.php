<?php
/**
 * The known set of callers and records.
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

namespace Capstan\TestAddon\Fixtures;

/**
 * The known set of callers and records, as the fixtures that make it.
 */
final class Fixtures {

	/**
	 * Every fixture, in the order they are made. A fixture may use what the ones before it made.
	 *
	 * Each brief adds the callers and records it introduces here. Of the six callers the contract
	 * tests ask for, only the site admin can exist so far: the others need accounts, orgs,
	 * memberships and roles.
	 *
	 * @return list<Fixture>
	 */
	public static function all(): array {
		return array(
			new SiteAdmin(),
		);
	}
}
