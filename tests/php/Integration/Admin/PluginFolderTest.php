<?php
/**
 * Tests for working out an addon's plugin folder, with WordPress's own plugin_basename().
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\Admin;

use Capstan\Admin\PluginFolder;
use Capstan\Tests\Integration\TestCase;

/**
 * Carried from CAP-01 to issue 2, round three: Admin\PluginFolder works out an addon's plugin folder
 * with WordPress's own plugin_basename(), for the notice about a taken name (decision 80). Against
 * a real WordPress it wants a case for an addon in a plugin folder, and one for a plugin installed
 * through a symbolic link.
 *
 * Decision 80: the notice names the second addon's plugin folder. PluginFolder::of() gives null when
 * the class has no file, the file is not under the site's plugins, or it sits among them in no folder.
 */
final class PluginFolderTest extends TestCase {

	/**
	 * What this run wrote, to remove afterwards: plugin folders, links and files.
	 *
	 * @var list<string>
	 */
	private static array $made = array();

	/**
	 * Something unique to this run, for folder and class names.
	 *
	 * @var string
	 */
	private static string $run = '';

	/**
	 * Writes a PHP file that declares a class, and returns the class's name.
	 *
	 * @param string $file  The file.
	 * @param string $short The class's short name.
	 */
	private static function declare_class_in( string $file, string $short ): string {
		$namespace = 'CapstanPluginFolderProbe' . self::$run;
		wp_mkdir_p( dirname( $file ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A fixture of the test's own.
		file_put_contents( $file, "<?php\nnamespace $namespace;\nfinal class $short {}\n" );
		return $namespace . '\\' . $short;
	}

	/**
	 * An instance of the class a file declares, loaded from the path PHP is given.
	 *
	 * @param string $path      The path to load.
	 * @param string $class_name The class.
	 */
	private static function load( string $path, string $class_name ): object {
		if ( ! class_exists( $class_name, false ) ) {
			require_once $path;
		}
		return new $class_name();
	}

	/**
	 * Makes this run's name.
	 */
	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		self::$run = (string) wp_rand( 100000, 999999 );
	}

	/**
	 * Removes what the tests wrote.
	 */
	public static function tear_down_after_class(): void {
		foreach ( array_reverse( self::$made ) as $path ) {
			if ( is_link( $path ) || is_file( $path ) ) {
				wp_delete_file( $path );
			} elseif ( is_dir( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Removing the test's own fixtures.
				exec( 'rm -rf ' . escapeshellarg( $path ) );
			}
		}
		self::$made = array();
		parent::tear_down_after_class();
	}

	/**
	 * An addon whose class sits in its plugin's src folder is in that plugin's folder.
	 */
	public function test_an_addon_in_a_plugin_folder_is_in_that_folder(): void {
		$folder       = 'capstan-probe-' . self::$run;
		self::$made[] = WP_PLUGIN_DIR . '/' . $folder;
		$file         = WP_PLUGIN_DIR . '/' . $folder . '/src/Addon.php';
		$class_name   = self::declare_class_in( $file, 'InFolder' );

		$this->assertSame( $folder, PluginFolder::of( self::load( $file, $class_name ) ) );
	}

	/**
	 * A plugin installed through a symbolic link is named by the link's folder, which is what the
	 * Plugins screen shows, and not by where its files really are.
	 */
	public function test_a_plugin_installed_through_a_symbolic_link_is_in_the_links_folder(): void {
		$real         = get_temp_dir() . 'capstan-linked-real-' . self::$run;
		$folder       = 'capstan-linked-' . self::$run;
		$link         = WP_PLUGIN_DIR . '/' . $folder;
		self::$made[] = $real;
		self::$made[] = $link;
		$class_name   = self::declare_class_in( $real . '/src/Addon.php', 'Linked' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A fixture of the test's own.
		file_put_contents( $real . '/' . $folder . '.php', "<?php\n/* Plugin Name: Linked */\n" );
		$this->assertTrue( symlink( $real, $link ), 'The plugin is installed through a link.' );

		// WordPress does this for each plugin it loads, before including its main file.
		wp_register_plugin_realpath( $link . '/' . $folder . '.php' );
		// PHP resolves the link, so the class is declared from the real path, as it is on a site.
		$addon = self::load( $link . '/src/Addon.php', $class_name );
		$this->assertStringStartsWith( wp_normalize_path( (string) realpath( $real ) ), wp_normalize_path( (string) ( new \ReflectionClass( $addon ) )->getFileName() ) );

		$this->assertSame( $folder, PluginFolder::of( $addon ) );
	}

	/**
	 * The test addon, which WordPress loaded from its plugins folder, is in capstan-test-addon.
	 */
	public function test_a_plugin_wordpress_loaded_is_in_its_folder(): void {
		$this->assertSame( 'capstan-test-addon', PluginFolder::of( new \Capstan\TestAddon\Fixtures\Known() ) );
		$this->assertSame( 'capstan', PluginFolder::of( new \Capstan\Registration\Registrations() ) );
	}

	/**
	 * A class declared outside the site's plugins has no plugin folder.
	 */
	public function test_a_class_outside_the_plugins_has_no_folder(): void {
		$this->assertNull( PluginFolder::of( $this ) );
	}

	/**
	 * A class with no file, such as one of PHP's own, has no plugin folder.
	 */
	public function test_a_class_with_no_file_has_no_folder(): void {
		$this->assertNull( PluginFolder::of( new \stdClass() ) );
	}

	/**
	 * A class in a file that sits among the plugins in no folder has no plugin folder.
	 */
	public function test_a_class_in_a_file_directly_in_the_plugins_has_no_folder(): void {
		$file         = WP_PLUGIN_DIR . '/capstan-loose-' . self::$run . '.php';
		self::$made[] = $file;
		$class_name   = self::declare_class_in( $file, 'Loose' );

		$this->assertNull( PluginFolder::of( self::load( $file, $class_name ) ) );
	}

	/**
	 * A class in a folder whose name only begins like the plugins folder's is not among the plugins.
	 */
	public function test_a_folder_beside_the_plugins_that_shares_their_name_is_not_among_them(): void {
		$beside       = WP_PLUGIN_DIR . '-beside-' . self::$run;
		self::$made[] = $beside;
		$file         = $beside . '/acme/src/Addon.php';
		$class_name   = self::declare_class_in( $file, 'Beside' );

		$this->assertNull( PluginFolder::of( self::load( $file, $class_name ) ) );
	}
}
