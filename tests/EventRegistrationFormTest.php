<?php
/**
 * Tests for inc/event-registrations.php — title building, error mapping, rate limits and the
 * free-registration-form availability gate (deadline cutoff).
 *
 * @package Rytkoset\Tests
 */

declare( strict_types=1 );

final class EventRegistrationFormTest extends Rytkoset_Theme_Test_Case {

	/**
	 * Registers a free event with no linked product and an optional registration deadline.
	 *
	 * @param int    $id       Event post ID.
	 * @param string $fee_type Fee type meta value (free|paid).
	 * @param string $deadline Registration deadline (YYYY-MM-DD) or '' for none.
	 * @return void
	 */
	private function event( int $id, string $fee_type = 'free', string $deadline = '' ): void {
		rytkoset_test_register_post( $id, 'rytkoset_event', 'Sukujuhla', 0 );

		$keys = rytkoset_theme_get_event_details_meta_keys();
		update_post_meta( $id, $keys['fee_type'], $fee_type );

		if ( '' !== $deadline ) {
			update_post_meta( $id, rytkoset_theme_get_event_registration_deadline_meta_key(), $deadline );
		}
	}

	/**
	 * Registers a free event registration with the given meta values.
	 *
	 * @param int                  $id        Registration post ID.
	 * @param int                  $event_id  Event post ID.
	 * @param array<string,string> $overrides Meta alias => value pairs.
	 * @return void
	 */
	private function registration( int $id, int $event_id, array $overrides = array() ): void {
		rytkoset_test_register_post( $id, 'event_registration', 'Maija Meikäläinen - Sukujuhla', 0 );

		$keys   = rytkoset_theme_get_event_registration_meta_keys();
		$values = array_merge(
			array(
				'event_id' => (string) $event_id,
				'name'     => 'Maija Meikäläinen',
				'email'    => 'maija@example.test',
				'status'   => 'pending',
			),
			$overrides
		);

		foreach ( $values as $alias => $value ) {
			update_post_meta( $id, $keys[ $alias ], $value );
		}
	}

	/**
	 * Sets the organizer notification recipients for an event.
	 *
	 * @param int    $event_id   Event post ID.
	 * @param string $recipients Raw recipient list value.
	 * @return void
	 */
	private function organizer_recipients( int $event_id, string $recipients ): void {
		update_post_meta(
			$event_id,
			rytkoset_theme_get_event_organizer_notification_recipients_meta_key(),
			$recipients
		);
	}

	// --- build_event_registration_title -------------------------------------

	public function test_title_combines_name_and_event(): void {
		$this->event( 10 );
		$this->assertSame( 'Matti Meikäläinen - Sukujuhla', rytkoset_theme_build_event_registration_title( 'Matti Meikäläinen', 10 ) );
	}

	public function test_title_uses_placeholder_for_empty_name(): void {
		$this->event( 10 );
		$this->assertSame( 'Nimetön osallistuja - Sukujuhla', rytkoset_theme_build_event_registration_title( '', 10 ) );
	}

	public function test_title_is_just_name_for_invalid_event(): void {
		$this->assertSame( 'Matti', rytkoset_theme_build_event_registration_title( 'Matti', 0 ) );
	}

	// --- get_event_registration_error_field ---------------------------------

	public function test_error_codes_map_to_form_fields(): void {
		$this->assertSame( 'name', rytkoset_theme_get_event_registration_error_field( 'missing_name' ) );
		$this->assertSame( 'email', rytkoset_theme_get_event_registration_error_field( 'invalid_email' ) );
		$this->assertSame( 'choice', rytkoset_theme_get_event_registration_error_field( 'invalid_choice' ) );
		$this->assertSame( 'gdpr', rytkoset_theme_get_event_registration_error_field( 'missing_consent' ) );
		$this->assertSame( '', rytkoset_theme_get_event_registration_error_field( 'unknown_code' ) );
	}

	// --- rate limit defaults ------------------------------------------------

	public function test_rate_limit_defaults(): void {
		$this->assertSame( 5, rytkoset_theme_get_event_registration_rate_limit() );
		$this->assertSame( 600, rytkoset_theme_get_event_registration_rate_limit_window() );
	}

	// --- registration privacy notice ---------------------------------------

	public function test_privacy_notice_lists_diet_when_field_is_enabled(): void {
		$this->event( 10 );

		$notice = rytkoset_theme_get_event_registration_privacy_notice( 10 );

		$this->assertStringContainsString( 'ruokarajoitteet', $notice );
	}

	public function test_privacy_notice_omits_diet_when_field_is_disabled(): void {
		$this->event( 10 );
		update_post_meta( 10, rytkoset_theme_get_event_collect_diet_meta_key(), 'no' );

		$notice = rytkoset_theme_get_event_registration_privacy_notice( 10 );

		$this->assertStringNotContainsString( 'ruokarajoitteet', $notice );
		$this->assertStringContainsString( 'nimi, sähköpostiosoite ja lisätiedot', $notice );
	}

	// --- event_can_show_free_registration_form ------------------------------

	public function test_form_shown_for_free_event_without_deadline(): void {
		$this->event( 10, 'free' );
		$this->assertTrue( rytkoset_theme_event_can_show_free_registration_form( 10 ) );
	}

	public function test_form_hidden_for_paid_event(): void {
		$this->event( 10, 'paid' );
		$this->assertFalse( rytkoset_theme_event_can_show_free_registration_form( 10 ) );
	}

	public function test_form_hidden_after_deadline_cutoff(): void {
		$this->event( 10, 'free', '2026-06-20' );
		$GLOBALS['rytkoset_test_now'] = '2026-06-22 09:00:00';

		$this->assertFalse( rytkoset_theme_event_can_show_free_registration_form( 10 ) );
	}

	public function test_form_shown_on_deadline_day_itself(): void {
		$this->event( 10, 'free', '2026-06-20' );
		$GLOBALS['rytkoset_test_now'] = '2026-06-20 23:00:00';

		$this->assertTrue( rytkoset_theme_event_can_show_free_registration_form( 10 ) );
	}

	public function test_form_hidden_for_non_event_post(): void {
		rytkoset_test_register_post( 10, 'page', 'Tavallinen sivu', 0 );
		$this->assertFalse( rytkoset_theme_event_can_show_free_registration_form( 10 ) );
	}

	public function test_submission_saves_choice_and_quantity_then_redirects_successfully(): void {
		$this->event( 10 );
		update_post_meta( 10, rytkoset_theme_get_event_choice_enabled_meta_key(), 'yes' );
		update_post_meta( 10, rytkoset_theme_get_event_choice_options_meta_key(), "Kuopio\nVarkaus" );
		update_post_meta( 10, rytkoset_theme_get_event_choice_field_label_meta_key(), 'Lähtöpaikka' );
		update_post_meta( 10, rytkoset_theme_get_event_collect_quantity_meta_key(), 'yes' );
		update_post_meta( 10, rytkoset_theme_get_event_quantity_field_label_meta_key(), 'Matkustajia' );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
		$_POST                  = array(
			'event_id'                                  => '10',
			'website'                                   => '',
			'rytkoset_event_registration_submit_nonce' => 'rytkoset_submit_event_registration',
			'registration_name'                         => ' Maija Meikäläinen ',
			'registration_email'                        => 'maija@example.test',
			'registration_diet'                         => "Laktoositon\nGluteeniton",
			'registration_notes'                        => 'Tarvitsee apua bussiin noustessa.',
			'registration_gdpr_consent'                 => '1',
			'registration_choice'                       => 'kuopio',
			'registration_quantity'                     => '12',
		);

		try {
			rytkoset_theme_handle_event_registration_submission();
			$this->fail( 'Expected the submission handler to redirect after saving.' );
		} catch ( Rytkoset_Test_Redirect_Exception $redirect ) {
			$this->assertStringContainsString( 'registration_status=success', $redirect->location );
		}

		$registration_id = 1000;
		$meta_keys       = rytkoset_theme_get_event_registration_meta_keys();

		$this->assertSame( 'event_registration', get_post_type( $registration_id ) );
		$this->assertSame( 'Maija Meikäläinen - Sukujuhla', get_the_title( $registration_id ) );
		$this->assertSame( 10, get_post_meta( $registration_id, $meta_keys['event_id'], true ) );
		$this->assertSame( 'Maija Meikäläinen', get_post_meta( $registration_id, $meta_keys['name'], true ) );
		$this->assertSame( 'maija@example.test', get_post_meta( $registration_id, $meta_keys['email'], true ) );
		$this->assertSame( 'Kuopio', get_post_meta( $registration_id, $meta_keys['choice'], true ) );
		$this->assertSame( 10, get_post_meta( $registration_id, $meta_keys['quantity'], true ) );
		$this->assertSame( 'confirmed', get_post_meta( $registration_id, $meta_keys['status'], true ) );
		// Event 10 has no organizer notification recipients, so only the
		// participant receipt is sent. See the organizer notification tests
		// below for the two-mail case.
		$this->assertCount( 1, $GLOBALS['rytkoset_test_mails'] );
		$this->assertStringContainsString( 'Lähtöpaikka: Kuopio', $GLOBALS['rytkoset_test_mails'][0]['message'] );
		$this->assertStringContainsString( 'Matkustajia: 10', $GLOBALS['rytkoset_test_mails'][0]['message'] );
	}

	// --- quantity normalization ---------------------------------------------

	public function test_registration_quantity_normalizes_to_positive_default_range(): void {
		$this->assertSame( 1, rytkoset_theme_normalize_event_registration_quantity( 0 ) );
		$this->assertSame( 3, rytkoset_theme_normalize_event_registration_quantity( '3' ) );
		$this->assertSame( 10, rytkoset_theme_normalize_event_registration_quantity( 99 ) );
	}

	public function test_registration_quantity_respects_filtered_maximum(): void {
		$filter = static fn() => 2;
		add_filter( 'rytkoset_theme_event_registration_max_quantity', $filter );

		$this->assertSame( 2, rytkoset_theme_normalize_event_registration_quantity( 5 ) );

		remove_filter( 'rytkoset_theme_event_registration_max_quantity', $filter );
	}

	// --- receipt email -------------------------------------------------------

	public function test_receipt_email_includes_choice_and_quantity(): void {
		$this->event( 10 );
		update_post_meta( 10, rytkoset_theme_get_event_choice_field_label_meta_key(), 'Lähtöpaikka' );
		update_post_meta( 10, rytkoset_theme_get_event_quantity_field_label_meta_key(), 'Matkustajia' );

		$this->assertTrue(
			rytkoset_theme_send_event_registration_receipt_email(
				10,
				'Maija Meikäläinen',
				'maija@example.test',
				'Kuopio',
				2
			)
		);

		$this->assertCount( 1, $GLOBALS['rytkoset_test_mails'] );
		$this->assertStringContainsString( 'Lähtöpaikka: Kuopio', $GLOBALS['rytkoset_test_mails'][0]['message'] );
		$this->assertStringContainsString( 'Matkustajia: 2', $GLOBALS['rytkoset_test_mails'][0]['message'] );
	}

	// --- organizer notification ----------------------------------------------

	public function test_organizer_notification_is_skipped_without_configured_recipients(): void {
		$this->event( 10 );
		$this->registration( 500, 10 );

		$this->assertFalse( rytkoset_theme_send_event_registration_organizer_notification( 500 ) );
		$this->assertCount( 0, $GLOBALS['rytkoset_test_mails'] );
	}

	public function test_organizer_notification_includes_event_and_participant_details(): void {
		$this->event( 10 );
		$this->organizer_recipients( 10, "jarjestaja@example.test\ntoinen@example.test" );

		update_post_meta( 10, rytkoset_theme_get_event_date_meta_key(), '2026-08-29' );
		update_post_meta( 10, rytkoset_theme_get_event_details_meta_keys()['location'], 'Tampere' );

		$this->registration( 500, 10 );

		$this->assertTrue( rytkoset_theme_send_event_registration_organizer_notification( 500 ) );
		$this->assertCount( 1, $GLOBALS['rytkoset_test_mails'] );

		$mail = $GLOBALS['rytkoset_test_mails'][0];

		$this->assertSame( array( 'jarjestaja@example.test', 'toinen@example.test' ), $mail['to'] );
		$this->assertStringContainsString( 'Uusi ilmoittautuminen: Sukujuhla', $mail['subject'] );
		$this->assertStringContainsString( 'Tapahtuma: Sukujuhla', $mail['message'] );
		$this->assertStringContainsString( 'Paikka: Tampere', $mail['message'] );
		$this->assertStringContainsString( 'Nimi: Maija Meikäläinen', $mail['message'] );
		$this->assertStringContainsString( 'Sähköposti: maija@example.test', $mail['message'] );
		$this->assertContains( 'Reply-To: maija@example.test', $mail['headers'] );
	}

	public function test_organizer_notification_omits_participant_free_text_fields(): void {
		$this->event( 10 );
		$this->organizer_recipients( 10, 'jarjestaja@example.test' );
		update_post_meta( 10, rytkoset_theme_get_event_choice_field_label_meta_key(), 'Lähtöpaikka' );

		$this->registration(
			500,
			10,
			array(
				'diet'     => 'Laktoositon',
				'notes'    => 'Tarvitsee apua bussiin noustessa.',
				'choice'   => 'Kuopio',
				'quantity' => '2',
			)
		);

		$this->assertTrue( rytkoset_theme_send_event_registration_organizer_notification( 500 ) );

		$message = $GLOBALS['rytkoset_test_mails'][0]['message'];

		$this->assertStringNotContainsString( 'Laktoositon', $message );
		$this->assertStringNotContainsString( 'Tarvitsee apua bussiin noustessa.', $message );
		$this->assertStringNotContainsString( 'Kuopio', $message );
	}

	public function test_organizer_notification_includes_the_registration_summary(): void {
		$GLOBALS['rytkoset_test_now'] = '2026-08-10 09:00:00';

		$this->event( 10, 'free', '2026-08-14' );
		$this->organizer_recipients( 10, 'jarjestaja@example.test' );
		$this->registration( 500, 10, array( 'status' => 'confirmed' ) );
		$this->registration( 501, 10, array( 'status' => 'confirmed' ) );
		$this->registration( 502, 10, array( 'status' => 'cancelled' ) );

		$this->assertTrue( rytkoset_theme_send_event_registration_organizer_notification( 500 ) );

		$message = $GLOBALS['rytkoset_test_mails'][0]['message'];

		$this->assertStringContainsString( 'Ilmoittautumistilanne:', $message );
		$this->assertStringContainsString( 'Tämän ilmoittautumisen henkilömäärä: 1', $message );
		// The cancelled registration is left out of the headcount.
		$this->assertStringContainsString( 'Ilmoittautuneita yhteensä: 2', $message );
		$this->assertStringContainsString( 'Ilmoittautuminen päättyy: 14.8.2026 (4 päivää jäljellä)', $message );
	}

	public function test_organizer_notification_summary_counts_people_when_quantity_is_collected(): void {
		$this->event( 10, 'free' );
		$this->organizer_recipients( 10, 'jarjestaja@example.test' );
		update_post_meta( 10, rytkoset_theme_get_event_collect_quantity_meta_key(), 'yes' );

		$this->registration( 500, 10, array( 'status' => 'confirmed', 'quantity' => '3' ) );

		$this->assertTrue( rytkoset_theme_send_event_registration_organizer_notification( 500 ) );

		$message = $GLOBALS['rytkoset_test_mails'][0]['message'];

		$this->assertStringContainsString( 'Tämän ilmoittautumisen henkilömäärä: 3', $message );
		$this->assertStringContainsString( 'Ilmoittautuneita yhteensä: 3', $message );
	}

	public function test_organizer_notification_includes_admin_links(): void {
		$this->event( 10 );
		$this->organizer_recipients( 10, 'jarjestaja@example.test' );
		$this->registration( 500, 10 );

		$this->assertTrue( rytkoset_theme_send_event_registration_organizer_notification( 500 ) );

		$message = $GLOBALS['rytkoset_test_mails'][0]['message'];

		$this->assertStringContainsString( 'post.php?post=500&action=edit', $message );
		$this->assertStringContainsString( 'page=rytkoset-event-participants', $message );
		$this->assertStringContainsString( 'event_id=10', $message );
	}

	public function test_organizer_notification_is_skipped_for_invalid_registration(): void {
		$this->assertFalse( rytkoset_theme_send_event_registration_organizer_notification( 0 ) );

		rytkoset_test_register_post( 20, 'page', 'Tavallinen sivu', 0 );
		$this->organizer_recipients( 20, 'jarjestaja@example.test' );
		$this->registration( 500, 20 );

		$this->assertFalse( rytkoset_theme_send_event_registration_organizer_notification( 500 ) );
		$this->assertCount( 0, $GLOBALS['rytkoset_test_mails'] );
	}

	public function test_submission_sends_receipt_and_organizer_notification(): void {
		$this->event( 10 );
		$this->organizer_recipients( 10, 'jarjestaja@example.test' );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.20';
		$_POST                  = array(
			'event_id'                                 => '10',
			'website'                                  => '',
			'rytkoset_event_registration_submit_nonce' => 'rytkoset_submit_event_registration',
			'registration_name'                        => 'Maija Meikäläinen',
			'registration_email'                       => 'maija@example.test',
			'registration_gdpr_consent'                => '1',
		);

		try {
			rytkoset_theme_handle_event_registration_submission();
			$this->fail( 'Expected the submission handler to redirect after saving.' );
		} catch ( Rytkoset_Test_Redirect_Exception $redirect ) {
			$this->assertStringContainsString( 'registration_status=success', $redirect->location );
		}

		$this->assertCount( 2, $GLOBALS['rytkoset_test_mails'] );
		$this->assertSame( 'maija@example.test', $GLOBALS['rytkoset_test_mails'][0]['to'] );
		$this->assertSame( array( 'jarjestaja@example.test' ), $GLOBALS['rytkoset_test_mails'][1]['to'] );
		$this->assertStringContainsString( 'Uusi ilmoittautuminen', $GLOBALS['rytkoset_test_mails'][1]['subject'] );
	}

	// --- registration source and informing state --------------------------

	public function test_normalize_source_defaults_to_web_form_for_unknown_values(): void {
		$this->assertSame( 'web_form', rytkoset_theme_normalize_event_registration_source( '' ) );
		$this->assertSame( 'web_form', rytkoset_theme_normalize_event_registration_source( 'legacy' ) );
		$this->assertSame( 'web_form', rytkoset_theme_normalize_event_registration_source( 'web_form' ) );
		$this->assertSame( 'manual', rytkoset_theme_normalize_event_registration_source( 'manual' ) );
	}

	public function test_normalize_informed_status_defaults_to_not_informed(): void {
		$this->assertSame( 'not_informed', rytkoset_theme_normalize_event_registration_informed_status( '' ) );
		$this->assertSame( 'not_informed', rytkoset_theme_normalize_event_registration_informed_status( 'jotain' ) );
		$this->assertSame( 'informed', rytkoset_theme_normalize_event_registration_informed_status( 'informed' ) );
	}

	public function test_public_submission_stamps_web_form_source(): void {
		$this->event( 10 );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.30';
		$_POST                  = array(
			'event_id'                                 => '10',
			'website'                                  => '',
			'rytkoset_event_registration_submit_nonce' => 'rytkoset_submit_event_registration',
			'registration_name'                        => 'Maija Meikäläinen',
			'registration_email'                       => 'maija@example.test',
			'registration_gdpr_consent'                => '1',
		);

		try {
			rytkoset_theme_handle_event_registration_submission();
			$this->fail( 'Expected the submission handler to redirect after saving.' );
		} catch ( Rytkoset_Test_Redirect_Exception $redirect ) {
			$this->assertStringContainsString( 'registration_status=success', $redirect->location );
		}

		$meta_keys = rytkoset_theme_get_event_registration_meta_keys();
		$this->assertSame( 'web_form', get_post_meta( 1000, $meta_keys['source'], true ) );
	}

	public function test_public_submission_stores_a_slug_without_the_name(): void {
		$this->event( 10 );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.31';
		$_POST                  = array(
			'event_id'                                 => '10',
			'website'                                  => '',
			'rytkoset_event_registration_submit_nonce' => 'rytkoset_submit_event_registration',
			'registration_name'                        => 'Maija Meikäläinen',
			'registration_email'                       => 'maija@example.test',
			'registration_gdpr_consent'                => '1',
		);

		try {
			rytkoset_theme_handle_event_registration_submission();
			$this->fail( 'Expected the submission handler to redirect after saving.' );
		} catch ( Rytkoset_Test_Redirect_Exception $redirect ) {
			$this->assertStringContainsString( 'registration_status=success', $redirect->location );
		}

		$slug = get_post( 1000 )->post_name;

		$this->assertTrue( rytkoset_theme_event_registration_slug_is_neutral( $slug ) );
		$this->assertStringNotContainsString( 'maija', $slug );
		$this->assertStringNotContainsString( 'meikalainen', $slug );
	}

	public function test_neutral_slug_detection_rejects_name_derived_slugs(): void {
		$this->assertTrue( rytkoset_theme_event_registration_slug_is_neutral( 'ilmoittautuminen-120' ) );
		$this->assertTrue( rytkoset_theme_event_registration_slug_is_neutral( 'ilmoittautuminen-120-2' ) );
		$this->assertTrue( rytkoset_theme_event_registration_slug_is_neutral( 'ilmoittautuminen-ab12cd34ef56' ) );
		$this->assertTrue( rytkoset_theme_event_registration_slug_is_neutral( 'ilmoittautuminen-120__trashed' ) );
		$this->assertTrue( rytkoset_theme_event_registration_slug_is_neutral( rytkoset_theme_generate_event_registration_slug() ) );

		$this->assertFalse( rytkoset_theme_event_registration_slug_is_neutral( '' ) );
		$this->assertFalse( rytkoset_theme_event_registration_slug_is_neutral( 'maija-meikalainen-sukujuhla' ) );
		$this->assertFalse( rytkoset_theme_event_registration_slug_is_neutral( 'ilmoittautuminen-maija-meikalainen' ) );
		$this->assertFalse( rytkoset_theme_event_registration_slug_is_neutral( 'maija-meikalainen-sukujuhla__trashed' ) );
	}

	public function test_status_change_replaces_a_name_derived_slug(): void {
		$this->event( 10 );
		rytkoset_test_register_post( 120, 'event_registration', 'Maija Meikäläinen - Sukujuhla' );
		get_post( 120 )->post_name = 'maija-meikalainen-sukujuhla';

		$meta_keys = rytkoset_theme_get_event_registration_meta_keys();
		update_post_meta( 120, $meta_keys['event_id'], 10 );
		update_post_meta( 120, $meta_keys['name'], 'Maija Meikäläinen' );
		update_post_meta( 120, '_wp_old_slug', 'maija-meikalainen-sukujuhla' );

		$this->assertTrue( rytkoset_theme_set_event_registration_status( 120, 'cancelled' ) );

		$this->assertSame( 'ilmoittautuminen-120', get_post( 120 )->post_name );
		$this->assertSame( '', get_post_meta( 120, '_wp_old_slug', true ) );
	}

	public function test_slug_cleanup_rewrites_legacy_rows_once(): void {
		rytkoset_test_register_post( 120, 'event_registration', 'Maija Meikäläinen - Sukujuhla' );
		rytkoset_test_register_post( 121, 'event_registration', 'Anonymisoitu osallistuja - Sukujuhla' );
		get_post( 120 )->post_name = 'maija-meikalainen-sukujuhla';
		get_post( 121 )->post_name = 'ilmoittautuminen-121';
		update_post_meta( 121, '_wp_old_slug', 'matti-meikalainen-sukujuhla' );

		$GLOBALS['wpdb']->get_col_result = array( '120', '121' );

		$this->assertSame( 1, rytkoset_theme_cleanup_event_registration_slugs() );
		$this->assertSame( 'ilmoittautuminen-120', $GLOBALS['wpdb']->updates[0]['data']['post_name'] );
		$this->assertSame( 120, $GLOBALS['wpdb']->updates[0]['where']['ID'] );
		$this->assertCount( 1, $GLOBALS['wpdb']->updates );
		$this->assertSame( '', get_post_meta( 121, '_wp_old_slug', true ) );
		$this->assertSame( -1, rytkoset_theme_cleanup_event_registration_slugs() );
	}

	public function test_slug_cleanup_stays_retryable_after_a_database_error(): void {
		rytkoset_test_register_post( 120, 'event_registration', 'Maija Meikäläinen - Sukujuhla' );
		get_post( 120 )->post_name = 'maija-meikalainen-sukujuhla';

		$GLOBALS['wpdb']->get_col_result = array( '120' );
		$GLOBALS['wpdb']->last_error     = 'Deadlock found';

		rytkoset_theme_cleanup_event_registration_slugs();

		$this->assertSame( '', (string) get_option( rytkoset_theme_get_event_registration_slug_cleanup_option_name(), '' ) );

		$GLOBALS['wpdb']->last_error = '';

		$this->assertSame( 1, rytkoset_theme_cleanup_event_registration_slugs() );
		$this->assertSame( '1', get_option( rytkoset_theme_get_event_registration_slug_cleanup_option_name(), '' ) );
	}

	/**
	 * Submits the public form for event 10 and returns the redirect location.
	 *
	 * @param array<string,string> $overrides POST overrides.
	 */
	private function submit_public_form( array $overrides = array(), string $ip = '203.0.113.40' ): string {
		$_SERVER['REMOTE_ADDR'] = $ip;
		$_POST                  = array_merge(
			array(
				'event_id'                                 => '10',
				'website'                                  => '',
				'rytkoset_event_registration_submit_nonce' => 'rytkoset_submit_event_registration',
				'registration_name'                        => 'Maija Meikäläinen',
				'registration_email'                       => 'maija@example.test',
				'registration_gdpr_consent'                => '1',
			),
			$overrides
		);

		try {
			rytkoset_theme_handle_event_registration_submission();
		} catch ( Rytkoset_Test_Redirect_Exception $redirect ) {
			return $redirect->location;
		}

		$this->fail( 'Expected the submission handler to redirect.' );
	}

	public function test_public_form_enforces_server_side_field_lengths(): void {
		$this->event( 10 );

		$this->assertStringContainsString( 'registration_error=name_too_long', $this->submit_public_form( array( 'registration_name' => str_repeat( 'ä', 101 ) ) ) );
		$this->assertStringContainsString( 'registration_error=diet_too_long', $this->submit_public_form( array( 'registration_diet' => str_repeat( 'x', 1001 ) ) ) );
		$this->assertStringContainsString( 'registration_error=notes_too_long', $this->submit_public_form( array( 'registration_notes' => str_repeat( 'x', 1001 ) ) ) );
		$this->assertArrayNotHasKey( 1000, $GLOBALS['rytkoset_test_posts'] );

		// Exactly at the limits is accepted.
		$location = $this->submit_public_form(
			array(
				'registration_name'  => str_repeat( 'ä', 100 ),
				'registration_diet'  => str_repeat( 'x', 1000 ),
				'registration_notes' => str_repeat( 'x', 1000 ),
			)
		);
		$this->assertStringContainsString( 'registration_status=success', $location );
	}

	public function test_public_form_rejects_names_that_carry_links(): void {
		$this->event( 10 );

		foreach ( array( 'Halpaa https://spam.example', 'Katso www.spam.example', 'Osta spam.example/tarjous', 'Tarjous spam.example' ) as $name ) {
			$this->assertStringContainsString( 'registration_error=invalid_name', $this->submit_public_form( array( 'registration_name' => $name ) ), $name );
		}

		foreach ( array( 'Matti J. Meikäläinen', 'Anna-Liisa Rytkönen', 'Dr. Testi Henkilö' ) as $name ) {
			$this->assertFalse( rytkoset_theme_event_registration_name_looks_like_link( $name ), $name );
		}
	}

	public function test_textarea_line_break_counts_once_at_the_limit(): void {
		$this->event( 10 );
		$notes = str_repeat( 'a', 998 ) . "\r\nb";

		$this->assertStringContainsString( 'registration_status=success', $this->submit_public_form( array( 'registration_notes' => $notes ) ) );
		$this->assertSame( str_replace( "\r\n", "\n", $notes ), rytkoset_theme_get_event_registration_meta( 1000, 'notes' ) );
	}

	public function test_public_form_caps_submissions_per_event_across_ips(): void {
		$this->event( 10 );

		$cap = static function ( $limits, $event_id ) {
			if ( 10 === $event_id ) {
				$limits['limit'] = 2;
			}

			return $limits;
		};
		add_filter( 'rytkoset_theme_event_registration_event_rate_limit', $cap, 10, 2 );

		$this->assertStringContainsString( 'registration_status=success', $this->submit_public_form( array( 'registration_email' => 'a@example.test' ), '203.0.113.41' ) );
		$this->assertStringContainsString( 'registration_status=success', $this->submit_public_form( array( 'registration_email' => 'b@example.test' ), '203.0.113.42' ) );
		$this->assertStringContainsString( 'registration_error=event_rate_limited', $this->submit_public_form( array( 'registration_email' => 'c@example.test' ), '203.0.113.43' ) );

		remove_filter( 'rytkoset_theme_event_registration_event_rate_limit', $cap );

		// A different event has its own allowance.
		$this->assertTrue( ! rytkoset_theme_event_registration_event_is_rate_limited( 11 ) );
	}

	public function test_rejected_submissions_do_not_use_the_event_allowance(): void {
		$this->event( 10 );
		update_post_meta( 10, '_rytkoset_event_collect_participant_emails', 'yes' );

		$cap = static function () {
			return array(
				'limit'  => 1,
				'window' => HOUR_IN_SECONDS,
			);
		};
		add_filter( 'rytkoset_theme_event_registration_event_rate_limit', $cap );

		// Invalid additional emails are rejected before reserving a quota slot.
		$location = $this->submit_public_form(
			array(
				'registration_email'             => 'a@example.test',
				'registration_additional_emails' => 'ei-osoite',
			),
			'203.0.113.51'
		);
		$this->assertStringContainsString( 'registration_error=invalid_additional_email', $location );

		$this->assertStringContainsString( 'registration_status=success', $this->submit_public_form( array( 'registration_email' => 'b@example.test' ), '203.0.113.52' ) );

		remove_filter( 'rytkoset_theme_event_registration_event_rate_limit', $cap );
	}

	public function test_quota_fails_closed_while_its_lock_is_held(): void {
		$this->assertTrue( rytkoset_theme_acquire_event_messaging_lock( 'quota_evt_reg_77', 10 ) );
		add_filter( 'rytkoset_theme_rate_limit_lock_retries', '__return_zero' );

		try {
			$this->assertFalse( rytkoset_theme_reserve_rolling_quota( 'evt_reg_77', 5, HOUR_IN_SECONDS ) );
		} finally {
			remove_filter( 'rytkoset_theme_rate_limit_lock_retries', '__return_zero' );
			rytkoset_theme_release_event_messaging_lock( 'quota_evt_reg_77' );
		}

		$this->assertTrue( rytkoset_theme_reserve_rolling_quota( 'evt_reg_77', 5, HOUR_IN_SECONDS ) );
	}

	public function test_public_form_renders_maxlength_attributes(): void {
		$lengths = rytkoset_theme_get_event_registration_field_max_lengths();

		$this->assertSame(
			array(
				'name'  => 100,
				'diet'  => 1000,
				'notes' => 1000,
			),
			$lengths
		);
	}

	public function test_public_repeat_submission_returns_same_success_without_saving_or_resending(): void {
		$this->event( 10 );

		$first = $this->submit_public_form();
		$this->assertStringContainsString( 'registration_status=success', $first );

		$duplicate = $this->submit_public_form();
		$this->assertSame( $first, $duplicate );
		$this->assertCount( 1, get_posts( array( 'post_type' => 'event_registration' ) ) );
		$this->assertCount( 1, $GLOBALS['rytkoset_test_mails'] );
	}

	public function test_public_registration_requires_event_password(): void {
		$this->event( 10 );
		get_post( 10 )->post_password = 'fixture-password';

		$this->assertFalse( rytkoset_theme_event_can_show_free_registration_form( 10 ) );
		$this->assertStringContainsString( 'registration_error=invalid_event', $this->submit_public_form() );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'event_registration' ) ) );
	}

	// --- duplicate guard --------------------------------------------------

	public function test_active_registration_check_can_exclude_the_edited_row(): void {
		$this->event( 10 );
		$this->registration( 201, 10, array( 'status' => 'confirmed' ) );

		$this->assertTrue(
			rytkoset_theme_event_has_active_registration_for_email( 10, 'maija@example.test' )
		);
		$this->assertFalse(
			rytkoset_theme_event_has_active_registration_for_email( 10, 'maija@example.test', 201 )
		);
	}

	public function test_cancelled_registration_does_not_block_a_new_one(): void {
		$this->event( 10 );
		$this->registration( 202, 10, array( 'status' => 'cancelled' ) );

		$this->assertFalse(
			rytkoset_theme_event_has_active_registration_for_email( 10, 'maija@example.test' )
		);
	}

	// --- cancel / restore status toggle ---------------------------------

	public function test_set_status_flips_between_cancelled_and_confirmed(): void {
		$this->event( 10 );
		$this->registration( 203, 10, array( 'status' => 'confirmed' ) );

		$meta_keys = rytkoset_theme_get_event_registration_meta_keys();

		$this->assertTrue( rytkoset_theme_set_event_registration_status( 203, 'cancelled' ) );
		$this->assertSame( 'cancelled', get_post_meta( 203, $meta_keys['status'], true ) );

		$this->assertTrue( rytkoset_theme_set_event_registration_status( 203, 'confirmed' ) );
		$this->assertSame( 'confirmed', get_post_meta( 203, $meta_keys['status'], true ) );
	}

	public function test_set_status_rejects_unknown_status_and_non_registration(): void {
		$this->event( 10 );
		$this->registration( 204, 10 );

		$this->assertFalse( rytkoset_theme_set_event_registration_status( 204, 'deleted' ) );
		$this->assertFalse( rytkoset_theme_set_event_registration_status( 10, 'cancelled' ) );
	}

	public function test_additional_emails_are_opt_in_and_validate_without_repairing_input(): void {
		$this->event( 10 );
		$this->assertFalse( rytkoset_theme_event_collects_participant_emails( 10 ) );
		$this->assertSame( array(), rytkoset_theme_validate_event_additional_emails( 'invalid', 'own@example.test', 10 ) );
		update_post_meta( 10, '_rytkoset_event_collect_participant_emails', 'yes' );
		$this->assertSame( array(), rytkoset_theme_validate_event_additional_emails( '', 'own@example.test', 10 ) );
		$this->assertSame( array( 'friend@example.test' ), rytkoset_theme_validate_event_additional_emails( " OWN@example.test\r\nFriend@example.test\nfriend@example.test\n", 'own@example.test', 10 ) );
		foreach ( array( 'friend @example.test', 'friend@example.test,other@example.test', '<friend@example.test>', array( 'friend@example.test' ) ) as $raw ) {
			$result = rytkoset_theme_validate_event_additional_emails( $raw, 'own@example.test', 10 );
			$this->assertSame( 'invalid_additional_email', $result->get_error_code() );
		}
		$this->assertSame( 'too_many_additional_emails', rytkoset_theme_validate_event_additional_emails( str_repeat( 'a', 10001 ), '', 10 )->get_error_code() );
	}

	public function test_additional_email_limits_follow_quantity_or_filtered_cap(): void {
		$this->event( 10 );
		update_post_meta( 10, '_rytkoset_event_collect_participant_emails', 'yes' );
		$this->assertSame( 9, rytkoset_theme_get_event_additional_email_limit( 10 ) );
		$emails = array_map( static fn( $i ) => 'person' . $i . '@example.test', range( 1, 9 ) );
		$this->assertSame( $emails, rytkoset_theme_validate_event_additional_emails( implode( "\n", $emails ), '', 10 ) );
		$this->assertSame( 'too_many_additional_emails', rytkoset_theme_validate_event_additional_emails( implode( "\n", $emails ) . "\nextra@example.test", '', 10 )->get_error_code() );
		$filter = static fn() => 1;
		add_filter( 'rytkoset_theme_event_registration_max_additional_emails', $filter );
		$this->assertSame( 1, rytkoset_theme_get_event_additional_email_limit( 10 ) );
		$this->assertSame( 'too_many_additional_emails', rytkoset_theme_validate_event_additional_emails( "a@example.test\nb@example.test", '', 10 )->get_error_code() );
		remove_filter( 'rytkoset_theme_event_registration_max_additional_emails', $filter );
		update_post_meta( 10, rytkoset_theme_get_event_collect_quantity_meta_key(), 'yes' );
		$this->assertSame( array( 'a@example.test' ), rytkoset_theme_validate_event_additional_emails( 'a@example.test', '', 10, 2 ) );
		$this->assertSame( 'too_many_additional_emails', rytkoset_theme_validate_event_additional_emails( 'a@example.test', '', 10, 1 )->get_error_code() );
	}

	public function test_additional_email_toggle_requires_valid_nonce_and_capability(): void {
		$this->event( 10 );
		$_POST = array( 'rytkoset_event_collect_participant_emails' => 'yes' );
		rytkoset_theme_save_event_choice_field( 10 );
		$this->assertFalse( rytkoset_theme_event_collects_participant_emails( 10 ) );
		$_POST['rytkoset_event_choice_field_nonce'] = 'rytkoset_save_event_choice_field';
		$GLOBALS['rytkoset_test_caps']['edit_post'] = false;
		rytkoset_theme_save_event_choice_field( 10 );
		$this->assertFalse( rytkoset_theme_event_collects_participant_emails( 10 ) );
		$GLOBALS['rytkoset_test_caps']['edit_post'] = true;
		rytkoset_theme_save_event_choice_field( 10 );
		$this->assertTrue( rytkoset_theme_event_collects_participant_emails( 10 ) );
		unset( $_POST['rytkoset_event_collect_participant_emails'] );
		rytkoset_theme_save_event_choice_field( 10 );
		$this->assertFalse( rytkoset_theme_event_collects_participant_emails( 10 ) );
	}

	public function test_additional_email_form_is_optional_and_error_is_accessible(): void {
		$this->event( 10 );
		ob_start();
		rytkoset_theme_render_free_event_registration_form( 10 );
		$this->assertStringNotContainsString( 'registration_additional_emails', ob_get_clean() );
		update_post_meta( 10, '_rytkoset_event_collect_participant_emails', 'yes' );
		$_GET = array( 'registration_status' => 'error', 'registration_error' => 'invalid_additional_email' );
		ob_start();
		rytkoset_theme_render_free_event_registration_form( 10 );
		$html = ob_get_clean();
		$this->assertMatchesRegularExpression( '/name="registration_additional_emails"[^>]*aria-invalid="true"/', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="registration_additional_emails"[^>]*required/', $html );
		$this->assertStringContainsString( 'vain henkilön luvalla', $html );
		$this->assertStringContainsString( 'Muiden osallistujien vapaaehtoisia', rytkoset_theme_get_event_registration_privacy_notice( 10 ) );
	}

	public function test_submission_rejects_bad_additional_email_then_saves_valid_list_without_extra_receipts(): void {
		$this->event( 10 );
		update_post_meta( 10, '_rytkoset_event_collect_participant_emails', 'yes' );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.76';
		$_POST = array(
			'event_id' => '10',
			'rytkoset_event_registration_submit_nonce' => 'rytkoset_submit_event_registration',
			'registration_name' => 'Maija',
			'registration_email' => 'maija@example.test',
			'registration_gdpr_consent' => '1',
			'registration_additional_emails' => 'bad email',
		);
		try {
			rytkoset_theme_handle_event_registration_submission();
			$this->fail( 'Expected redirect.' );
		} catch ( Rytkoset_Test_Redirect_Exception $e ) {
			$this->assertStringContainsString( 'registration_error=invalid_additional_email', $e->location );
		}
		$this->assertEmpty( get_posts( array( 'post_type' => 'event_registration' ) ) );
		$this->assertEmpty( $GLOBALS['rytkoset_test_mails'] );
		$_POST['registration_additional_emails'] = "FRIEND@example.test\nfriend@example.test\nmaija@example.test";
		try {
			rytkoset_theme_handle_event_registration_submission();
			$this->fail( 'Expected redirect.' );
		} catch ( Rytkoset_Test_Redirect_Exception $e ) {
			$this->assertStringContainsString( 'registration_status=success', $e->location );
		}
		$this->assertSame( array( 'friend@example.test' ), rytkoset_theme_get_event_registration_additional_emails( 1000 ) );
		$this->assertCount( 1, $GLOBALS['rytkoset_test_mails'] );
		$this->assertSame( 'maija@example.test', $GLOBALS['rytkoset_test_mails'][0]['to'] );
	}

}
