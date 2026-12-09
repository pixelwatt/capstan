<?php
/**
 * Names Capstan's tables.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Storage;

/**
 * Names Capstan's tables, so that each one carries the site's own prefix.
 *
 * The prefix is fixed when Capstan boots. A request therefore only ever names the tables of the site
 * it loaded on, even while another plugin has switched WordPress to a different site.
 */
final class Tables {

	/**
	 * Constructor.
	 *
	 * @param string $prefix The site's table prefix, which is $wpdb->prefix. Never $wpdb->base_prefix,
	 *                       which on multisite belongs to the network's first site.
	 */
	public function __construct( private readonly string $prefix ) {
	}

	/**
	 * The full name of one of Capstan's tables.
	 *
	 * @param string $table The table's own name, such as orgs.
	 * @throws \InvalidArgumentException When the name is not lower-case letters, digits and underscores.
	 */
	public function name( string $table ): string {
		/*
		 * A table name cannot be a placeholder's value in every query, so only a safe one is ever built.
		 * The pattern ends in \z and not in $, which would also accept a name that ends in a newline.
		 */
		if ( 1 !== preg_match( '/\A[a-z][a-z0-9_]*\z/', $table ) ) {
			throw new \InvalidArgumentException( 'A table name holds lower-case letters, digits and underscores, and starts with a letter.' );
		}
		return $this->prefix . 'capstan_' . $table;
	}
}
