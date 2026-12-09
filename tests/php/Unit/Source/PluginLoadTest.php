<?php
/**
 * Loads Capstan's plugin file in a PHP process of its own, with no Composer autoloader.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Source;

use Capstan\Driver\NotBuilt;
use Capstan\Upgrade\SchemaNotCurrent;
use Capstan\Tests\Support\Source;
use PHPUnit\Framework\TestCase;

/**
 * Nothing at run time needs the root vendor/ folder, and capstan() answers as soon as the plugin
 * file has loaded. The mode is read from a site option, and an unset mode means local.
 *
 * The process stands in for WordPress with the two functions a plugin file may call while it loads,
 * add_action() and get_option(). It is not WordPress: what the plugin does on plugins_loaded is for
 * the integration suite.
 */
final class PluginLoadTest extends TestCase {

	/**
	 * Loads the plugin in a new process and reports what happened.
	 *
	 * @param array<string, mixed> $options The site's options, by name.
	 * @return array{entry: string, is_driver: bool, refusal: string, refusal_message: string, missing: list<string>, vendor: list<string>, error: string}
	 */
	private function load( array $options ): array {
		$root   = Source::root();
		$script = <<<'PHP'
<?php
declare( strict_types=1 );
$root    = $argv[1];
$options = json_decode( $argv[2], true );
define( 'ABSPATH', sys_get_temp_dir() . '/' );
function add_action( ...$args ) { return true; }
function get_option( $name, $fallback = false ) {
	global $options;
	return array_key_exists( $name, $options ) ? $options[ $name ] : $fallback;
}
$report = array( 'entry' => '', 'is_driver' => false, 'refusal' => '', 'refusal_message' => '', 'missing' => array(), 'vendor' => array(), 'error' => '' );
try {
	require $root . '/plugins/capstan/capstan.php';
	$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/plugins/capstan/src', FilesystemIterator::SKIP_DOTS ) );
	foreach ( $files as $file ) {
		$name = 'Capstan\\' . str_replace( array( '/', '.php' ), array( '\\', '' ), substr( $file->getPathname(), strlen( $root . '/plugins/capstan/src/' ) ) );
		if ( ! class_exists( $name ) && ! interface_exists( $name ) && ! trait_exists( $name ) && ! enum_exists( $name ) ) {
			$report['missing'][] = $name;
		}
	}
	$report['entry']     = get_class( capstan() );
	$report['is_driver'] = capstan() instanceof Capstan\Driver\Driver;
	try {
		capstan()->orgs();
	} catch ( Throwable $refused ) {
		$report['refusal']         = get_class( $refused );
		$report['refusal_message'] = $refused->getMessage();
	}
} catch ( Throwable $error ) {
	$report['error'] = get_class( $error ) . ': ' . $error->getMessage();
}
foreach ( get_included_files() as $included ) {
	if ( str_starts_with( $included, $root . '/vendor/' ) ) {
		$report['vendor'][] = $included;
	}
}
echo json_encode( $report );
PHP;

		$file = tempnam( sys_get_temp_dir(), 'capstan-load-' );
		$this->assertIsString( $file );
		file_put_contents( $file, $script ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Runs without WordPress.

		$command = implode(
			' ',
			array_map(
				'escapeshellarg',
				array( PHP_BINARY, '-n', '-d', 'display_errors=stderr', $file, $root, (string) json_encode( $options ) ) // phpcs:ignore WordPress.WP.AlternativeFunctions -- Runs without WordPress.
			)
		);
		$output  = shell_exec( $command ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- The plugin must load in a process of its own, away from Composer's autoloader.
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Runs without WordPress.

		$report = json_decode( (string) $output, true );
		$this->assertIsArray( $report, 'The process printed: ' . (string) $output );

		/**
		 * What the process reported.
		 *
		 * @var array{entry: string, is_driver: bool, refusal: string, refusal_message: string, missing: list<string>, vendor: list<string>, error: string} $report
		 */
		return $report;
	}

	/**
	 * The plugin loads every class without the vendor folder.
	 */
	public function test_the_plugin_loads_every_class_without_the_vendor_folder(): void {
		$report = $this->load( array() );

		$this->assertSame( '', $report['error'] );
		$this->assertSame( array(), $report['missing'], 'The plugin\'s own autoloader must find every class.' );
		$this->assertSame( array(), $report['vendor'] );
	}

	/**
	 * An unset mode means local. Before the plugins have loaded, the local driver refuses each service
	 * because the schema is not checked yet (decision 74), which only a driver that keeps its data in
	 * the site's database does.
	 */
	public function test_an_unset_mode_means_local(): void {
		$unset = $this->load( array() );
		$local = $this->load( array( 'capstan_data_mode' => 'local' ) );

		$this->assertSame( '', $unset['error'] );
		$this->assertSame( SchemaNotCurrent::class, $unset['refusal'] );
		$this->assertSame( $local['refusal'], $unset['refusal'] );
	}

	/**
	 * The mode stored for the site chooses the driver. Remote is refused as not built, and never as local.
	 */
	public function test_the_mode_stored_for_the_site_chooses_the_driver(): void {
		$local  = $this->load( array( 'capstan_data_mode' => 'local' ) );
		$remote = $this->load( array( 'capstan_data_mode' => 'remote' ) );

		$this->assertSame( SchemaNotCurrent::class, $local['refusal'] );
		$this->assertSame( NotBuilt::class, $remote['refusal'] );
		$this->assertStringContainsStringIgnoringCase( 'remote', $remote['refusal_message'] );
	}

	/**
	 * Architecture rule 11: what capstan() hands out is the entry point and nothing more, so it says
	 * nothing of where the data lives. It is the same class whatever the mode.
	 */
	public function test_the_entry_point_does_not_expose_the_driver(): void {
		$local  = $this->load( array( 'capstan_data_mode' => 'local' ) );
		$remote = $this->load( array( 'capstan_data_mode' => 'remote' ) );

		$this->assertFalse( $local['is_driver'] );
		$this->assertFalse( $remote['is_driver'] );
		$this->assertSame( $local['entry'], $remote['entry'] );
	}
}
