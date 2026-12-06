<?php
/**
 * The entry point to HELM's services, returned by helm().
 *
 * @package Helm
 */

declare( strict_types=1 );

namespace Helm\Contracts;

/**
 * The entry point to HELM's services, returned by helm().
 *
 * A local driver and a remote driver each implement it.
 */
interface Helm {

	/**
	 * The site's directories.
	 */
	public function directories(): Services\Directories;

	/**
	 * Directory listings.
	 */
	public function listings(): Services\Listings;

	/**
	 * Taxonomies, terms and proposed terms.
	 */
	public function taxonomies(): Services\Taxonomies;

	/**
	 * The duplicate check.
	 */
	public function duplicates(): Services\Duplicates;

	/**
	 * Bulk imports.
	 */
	public function imports(): Services\Imports;

	/**
	 * HELM's settings.
	 */
	public function settings(): Services\Settings;
}
