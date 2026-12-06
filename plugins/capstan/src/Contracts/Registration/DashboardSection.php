<?php
/**
 * A section of the dashboard.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * A section of the organization or personal dashboard.
 *
 * A section appears only when the person holds its capability for the current org.
 */
interface DashboardSection {

	/**
	 * The section's key, which is also the last part of its address.
	 */
	public function key(): string;

	/**
	 * The section's name, for the sidebar.
	 */
	public function label(): string;

	/**
	 * Whether it belongs to an org or to the person.
	 *
	 * @return 'org'|'personal'
	 */
	public function context(): string;

	/**
	 * The capability a person needs to see it, or null when every member may.
	 */
	public function capability(): ?string;

	/**
	 * The handle of the script that draws the section. It reads and writes through REST only.
	 */
	public function script_handle(): string;
}
