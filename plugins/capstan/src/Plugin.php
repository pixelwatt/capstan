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
use Capstan\Registration\AddonList;
use Capstan\Registration\Registrations;
use Capstan\Storage\Tables;
use Capstan\Upgrade\OptionLock;
use Capstan\Upgrade\OptionVersionStore;
use Capstan\Upgrade\Outcome;
use Capstan\Upgrade\Steps;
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
	 */
	public function capstan(): Capstan {
		if ( null === $this->capstan ) {
			$this->capstan = Chooser::choose( $this->registry );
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

		// Choose the driver now, on the site that loaded, if nothing has asked for it yet.
		$this->capstan();

		$upgrader = new Upgrader( Steps::all(), new OptionVersionStore(), new OptionLock(), new Tables( $wpdb->prefix ) );
		$upgrade  = $upgrader->run();
		$this->report( $upgrade );

		$addons = new AddonList( CAPSTAN_API_VERSION, $this->registry );

		/**
		 * Fires once, on plugins_loaded, for each addon to announce itself.
		 *
		 * Add the listener when the addon's plugin file loads. Capstan calls the addon's register()
		 * when it has the API version the addon needs, and otherwise switches the addon off with an
		 * admin notice. On a site where Capstan is not active this never fires.
		 *
		 * @param Contracts\Registration\Addons $addons Where to announce the addon, with add().
		 */
		do_action( 'capstan_register_addons', $addons );
		$addons->close();

		add_action( 'admin_notices', array( new Notices( $upgrade, $addons, CAPSTAN_API_VERSION ), 'render' ) );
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
				'Capstan upgrade step %1$s failed: %2$s raised at %3$s line %4$d.',
				null === $upgrade->failed_step ? '(outside a step)' : (string) $upgrade->failed_step,
				get_class( $upgrade->error ),
				$upgrade->error->getFile(),
				$upgrade->error->getLine()
			),
			E_USER_WARNING
		);
	}
}
