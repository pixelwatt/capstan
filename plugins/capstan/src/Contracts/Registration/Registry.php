<?php
/**
 * Where addons register what they add.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * Where Capstan and addons register what they add.
 *
 * Most of it is data. Only the kinds that must run code take an interface.
 */
interface Registry {

	/**
	 * Adds a capability, with the built-in roles that include it.
	 *
	 * @param Capability $capability The capability.
	 */
	public function add_capability( Capability $capability ): void;

	/**
	 * Adds a built-in role.
	 *
	 * @param Role $role The role.
	 */
	public function add_role( Role $role ): void;

	/**
	 * Adds a kind of request to the approval queue.
	 *
	 * @param RequestType $type The request type, with its handlers.
	 */
	public function add_request_type( RequestType $type ): void;

	/**
	 * Adds a notification type.
	 *
	 * @param NotificationType $type The notification type.
	 */
	public function add_notification_type( NotificationType $type ): void;

	/**
	 * Adds an email template's default.
	 *
	 * @param EmailTemplate $template The template.
	 */
	public function add_email_template( EmailTemplate $template ): void;

	/**
	 * Adds a versioned document and where it is accepted.
	 *
	 * @param Document $document The document.
	 */
	public function add_document( Document $document ): void;

	/**
	 * Adds an API key the addon needs.
	 *
	 * @param CredentialSlot $slot The slot.
	 */
	public function add_credential_slot( CredentialSlot $slot ): void;

	/**
	 * Turns one of the addon's events into a line in a person's activity.
	 *
	 * @param ActivityType $type The activity type.
	 */
	public function add_activity_type( ActivityType $type ): void;

	/**
	 * Declares a third-party service that needs cookie consent.
	 *
	 * @param ConsentService $service The service.
	 */
	public function add_consent_service( ConsentService $service ): void;

	/**
	 * Adds a section to the organization or personal dashboard.
	 *
	 * @param DashboardSection $section The section.
	 */
	public function add_dashboard_section( DashboardSection $section ): void;

	/**
	 * Adds a step to the Add my organization wizard.
	 *
	 * @param WizardStep $step The step.
	 */
	public function add_wizard_step( WizardStep $step ): void;

	/**
	 * Adds a step to the setup wizard that runs after activation.
	 *
	 * @param InstallStep $step The step.
	 */
	public function add_install_step( InstallStep $step ): void;

	/**
	 * Says what the addon does with its content when an org's state changes.
	 *
	 * @param OrgStateHandler $handler The handler.
	 */
	public function add_org_state_handler( OrgStateHandler $handler ): void;

	/**
	 * Adds a kind of record whose edits are kept in the edit history.
	 *
	 * @param HistorySubject $subject The kind of record.
	 */
	public function add_history_subject( HistorySubject $subject ): void;
}
