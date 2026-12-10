<?php
/**
 * Where the test addon may run.
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

namespace Capstan\TestAddon;

/**
 * Where the test addon may run.
 *
 * It creates callers and records for tests, so it must never run on a live site. It runs only where
 * WordPress reports a local environment. WordPress reports "production" for a site that declares
 * nothing, so a site that says nothing is refused. "staging" is refused because a staging site
 * usually holds a copy of live data, and "development" because WordPress means it for development
 * sites that can be reached from the internet.
 */
final class Environment {

	/**
	 * The one environment type the test addon runs in.
	 */
	private const ALLOWED = 'local';

	/**
	 * Whether the test addon may run on a site of this environment type.
	 *
	 * @param string $type What wp_get_environment_type() reports.
	 */
	public static function allows( string $type ): bool {
		return self::ALLOWED === $type;
	}
}
