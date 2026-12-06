<?php
/**
 * A message's default subject and body.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * A message's default subject and body.
 */
final class EmailTemplate {

	/**
	 * Constructor.
	 *
	 * @param string   $key                The message type's key.
	 * @param string   $subject            The default subject.
	 * @param string   $body_html          The default body, as HTML.
	 * @param string[] $variables          The placeholders it can use.
	 * @param string[] $required_variables Placeholders the template must contain.
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $subject,
		public readonly string $body_html,
		public readonly array $variables = array(),
		public readonly array $required_variables = array(),
	) {
	}
}
