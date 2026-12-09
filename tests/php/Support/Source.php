<?php
/**
 * Reads the plugins' source, for the tests that hold a rule over every file.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Support;

/**
 * Reads the plugins' source.
 */
final class Source {

	/**
	 * The repository's root folder.
	 */
	public static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * Every PHP file under a folder of the repository.
	 *
	 * @param string $folder A folder, relative to the repository's root, such as plugins/capstan.
	 * @return list<string> Absolute paths, sorted.
	 */
	public static function php_files( string $folder ): array {
		$files    = array();
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( self::root() . '/' . $folder, \FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iterator as $file ) {
			if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}
		sort( $files );
		return $files;
	}

	/**
	 * A file's code, with every comment and docblock taken out.
	 *
	 * @param string $file An absolute path.
	 */
	public static function code( string $file ): string {
		$code = '';
		foreach ( token_get_all( (string) file_get_contents( $file ) ) as $token ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Runs without WordPress.
			if ( is_array( $token ) ) {
				if ( T_COMMENT === $token[0] || T_DOC_COMMENT === $token[0] ) {
					continue;
				}
				$code .= $token[1];
			} else {
				$code .= $token;
			}
		}
		return $code;
	}

	/**
	 * A path relative to the repository's root.
	 *
	 * @param string $file An absolute path.
	 */
	public static function relative( string $file ): string {
		return substr( $file, strlen( self::root() ) + 1 );
	}

	/**
	 * The folders of the plugins other than Capstan: the addons.
	 *
	 * @return list<string> Folder names under plugins/, such as helm.
	 */
	public static function addon_folders(): array {
		$folders = array();
		foreach ( (array) glob( self::root() . '/plugins/*', GLOB_ONLYDIR ) as $folder ) {
			$name = basename( (string) $folder );
			if ( 'capstan' !== $name ) {
				$folders[] = $name;
			}
		}
		return $folders;
	}
}
