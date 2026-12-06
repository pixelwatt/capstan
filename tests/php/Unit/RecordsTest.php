<?php
/**
 * Tests for the generated record classes.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit;

use Capstan\Contracts\Records\Organization;
use Capstan\Contracts\Records\Upload;
use Helm\Contracts\Records\Listing;
use PHPUnit\Framework\TestCase;

/**
 * The record classes carry a contract record to and from JSON without changing it.
 */
final class RecordsTest extends TestCase {

	/**
	 * A public answer for an org, as an anonymous caller gets it.
	 *
	 * The org hides its contact email, so that field is left out, not sent as null.
	 *
	 * @return array<string, mixed>
	 */
	private function public_org(): array {
		return array(
			'id'              => '11111111-1111-4111-8111-111111111111',
			'created_at'      => '2026-12-03T12:00:00Z',
			'updated_at'      => '2026-12-03T12:00:00Z',
			'version'         => 3,
			'name'            => 'Example Org',
			'slug'            => 'example-org',
			'status'          => 'active',
			'claimed'         => true,
			'primary'         => false,
			'logo'            => null,
			'logo_background' => null,
			'website'         => 'https://example.org/',
			'phone'           => null,
			'social_accounts' => array(),
		);
	}

	/**
	 * A record read from JSON writes the same JSON back.
	 */
	public function test_a_public_org_round_trips(): void {
		$data = $this->public_org();
		$org  = Organization::from_array( $data );

		$this->assertSame( 'Example Org', $org->name );
		$this->assertSame( 3, $org->version );
		$this->assertEquals( $data, $org->to_array() );
	}

	/**
	 * A private field that was never sent stays out of the output (rule 14).
	 */
	public function test_a_private_field_that_is_absent_stays_absent(): void {
		$out = Organization::from_array( $this->public_org() )->to_array();

		$this->assertArrayNotHasKey( 'ein', $out );
		$this->assertArrayNotHasKey( 'contact_email_public', $out );
		$this->assertArrayNotHasKey( 'can', $out );
	}

	/**
	 * A private field that was sent is kept, as a member's answer needs.
	 */
	public function test_a_private_field_that_is_present_is_kept(): void {
		$data        = $this->public_org();
		$data['ein'] = '12-3456789';

		$this->assertSame( '12-3456789', Organization::from_array( $data )->to_array()['ein'] );
	}

	/**
	 * An upload field holds the upload record when read, and its id when written (rule 13).
	 */
	public function test_an_upload_field_holds_a_record_or_an_id(): void {
		$upload = array(
			'id'         => '22222222-2222-4222-8222-222222222222',
			'created_at' => '2026-12-03T12:00:00Z',
			'updated_at' => '2026-12-03T12:00:00Z',
			'version'    => 1,
			'org'        => '11111111-1111-4111-8111-111111111111',
			'url'        => 'https://example.org/logo.png',
			'mime_type'  => 'image/png',
			'width'      => 400,
			'height'     => 400,
		);

		$read         = $this->public_org();
		$read['logo'] = $upload;
		$org          = Organization::from_array( $read );
		$this->assertInstanceOf( Upload::class, $org->logo );
		$this->assertEquals( $upload, $org->to_array()['logo'] );

		$written         = $this->public_org();
		$written['logo'] = $upload['id'];
		$this->assertSame( $upload['id'], Organization::from_array( $written )->logo );
	}

	/**
	 * A record in another plugin can hold one of Capstan's records.
	 */
	public function test_a_listing_holds_capstan_records(): void {
		$listing = Listing::from_array(
			array(
				'id'                    => '33333333-3333-4333-8333-333333333333',
				'created_at'            => '2026-12-03T12:00:00Z',
				'updated_at'            => '2026-12-03T12:00:00Z',
				'version'               => 1,
				'org'                   => '11111111-1111-4111-8111-111111111111',
				'directory'             => '44444444-4444-4444-8444-444444444444',
				'status'                => 'published',
				'name'                  => 'Example Org',
				'logo'                  => null,
				'logo_background'       => null,
				'description_html'      => '<p>About us.</p>',
				'short_description'     => null,
				'excerpt'               => 'About us.',
				'photos'                => array(),
				'year_founded'          => 1999,
				'budget_band'           => null,
				'external_calendar_url' => null,
				'terms'                 => array(),
				'last_edited_at'        => '2026-12-03T12:00:00Z',
				'last_edited_by'        => 'A member of this organization',
			)
		);

		$this->assertSame( 1999, $listing->year_founded );
		$this->assertNull( $listing->logo );
		$this->assertArrayNotHasKey( 'proposals', $listing->to_array() );
	}
}
