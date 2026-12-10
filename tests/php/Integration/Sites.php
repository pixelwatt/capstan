<?php
/**
 * The sites of the network the multisite run installs.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration;

/**
 * The sites of the network the multisite run installs.
 *
 * The suite runs once on a single site and once on multisite. The multisite run adds a second site
 * before the first test, and it stays for the whole run, so that a test can show what one site
 * keeps from the other.
 */
final class Sites {

	/**
	 * The path of the second site, below the network's address.
	 */
	public const SECOND_PATH = '/second/';

	/**
	 * The second site's id, once it exists.
	 *
	 * @var int|null
	 */
	private static ?int $second = null;

	/**
	 * Adds the second site. The bootstrap calls this once, on multisite, after WordPress has loaded.
	 *
	 * @throws \RuntimeException When WordPress could not make the site.
	 */
	public static function add_second(): void {
		if ( null !== self::$second ) {
			return;
		}

		/*
		 * wpmu_create_blog() turns wp_installing() on and never turns it off. Left on, the whole run
		 * would be an install in progress, in which get_option() reads past the options cache, and a
		 * rule about a warm cache could not fail. So it is put back as it was.
		 */
		$installing = wp_installing();
		$site       = wpmu_create_blog( WP_TESTS_DOMAIN, self::SECOND_PATH, 'Second site', 1 );
		wp_installing( $installing );
		if ( is_wp_error( $site ) ) {
			throw new \RuntimeException( 'The second site could not be made: ' . $site->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Read on a terminal.
		}
		self::$second = $site;
	}

	/**
	 * The id of the site the suite boots on. It is the network's first site on multisite.
	 */
	public static function first(): int {
		return get_main_site_id();
	}

	/**
	 * The id of the second site, or null on a single site.
	 */
	public static function second(): ?int {
		return self::$second;
	}
}
