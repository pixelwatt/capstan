<?php
/**
 * Holds what Capstan and addons register.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Registration;

use Capstan\Contracts\Registration\ActivityType;
use Capstan\Contracts\Registration\Capability;
use Capstan\Contracts\Registration\ConsentService;
use Capstan\Contracts\Registration\CredentialSlot;
use Capstan\Contracts\Registration\DashboardSection;
use Capstan\Contracts\Registration\Document;
use Capstan\Contracts\Registration\EmailTemplate;
use Capstan\Contracts\Registration\HistorySubject;
use Capstan\Contracts\Registration\InstallStep;
use Capstan\Contracts\Registration\NotificationType;
use Capstan\Contracts\Registration\OrgStateHandler;
use Capstan\Contracts\Registration\Registry;
use Capstan\Contracts\Registration\RequestType;
use Capstan\Contracts\Registration\Role;
use Capstan\Contracts\Registration\WizardStep;

/**
 * Holds what Capstan and addons register, for the length of one request.
 *
 * It keeps each item in the order it arrived and checks nothing about it. The brief that builds the
 * code which uses a kind, such as the permission check for capabilities and roles, adds that kind's rules.
 */
final class Registrations implements Registry {

	/**
	 * Everything registered, by the kind it was registered as.
	 *
	 * @var array<class-string, list<object>>
	 */
	private array $items = array();

	/**
	 * Adds a capability, with the built-in roles that include it.
	 *
	 * @param Capability $capability The capability.
	 */
	public function add_capability( Capability $capability ): void {
		$this->items[ Capability::class ][] = $capability;
	}

	/**
	 * Adds a built-in role.
	 *
	 * @param Role $role The role.
	 */
	public function add_role( Role $role ): void {
		$this->items[ Role::class ][] = $role;
	}

	/**
	 * Adds a kind of request to the approval queue.
	 *
	 * @param RequestType $type The request type, with its handlers.
	 */
	public function add_request_type( RequestType $type ): void {
		$this->items[ RequestType::class ][] = $type;
	}

	/**
	 * Adds a notification type.
	 *
	 * @param NotificationType $type The notification type.
	 */
	public function add_notification_type( NotificationType $type ): void {
		$this->items[ NotificationType::class ][] = $type;
	}

	/**
	 * Adds an email template's default.
	 *
	 * @param EmailTemplate $template The template.
	 */
	public function add_email_template( EmailTemplate $template ): void {
		$this->items[ EmailTemplate::class ][] = $template;
	}

	/**
	 * Adds a versioned document and where it is accepted.
	 *
	 * @param Document $document The document.
	 */
	public function add_document( Document $document ): void {
		$this->items[ Document::class ][] = $document;
	}

	/**
	 * Adds an API key the addon needs.
	 *
	 * @param CredentialSlot $slot The slot.
	 */
	public function add_credential_slot( CredentialSlot $slot ): void {
		$this->items[ CredentialSlot::class ][] = $slot;
	}

	/**
	 * Turns one of the addon's events into a line in a person's activity.
	 *
	 * @param ActivityType $type The activity type.
	 */
	public function add_activity_type( ActivityType $type ): void {
		$this->items[ ActivityType::class ][] = $type;
	}

	/**
	 * Declares a third-party service that needs cookie consent.
	 *
	 * @param ConsentService $service The service.
	 */
	public function add_consent_service( ConsentService $service ): void {
		$this->items[ ConsentService::class ][] = $service;
	}

	/**
	 * Adds a section to the organization or personal dashboard.
	 *
	 * @param DashboardSection $section The section.
	 */
	public function add_dashboard_section( DashboardSection $section ): void {
		$this->items[ DashboardSection::class ][] = $section;
	}

	/**
	 * Adds a step to the Add my organization wizard.
	 *
	 * @param WizardStep $step The step.
	 */
	public function add_wizard_step( WizardStep $step ): void {
		$this->items[ WizardStep::class ][] = $step;
	}

	/**
	 * Adds a step to the setup wizard that runs after activation.
	 *
	 * @param InstallStep $step The step.
	 */
	public function add_install_step( InstallStep $step ): void {
		$this->items[ InstallStep::class ][] = $step;
	}

	/**
	 * Says what the addon does with its content when an org's state changes.
	 *
	 * @param OrgStateHandler $handler The handler.
	 */
	public function add_org_state_handler( OrgStateHandler $handler ): void {
		$this->items[ OrgStateHandler::class ][] = $handler;
	}

	/**
	 * Adds a kind of record whose edits are kept in the edit history.
	 *
	 * @param HistorySubject $subject The kind of record.
	 */
	public function add_history_subject( HistorySubject $subject ): void {
		$this->items[ HistorySubject::class ][] = $subject;
	}

	/**
	 * Everything registered as one kind, in the order it arrived.
	 *
	 * This is for Capstan's own code and is not part of what an addon may depend on.
	 *
	 * @template T of object
	 * @param string $kind A class or interface from Contracts\Registration, such as Capability::class.
	 * @return object[]
	 *
	 * @phpstan-param class-string<T> $kind
	 * @phpstan-return list<T>
	 */
	public function all( string $kind ): array {
		$found = array();
		foreach ( $this->items[ $kind ] ?? array() as $item ) {
			if ( $item instanceof $kind ) {
				$found[] = $item;
			}
		}
		return $found;
	}
}
