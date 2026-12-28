<?php
/**
 * Tests for inc/event-registration-privacy.php — anonymized name and consent timestamp formatting.
 *
 * @package Rytkoset\Tests
 */

declare( strict_types=1 );

final class EventPrivacyTest extends Rytkoset_Theme_Test_Case {

	public function test_anonymized_name_is_stable(): void {
		$this->assertSame( 'Anonymisoitu osallistuja', rytkoset_theme_get_anonymized_event_registration_name() );
	}

	public function test_consent_timestamp_formatted_in_site_timezone(): void {
		$timestamp = ( new DateTimeImmutable( '2026-06-24 12:00:00', new DateTimeZone( 'Europe/Helsinki' ) ) )->getTimestamp();

		$this->assertSame(
			'24.6.2026 12:00',
			rytkoset_theme_format_event_registration_consent_timestamp( $timestamp )
		);
	}

	public function test_consent_timestamp_empty_for_zero(): void {
		$this->assertSame( '', rytkoset_theme_format_event_registration_consent_timestamp( 0 ) );
	}

	public function test_consent_timestamp_empty_for_non_numeric(): void {
		$this->assertSame( '', rytkoset_theme_format_event_registration_consent_timestamp( 'eilen' ) );
	}

	public function test_anonymize_removes_the_name_from_the_slug(): void {
		rytkoset_test_register_post( 10, 'rytkoset_event', 'Sukujuhla' );
		rytkoset_test_register_post( 121, 'event_registration', 'Maija Meikäläinen - Sukujuhla' );
		get_post( 121 )->post_name = 'maija-meikalainen-sukujuhla';

		$meta_keys = rytkoset_theme_get_event_registration_meta_keys();
		update_post_meta( 121, $meta_keys['event_id'], 10 );
		update_post_meta( 121, $meta_keys['name'], 'Maija Meikäläinen' );
		update_post_meta( 121, '_wp_old_slug', 'maija-meikalainen-sukujuhla' );
		update_post_meta( 121, '_wp_desired_post_slug', 'maija-meikalainen-sukujuhla' );

		$this->assertTrue( rytkoset_theme_anonymize_event_registration( 121 ) );

		$post = get_post( 121 );
		$this->assertSame( 'ilmoittautuminen-121', $post->post_name );
		$this->assertSame( 'Anonymisoitu osallistuja - Sukujuhla', $post->post_title );
		$this->assertSame( '', get_post_meta( 121, '_wp_old_slug', true ) );
		$this->assertSame( '', get_post_meta( 121, '_wp_desired_post_slug', true ) );

		// An already anonymized row with a name-derived slug is repaired on a re-run.
		$post->post_name = 'maija-meikalainen-sukujuhla';
		$this->assertTrue( rytkoset_theme_anonymize_event_registration( 121 ) );
		$this->assertSame( 'ilmoittautuminen-121', $post->post_name );
	}

	public function test_anonymize_clears_personal_data_source_but_keeps_coded_metadata(): void {
		rytkoset_test_register_post( 10, 'rytkoset_event', 'Sukujuhla' );
		rytkoset_test_register_post( 120, 'event_registration', 'Maija Meikäläinen - Sukujuhla' );

		$meta_keys = rytkoset_theme_get_event_registration_meta_keys();
		update_post_meta( 120, $meta_keys['event_id'], 10 );
		update_post_meta( 120, $meta_keys['name'], 'Maija Meikäläinen' );
		update_post_meta( 120, $meta_keys['email'], 'maija@example.test' );
		update_post_meta( 120, $meta_keys['status'], 'confirmed' );
		update_post_meta( 120, $meta_keys['source'], 'manual' );
		update_post_meta( 120, $meta_keys['personal_data_source'], 'huoltaja ilmoitti puhelimitse' );
		update_post_meta( 120, $meta_keys['informed_status'], 'informed' );

		$this->assertTrue( rytkoset_theme_anonymize_event_registration( 120 ) );

		$this->assertSame( '', get_post_meta( 120, $meta_keys['personal_data_source'], true ) );
		$this->assertSame( '', get_post_meta( 120, $meta_keys['email'], true ) );
		$this->assertSame( 'Anonymisoitu osallistuja', get_post_meta( 120, $meta_keys['name'], true ) );
		// Coded operational metadata is not personal data and is kept.
		$this->assertSame( 'manual', get_post_meta( 120, $meta_keys['source'], true ) );
		$this->assertSame( 'informed', get_post_meta( 120, $meta_keys['informed_status'], true ) );
		$this->assertSame( 'confirmed', get_post_meta( 120, $meta_keys['status'], true ) );
	}

	public function test_additional_participant_exports_and_erases_only_their_own_data(): void {
		rytkoset_test_register_post( 10, 'rytkoset_event', 'Sukujuhla' );
		rytkoset_test_register_post( 120, 'event_registration', 'Maija' );
		$keys = rytkoset_theme_get_event_registration_meta_keys();
		foreach ( array( 'event_id' => 10, 'name' => 'Maija', 'email' => 'maija@example.test', 'diet' => 'Secret diet', 'additional_emails' => array( 'friend@example.test', 'other@example.test', 'notfriend@example.test' ) ) as $key => $value ) {
			update_post_meta( 120, $keys[ $key ], $value );
		}
		$this->assertSame( array( 120 ), rytkoset_theme_get_event_registration_ids_by_email( 'FRIEND@example.test' ) );
		$export = rytkoset_theme_export_event_registration_personal_data( 'FRIEND@example.test' );
		$this->assertCount( 1, $export['data'] );
		$values = array_column( $export['data'][0]['data'], 'value' );
		$this->assertContains( 'friend@example.test', $values );
		$this->assertNotContains( 'Maija', $values );
		$this->assertNotContains( 'Secret diet', $values );
		$this->assertNotContains( 'maija@example.test', $values );
		$this->assertNotContains( 'other@example.test', $values );
		$owner_export = rytkoset_theme_export_event_registration_personal_data( 'maija@example.test' );
		$this->assertStringContainsString( 'friend@example.test', json_encode( $owner_export ) );
		$this->assertTrue( rytkoset_theme_erase_event_registration_personal_data( 'FRIEND@example.test' )['items_removed'] );
		$this->assertSame( array( 'other@example.test', 'notfriend@example.test' ), rytkoset_theme_get_event_registration_additional_emails( 120 ) );
		$this->assertSame( 'Maija', rytkoset_theme_get_event_registration_meta( 120, 'name' ) );
		$this->assertEmpty( rytkoset_theme_get_event_registration_ids_by_email( 'friend@example.test' ) );
		$this->assertTrue( rytkoset_theme_erase_event_registration_personal_data( 'maija@example.test' )['items_removed'] );
		$this->assertSame( '', get_post_meta( 120, $keys['additional_emails'], true ) );
	}

	/**
	 * Registers free registrations for one email address and returns their IDs.
	 *
	 * @param int $count    Number of registrations.
	 * @param int $first_id First post ID.
	 * @return int[]
	 */
	private function registrations_for( string $email, int $count, int $first_id ): array {
		rytkoset_test_register_post( 10, 'rytkoset_event', 'Sukujuhla' );
		$meta_keys = rytkoset_theme_get_event_registration_meta_keys();
		$ids       = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$id = $first_id + $i;
			rytkoset_test_register_post( $id, 'event_registration', 'Maija - Sukujuhla' );
			update_post_meta( $id, $meta_keys['event_id'], 10 );
			update_post_meta( $id, $meta_keys['name'], 'Maija' );
			update_post_meta( $id, $meta_keys['email'], $email );
			$ids[] = $id;
		}

		return $ids;
	}

	/** Makes the email of the given registrations impossible to delete. */
	private function fail_email_deletion( array $ids ): void {
		$key = rytkoset_theme_get_event_registration_meta_keys()['email'];

		foreach ( $ids as $id ) {
			$GLOBALS['rytkoset_test_meta_write_failures'][ $id ][ $key ] = true;
		}
	}

	public function test_anonymize_reports_failure_and_writes_no_marker_when_personal_data_remains(): void {
		$ids       = $this->registrations_for( 'maija@example.test', 1, 200 );
		$meta_keys = rytkoset_theme_get_event_registration_meta_keys();
		$this->fail_email_deletion( $ids );

		$this->assertFalse( rytkoset_theme_anonymize_event_registration( 200 ) );
		$this->assertSame( '', get_post_meta( 200, $meta_keys['anonymized_at'], true ) );
		$this->assertSame( 'maija@example.test', get_post_meta( 200, $meta_keys['email'], true ) );
	}

	public function test_eraser_reaches_rows_after_a_full_page_of_failing_rows_and_finishes(): void {
		$ids = $this->registrations_for( 'maija@example.test', 51, 300 );
		$this->fail_email_deletion( array_slice( $ids, 0, 50 ) );

		$result = rytkoset_theme_erase_event_registration_personal_data( 'maija@example.test' );

		$this->assertTrue( $result['done'] );
		$this->assertTrue( $result['items_removed'] );
		$this->assertTrue( $result['items_retained'] );
		$this->assertStringContainsString( '50 tapahtumailmoittautumista ei voitu anonymisoida', implode( ' ', $result['messages'] ) );
		$this->assertSame( '', get_post_meta( 350, rytkoset_theme_get_event_registration_meta_keys()['email'], true ) );
	}

	public function test_eraser_with_only_failing_rows_finishes_instead_of_looping(): void {
		$ids = $this->registrations_for( 'maija@example.test', 60, 400 );
		$this->fail_email_deletion( $ids );

		$result = rytkoset_theme_erase_event_registration_personal_data( 'maija@example.test' );

		$this->assertTrue( $result['done'] );
		$this->assertFalse( $result['items_removed'] );
		$this->assertStringContainsString( '60 tapahtumailmoittautumista', implode( ' ', $result['messages'] ) );
	}

	public function test_eraser_continues_over_calls_and_reports_retained_rows_once(): void {
		$ids = $this->registrations_for( 'maija@example.test', 60, 500 );
		$this->fail_email_deletion( array_slice( $ids, 0, 10 ) );

		$first = rytkoset_theme_erase_event_registration_personal_data( 'maija@example.test', 1 );
		$this->assertFalse( $first['done'] );
		$this->assertFalse( $first['items_retained'] );
		$this->assertSame( array( 'Henkilötietoja poistettiin 40 tapahtumailmoittautumisesta.' ), $first['messages'] );

		$second = rytkoset_theme_erase_event_registration_personal_data( 'maija@example.test', 2 );
		$this->assertTrue( $second['done'] );
		$this->assertStringContainsString( '10 tapahtumailmoittautumista', implode( ' ', $second['messages'] ) );

		$this->assertSame( array_slice( $ids, 0, 10 ), rytkoset_theme_get_event_registration_ids_by_email( 'maija@example.test', 1, 100 ) );
	}
}
