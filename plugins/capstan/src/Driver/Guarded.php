<?php
/**
 * What capstan() returns: the driver, behind the check that the site's schema is current.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Driver;

use Capstan\Contracts\Access;
use Capstan\Contracts\Callers;
use Capstan\Contracts\Capstan;
use Capstan\Contracts\Dispatcher;
use Capstan\Contracts\Registration\Registry;
use Capstan\Contracts\Services;
use Capstan\Upgrade\Schema;
use Capstan\Upgrade\SchemaNotCurrent;

/**
 * What capstan() returns: the driver, behind the check that the site's schema is current.
 *
 * While the schema is not current, every service refuses with one error and nothing reads or writes
 * Capstan's tables (decision 74). The registry still answers, so addons still register.
 *
 * The check is made on each call and not when the driver is chosen, because capstan() can be called
 * before the upgrader has run. It stands in front of the driver and not inside it, so that a driver
 * which builds a service cannot leave the check out. Nothing but this class is handed the driver.
 *
 * It implements the entry point and nothing more, so what an addon is given says nothing about
 * where the data lives.
 */
final class Guarded implements Capstan {

	/**
	 * Constructor.
	 *
	 * @param Driver $driver The driver the data mode chose.
	 * @param Schema $schema What this request knows about the site's schema.
	 */
	public function __construct(
		private readonly Driver $driver,
		private readonly Schema $schema,
	) {
	}

	/**
	 * Refuses, when the driver keeps its data in the site's database and the schema there is not current.
	 *
	 * A driver that keeps nothing in the site's database has no schema here to wait for.
	 *
	 * @param string $service The service's name, as the entry point's method spells it.
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	private function check( string $service ): void {
		if ( $this->driver->uses_site_database() && ! $this->schema->is_current() ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An exception is not output, and the name is always one of this class's own method names.
			throw SchemaNotCurrent::service( $service );
		}
	}

	/**
	 * Discovery, the session and form tokens.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function site(): Services\Site {
		$this->check( __FUNCTION__ );
		return $this->driver->site();
	}

	/**
	 * The roles a member can hold.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function roles(): Services\Roles {
		$this->check( __FUNCTION__ );
		return $this->driver->roles();
	}

	/**
	 * The signed-in person's own account.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function accounts(): Services\Accounts {
		$this->check( __FUNCTION__ );
		return $this->driver->accounts();
	}

	/**
	 * Organizations.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function orgs(): Services\Orgs {
		$this->check( __FUNCTION__ );
		return $this->driver->orgs();
	}

	/**
	 * Locations and their hours.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function locations(): Services\Locations {
		$this->check( __FUNCTION__ );
		return $this->driver->locations();
	}

	/**
	 * Edit history.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function history(): Services\History {
		$this->check( __FUNCTION__ );
		return $this->driver->history();
	}

	/**
	 * API keys.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function credentials(): Services\Credentials {
		$this->check( __FUNCTION__ );
		return $this->driver->credentials();
	}

	/**
	 * Members and invitations.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function members(): Services\Members {
		$this->check( __FUNCTION__ );
		return $this->driver->members();
	}

	/**
	 * The approval queue.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function requests(): Services\Requests {
		$this->check( __FUNCTION__ );
		return $this->driver->requests();
	}

	/**
	 * Notifications.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function notifications(): Services\Notifications {
		$this->check( __FUNCTION__ );
		return $this->driver->notifications();
	}

	/**
	 * Versioned documents.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function documents(): Services\Documents {
		$this->check( __FUNCTION__ );
		return $this->driver->documents();
	}

	/**
	 * Uploaded images.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function uploads(): Services\Uploads {
		$this->check( __FUNCTION__ );
		return $this->driver->uploads();
	}

	/**
	 * Contacts and their activity.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function contacts(): Services\Contacts {
		$this->check( __FUNCTION__ );
		return $this->driver->contacts();
	}

	/**
	 * The audit log.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function audit(): Services\Audit {
		$this->check( __FUNCTION__ );
		return $this->driver->audit();
	}

	/**
	 * Email templates.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function templates(): Services\Templates {
		$this->check( __FUNCTION__ );
		return $this->driver->templates();
	}

	/**
	 * Email preferences and the mail log.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function mail(): Services\Mail {
		$this->check( __FUNCTION__ );
		return $this->driver->mail();
	}

	/**
	 * The settings that govern rules.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function settings(): Services\Settings {
		$this->check( __FUNCTION__ );
		return $this->driver->settings();
	}

	/**
	 * The one permission check.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function access(): Access {
		$this->check( __FUNCTION__ );
		return $this->driver->access();
	}

	/**
	 * The caller that services act for.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function callers(): Callers {
		$this->check( __FUNCTION__ );
		return $this->driver->callers();
	}

	/**
	 * The one event dispatcher.
	 *
	 * @throws SchemaNotCurrent While the schema is not current.
	 */
	public function dispatcher(): Dispatcher {
		$this->check( __FUNCTION__ );
		return $this->driver->dispatcher();
	}

	/**
	 * Where addons register what they add. It answers whatever the state of the schema.
	 */
	public function registry(): Registry {
		return $this->driver->registry();
	}
}
