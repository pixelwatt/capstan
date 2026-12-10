<?php
/**
 * A stand-in for the WP_CLI class, for a request that loads as WP-CLI does without loading WP-CLI.
 *
 * @package Capstan
 */

declare( strict_types=1 );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- WP-CLI's own name.

/**
 * Records the name of each command added, and does nothing else.
 */
final class WP_CLI {

	/**
	 * Records a command's name, in $GLOBALS['capstan_wp_cli_commands'].
	 *
	 * @param string $name     The command's name.
	 * @param mixed  $command What runs it, which is not run.
	 */
	public static function add_command( string $name, mixed $command ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI's signature.
		$GLOBALS['capstan_wp_cli_commands'][] = $name;
		return true;
	}
}
