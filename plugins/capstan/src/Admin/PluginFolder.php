<?php
/**
 * Works out which plugin folder an object's class was loaded from.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Admin;

/**
 * Works out which plugin folder an object's class was loaded from.
 *
 * Two addons that announce one name cannot be told apart by that name, and an addon has no other
 * field an admin would know. The folder its code sits in is what the admin can find on the Plugins
 * screen (decision 80). Capstan is told nothing about the addon for this: it asks PHP which file
 * declares the object's class, and asks WordPress where that file is among the plugins.
 */
final class PluginFolder {

	/**
	 * The folder, under the site's plugins, that holds the file which declares the object's class.
	 *
	 * @param object $thing The object, such as an addon.
	 * @return string|null The folder's name. Null when it cannot be worked out: the class has no file,
	 *                     the file is not under the site's plugins, or it sits among them in no folder.
	 */
	public static function of( object $thing ): ?string {
		$file = ( new \ReflectionObject( $thing ) )->getFileName();
		if ( false === $file || '' === $file ) {
			return null;
		}

		/*
		 * plugin_basename() gives the path below the plugins folder, and knows a plugin that is
		 * installed through a symbolic link. A file that is not among the plugins comes back as its
		 * whole path, with only the slashes at its ends removed, so that is how one is recognised.
		 */
		$below = plugin_basename( $file );
		if ( trim( wp_normalize_path( $file ), '/' ) === $below ) {
			return null;
		}

		$folder = strstr( $below, '/', true );
		if ( false === $folder || '' === $folder ) {
			// A plugin that is one file, with no folder of its own.
			return null;
		}
		return $folder;
	}
}
