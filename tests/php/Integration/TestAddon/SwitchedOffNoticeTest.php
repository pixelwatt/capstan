<?php
/**
 * Tests for the notice on a site where the test addon is switched off.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\TestAddon;

use Capstan\TestAddon\SwitchedOff;
use Capstan\Tests\Integration\TestCase;

/**
 * Settled before building, on issue 2, part d of the guard: where the test addon is refused, people
 * who can manage plugins see a notice that says it does nothing on this site and should be deleted.
 * Decision 77: these notices go to people who can manage plugins on the site.
 */
final class SwitchedOffNoticeTest extends TestCase {

	/**
	 * The notice goes to a person who can manage plugins, and says to delete the test addon.
	 */
	public function test_the_notice_shows_to_a_person_who_can_manage_plugins(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$this->assertTrue( current_user_can( 'activate_plugins' ), 'The person can manage plugins.' );
		set_current_screen( 'plugins' );

		$html = $this->rendered();

		$this->assertStringContainsString( 'notice', $html );
		$this->assertMatchesRegularExpression( '/delete/i', wp_strip_all_tags( $html ) );
		$this->assertMatchesRegularExpression( '/test addon/i', wp_strip_all_tags( $html ) );
	}

	/**
	 * A person who cannot manage plugins sees no notice.
	 */
	public function test_the_notice_does_not_show_to_a_person_who_cannot_manage_plugins(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		set_current_screen( 'plugins' );

		$this->assertSame( '', trim( $this->rendered() ) );
	}

	/**
	 * What the notice prints, through WordPress's own wp_admin_notice() (decision 76).
	 */
	private function rendered(): string {
		$before = did_action( 'wp_admin_notice' );
		ob_start();
		SwitchedOff::render();
		$html = (string) ob_get_clean();
		if ( '' !== trim( $html ) ) {
			$this->assertSame( $before + 1, did_action( 'wp_admin_notice' ), 'It is WordPress\'s own notice.' );
		}
		return $html;
	}
}
