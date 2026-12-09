<?php
/**
 * Boots Capstan on the current site.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan;

use Capstan\Admin\Notices;
use Capstan\Contracts\Capstan;
use Capstan\Driver\Chooser;
use Capstan\Driver\Driver;
use Capstan\Driver\Guarded;
use Capstan\Registration\AddonList;
use Capstan\Registration\Registrations;
use Capstan\Storage\Tables;
use Capstan\Upgrade\OptionFailureStore;
use Capstan\Upgrade\OptionLock;
use Capstan\Upgrade\OptionVersionStore;
use Capstan\Upgrade\Outcome;
use Capstan\Upgrade\Schema;
use Capstan\Upgrade\Steps;
use Capstan\Upgrade\SystemClock;
use Capstan\Upgrade\Upgrader;

/**
 * Boots Capstan on the current site, and holds what capstan() returns.
 *
 * Everything here is for the site WordPress loaded. On multisite each site boots on its own requests,
 * with its own options and its own table prefix, and nothing switches to another site.
 */
final class Plugin {

	/**
	 * The one instance for this request.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * What Capstan and addons register.
	 *
	 * @var Registrations
	 */
	private Registrations $registry;

	/**
	 * What this request knows about the site's schema. It knows nothing until boot() has run the upgrader.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * The driver, once it is chosen. Only boot() and the guard in front of it are handed it.
	 *
	 * @var Driver|null
	 */
	private ?Driver $driver = null;

	/**
	 * The entry point to the services, once the driver is chosen.
	 *
	 * @var Capstan|null
	 */
	private ?Capstan $capstan = null;

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->registry = new Registrations();
		$this->schema   = new Schema();
	}

	/**
	 * The one instance for this request.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * The entry point to Capstan's services.
	 *
	 * The driver is chosen the first time this is asked for and stays the same for the rest of the
	 * request, so a change to the mode cannot leave half a request on each driver.
	 *
	 * What comes back is the driver behind a guard. However early this is called, each service asks
	 * the guard on every call, and the guard refuses until boot() has found the schema current.
	 */
	public function capstan(): Capstan {
		if ( null === $this->capstan ) {
			$this->capstan = new Guarded( $this->driver(), $this->schema );
		}
		return $this->capstan;
	}

	/**
	 * Brings the site's schema up to date, then lets addons announce themselves. Hooked to plugins_loaded.
	 */
	public function boot(): void {
		global $wpdb;

		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		/*
		 * Upgrade steps run only where the driver keeps Capstan's data in this site's database
		 * (decision 75). Elsewhere there is no step, no lock, no stored version touched and no notice.
		 * The driver is asked, and the data mode is not read here.
		 */
		$upgrade = null;
		if ( $this->driver()->uses_site_database() ) {
			$clock    = new SystemClock();
			$upgrader = new Upgrader(
				Steps::all(),
				new OptionVersionStore(),
				new OptionLock( $clock ),
				new OptionFailureStore(),
				new Tables( $wpdb->prefix ),
				$clock
			);
			$upgrade  = $upgrader->run();
			$this->schema->settle( $upgrade );
			$this->report( $upgrade );
		}

		$addons = new AddonList( CAPSTAN_API_VERSION, $this->registry );

		/**
		 * Fires once, on plugins_loaded, for each addon to announce itself.
		 *
		 * Add the listener when the addon's plugin file loads. Capstan calls the addon's register()
		 * when the addon's name is not taken and Capstan has the API version the addon needs.
		 * Otherwise it switches the addon off with an admin notice. On a site where Capstan is not
		 * active this never fires.
		 *
		 * @param Contracts\Registration\Addons $addons Where to announce the addon, with add().
		 */
		do_action( 'capstan_register_addons', $addons );
		$addons->close();

		add_action( 'admin_notices', array( new Notices( $upgrade, $addons, CAPSTAN_API_VERSION ), 'render' ) );
	}

	/**
	 * The driver for this site, chosen the first time it is asked for.
	 */
	private function driver(): Driver {
		if ( null === $this->driver ) {
			$this->driver = Chooser::choose( $this->registry );
		}
		return $this->driver;
	}

	/**
	 * Tells a developer where an upgrade failed, when WordPress is in debug mode.
	 *
	 * It gives the kind of error and where it was raised, and leaves out the error's message, which
	 * can hold stored data.
	 *
	 * @param Outcome $upgrade What the upgrader did.
	 */
	private function report( Outcome $upgrade ): void {
		if ( Outcome::FAILED !== $upgrade->state || null === $upgrade->error ) {
			return;
		}
		// wp_trigger_error() does nothing unless WP_DEBUG is on.
		wp_trigger_error(
			__METHOD__,
			sprintf(
				'Capstan upgrade %1$s failed: %2$s raised at %3$s line %4$d.',
				null === $upgrade->failure ? '(before any step)' : 'step ' . $upgrade->failure->step,
				get_class( $upgrade->error ),
				$upgrade->error->getFile(),
				$upgrade->error->getLine()
			),
			E_USER_WARNING
		);
	}
}
