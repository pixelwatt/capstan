<?php
/**
 * What every driver starts from.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Driver;

use Capstan\Contracts\Access;
use Capstan\Contracts\Callers;
use Capstan\Contracts\Dispatcher;
use Capstan\Contracts\Registration\Registry;
use Capstan\Contracts\Services;

/**
 * What every driver starts from: the registry, and a refusal for each service.
 *
 * A driver overrides a method when it builds that service. Until then the method raises NotBuilt,
 * so a service that does not exist cannot hand back an object, an empty list or a null.
 *
 * A driver does not check that the site's schema is current. Guarded does, in front of every
 * driver, so a service built here cannot leave the check out.
 */
abstract class Base implements Driver {

	/**
	 * Constructor.
	 *
	 * @param Registry $registry Where addons register what they add. It is the same in every mode.
	 */
	public function __construct( private readonly Registry $registry ) {
	}

	/**
	 * The error for a service this driver has not built.
	 *
	 * @param string $service The service's name, as the entry point's method spells it.
	 */
	abstract protected function refusal( string $service ): NotBuilt;

	/**
	 * Discovery, the session and form tokens.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function site(): Services\Site {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * The roles a member can hold.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function roles(): Services\Roles {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * The signed-in person's own account.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function accounts(): Services\Accounts {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Organizations.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function orgs(): Services\Orgs {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Locations and their hours.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function locations(): Services\Locations {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Edit history.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function history(): Services\History {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * API keys.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function credentials(): Services\Credentials {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Members and invitations.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function members(): Services\Members {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * The approval queue.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function requests(): Services\Requests {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Notifications.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function notifications(): Services\Notifications {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Versioned documents.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function documents(): Services\Documents {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Uploaded images.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function uploads(): Services\Uploads {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Contacts and their activity.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function contacts(): Services\Contacts {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * The audit log.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function audit(): Services\Audit {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Email templates.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function templates(): Services\Templates {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Email preferences and the mail log.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function mail(): Services\Mail {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * The settings that govern rules.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function settings(): Services\Settings {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * The one permission check.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function access(): Access {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * The caller that services act for.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function callers(): Callers {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * The one event dispatcher.
	 *
	 * @throws NotBuilt Until the driver builds it.
	 */
	public function dispatcher(): Dispatcher {
		throw $this->refusal( __FUNCTION__ );
	}

	/**
	 * Where addons register what they add.
	 */
	public function registry(): Registry {
		return $this->registry;
	}
}
