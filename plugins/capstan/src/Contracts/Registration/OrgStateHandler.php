<?php
/**
 * What an addon does when an org's state changes.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * What an addon does with its content when an org's state changes.
 *
 * Capstan calls one method for each change, and every addon follows the same rule for each state.
 */
interface OrgStateHandler {

	/**
	 * The org was suspended: unpublish its content and pause its work. Keys are kept.
	 *
	 * @param string $org The org's id.
	 */
	public function suspended( string $org ): void;

	/**
	 * The org was archived: unpublish its content and stop its work.
	 *
	 * @param string $org The org's id.
	 */
	public function archived( string $org ): void;

	/**
	 * The org was restored: return its content to the state it had.
	 *
	 * @param string $org The org's id.
	 */
	public function restored( string $org ): void;

	/**
	 * The org was deleted, softly: hide its content for 30 days.
	 *
	 * @param string $org The org's id.
	 */
	public function deleted( string $org ): void;

	/**
	 * The org is being removed for good: remove everything the addon holds for it.
	 *
	 * @param string $org The org's id.
	 */
	public function purged( string $org ): void;
}
