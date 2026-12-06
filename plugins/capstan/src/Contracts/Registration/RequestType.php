<?php
/**
 * A kind of request in the approval queue.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

use Capstan\Contracts\Exceptions\Invalid;
use Capstan\Contracts\Records\Request;

/**
 * A kind of request in the approval queue.
 *
 * Its key and the shape of its payload are fixed by contract/registry/request-types.json.
 */
interface RequestType {

	/**
	 * The type's key, such as helm.proposed_term.
	 */
	public function key(): string;

	/**
	 * The type's name, for the approvals screen.
	 */
	public function label(): string;

	/**
	 * Checks a payload before the request is saved or submitted.
	 *
	 * @param array<string, mixed> $payload The proposed content.
	 * @throws Invalid When a field is rejected.
	 */
	public function validate( array $payload ): void;

	/**
	 * What approving would change: each field with its value now and the proposed one.
	 *
	 * @param Request $request The request.
	 * @return list<array{field: string, before: mixed, after: mixed}>
	 */
	public function changes( Request $request ): array;

	/**
	 * Applies an approved request as one unit: everything in it applies, or nothing does.
	 *
	 * @param Request $request The request.
	 */
	public function approve( Request $request ): void;

	/**
	 * Cleans up after a request is rejected or cancelled.
	 *
	 * @param Request $request The request.
	 */
	public function discard( Request $request ): void;
}
