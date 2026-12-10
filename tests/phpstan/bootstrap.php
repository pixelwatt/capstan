<?php
/**
 * For PHPStan only: constants that WordPress defines while it loads, and that its stubs do not carry.
 *
 * Each is listed under dynamicConstantNames in phpstan.neon.dist, so PHPStan takes only its type from here.
 *
 * @package Capstan
 */

declare( strict_types=1 );

// The name of the cookie that holds a signed-in session. WordPress adds a hash of the site's address.
define( 'LOGGED_IN_COOKIE', 'wordpress_logged_in_' );
