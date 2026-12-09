<?php
/**
 * Chooses the driver from the data mode.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Driver;

use Capstan\Contracts\Registration\Registry;

/**
 * Chooses the driver from the data mode.
 *
 * This is the only code that reads the mode. Nothing above a service may know whether the data lives
 * in WordPress or in the hosted system, so the option's name is private to this class. Capstan's own
 * boot code, which has to know whether upgrade steps run on this site, asks the driver it was given.
 */
final class Chooser {

	/**
	 * The option that holds the data mode: local or remote.
	 */
	private const OPTION = 'capstan_data_mode';

	/**
	 * The mode that is served from the site's own database, and the one a site has before it chooses.
	 */
	private const LOCAL = 'local';

	/**
	 * The driver for this site.
	 *
	 * @param Registry $registry Where addons register what they add.
	 */
	public static function choose( Registry $registry ): Driver {
		/*
		 * The mode is set for each site, so it is read with get_option(). On multisite,
		 * get_site_option() would read the network's value.
		 */
		return self::for_mode( get_option( self::OPTION, self::LOCAL ), $registry );
	}

	/**
	 * The driver for a mode.
	 *
	 * Only the exact string "local" gets the local driver. Every other value, of any type, gets the
	 * stand-in that refuses each service, so a mode this code does not know is never served as local.
	 *
	 * @param mixed    $mode     The mode, as the option holds it.
	 * @param Registry $registry Where addons register what they add.
	 */
	public static function for_mode( mixed $mode, Registry $registry ): Driver {
		if ( self::LOCAL === $mode ) {
			return new Local( $registry );
		}
		return new Unavailable( $registry );
	}
}
