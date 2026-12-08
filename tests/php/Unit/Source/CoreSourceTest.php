<?php
/**
 * Rules that hold over every file of the core.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Source;

use Capstan\Tests\Support\Source;
use PHPUnit\Framework\TestCase;

/**
 * Rules from capstan-core.md that no single class can show, so the core's code is read for them.
 * Comments are left out: the rules are about what the code does.
 */
final class CoreSourceTest extends TestCase {

	/**
	 * The files whose code matches a pattern.
	 *
	 * @param string $folder  A folder, relative to the repository's root.
	 * @param string $pattern A regular expression.
	 * @return list<string> Paths relative to the repository's root.
	 */
	private function files_matching( string $folder, string $pattern ): array {
		$found = array();
		foreach ( Source::php_files( $folder ) as $file ) {
			if ( preg_match( $pattern, Source::code( $file ) ) ) {
				$found[] = Source::relative( $file );
			}
		}
		return $found;
	}

	/**
	 * What would name each addon: its folder, plugin name, text domain, namespace, and the functions
	 * and constants its main file defines.
	 *
	 * @return array<string, array{string, string}> Keyed by description: the addon's folder and the name.
	 */
	public static function addon_names(): array {
		$names = array();
		foreach ( Source::addon_folders() as $folder ) {
			$found = array( $folder, str_replace( '-', '_', $folder ) );

			$main = Source::root() . '/plugins/' . $folder . '/' . $folder . '.php';
			if ( is_file( $main ) ) {
				$text = (string) file_get_contents( $main ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Runs without WordPress.
				if ( preg_match_all( '/^\s*\*\s*(?:Plugin Name|Text Domain):\s*(.+?)\s*$/mi', $text, $headers ) ) {
					array_push( $found, ...$headers[1] );
				}
				if ( preg_match_all( "/define\(\s*'([A-Z0-9_]+)'/", $text, $constants ) ) {
					array_push( $found, ...$constants[1] );
				}
				if ( preg_match_all( '/^function\s+([a-z0-9_]+)\s*\(/mi', $text, $functions ) ) {
					array_push( $found, ...$functions[1] );
				}
			}

			$composer = json_decode( (string) file_get_contents( Source::root() . '/composer.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Runs without WordPress.
			foreach ( (array) ( $composer['autoload']['psr-4'] ?? array() ) as $space => $path ) {
				if ( 'plugins/' . $folder . '/src/' === $path ) {
					$found[] = (string) $space;
				}
			}

			foreach ( array_unique( $found ) as $name ) {
				$names[ $folder . ': ' . $name ] = array( $folder, $name );
			}
		}
		return $names;
	}

	/**
	 * Architecture rule 7: core never references an addon.
	 *
	 * @dataProvider addon_names
	 * @param string $folder The addon's folder.
	 * @param string $name   Something that would name it.
	 */
	public function test_the_core_names_no_addon( string $folder, string $name ): void {
		$pattern = '/(?<![a-z0-9])' . preg_quote( $name, '/' ) . '(?![a-z0-9])/i';

		$this->assertSame( array(), $this->files_matching( 'plugins/capstan', $pattern ), 'The core names the addon in ' . $folder . '.' );
	}

	/**
	 * The addon names were found.
	 */
	public function test_the_addon_names_were_found(): void {
		$this->assertNotSame( array(), Source::addon_folders() );
		$this->assertContains( 'Helm\\', array_column( self::addon_names(), 1 ), 'The list of names to look for is empty or wrong, so the test above proves nothing.' );
	}

	/**
	 * Architecture rules: nothing above a service knows where the data lives. Only the driver chooser
	 * reads the mode, in this plugin or any other.
	 */
	public function test_only_the_driver_chooser_reads_the_mode(): void {
		$this->assertSame(
			array( 'plugins/capstan/src/Driver/Chooser.php' ),
			$this->files_matching( 'plugins', '/capstan_data_mode/' )
		);
	}

	/**
	 * Multisite: Capstan never switches site context.
	 */
	public function test_nothing_switches_site(): void {
		$this->assertSame( array(), $this->files_matching( 'plugins/capstan', '/\b(switch_to_blog|restore_current_blog)\s*\(/' ) );
	}

	/**
	 * Multisite: settings are site options, never network options, and tables use the site's own prefix.
	 */
	public function test_nothing_uses_the_networks_options_or_its_table_prefix(): void {
		$network = '/\b(get|add|update|delete)_(site|network)_option\s*\(|\b(get|set|delete)_site_transient\s*\(|->base_prefix\b/';

		$this->assertSame( array(), $this->files_matching( 'plugins/capstan', $network ) );
	}

	/**
	 * Settled on issue 1: a switched-off addon stays active as a plugin. Capstan does not deactivate it.
	 */
	public function test_the_core_deactivates_no_plugin(): void {
		$this->assertSame( array(), $this->files_matching( 'plugins/capstan', '/\bdeactivate_plugins\s*\(/' ) );
	}

	/**
	 * Nothing at run time needs the root vendor/ folder: no plugin names it in its code.
	 */
	public function test_no_plugin_reaches_for_the_vendor_folder(): void {
		$this->assertSame( array(), $this->files_matching( 'plugins', '/vendor[\/\\\\]|[\'"]vendor[\'"]/i' ) );
	}
}
