<?php
/**
 * Tapahtumakohtainen palautekysely (#666).
 *
 * MVP: per-event feedback survey settings (disabled/manual/automatic), an
 * anonymous public response form/CPT, a `{palautelinkki}` placeholder in the
 * existing throttled event-messaging queue, an idempotent WP-Cron auto-queue
 * sweep, and an admin aggregate view. See docs/event-feedback.md.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -----------------------------------------------------------------------
 * Event-level feedback settings (meta on the `rytkoset_event` CPT).
 * --------------------------------------------------------------------- */

/**
 * Returns meta keys used for an event's feedback survey settings.
 *
 * @return array<string, string>
 */
function rytkoset_theme_get_event_feedback_meta_keys() {
	return array(
		'mode'              => '_rytkoset_event_feedback_mode',
		'send_at'           => '_rytkoset_event_feedback_send_at',
		'deadline'          => '_rytkoset_event_feedback_deadline',
		'intro'             => '_rytkoset_event_feedback_intro',
		'notify_organizers' => '_rytkoset_event_feedback_notify_organizers',
		'queued_at'         => '_rytkoset_event_feedback_queued_at',
	);
}

/**
 * Returns supported feedback survey modes and their admin labels.
 *
 * @return array<string, string>
 */
function rytkoset_theme_get_event_feedback_modes() {
	return array(
		'disabled'  => __( 'Ei palautekyselyä', 'rytkoset-theme' ),
		'manual'    => __( 'Lähetä käsin', 'rytkoset-theme' ),
		'automatic' => __( 'Lähetä automaattisesti', 'rytkoset-theme' ),
	);
}

/**
 * Returns an event's feedback survey mode. Defaults to 'disabled'.
 *
 * @param int $event_id Event post ID.
 * @return string
 */
function rytkoset_theme_get_event_feedback_mode( $event_id ) {
	$meta_keys = rytkoset_theme_get_event_feedback_meta_keys();
	$mode      = get_post_meta( absint( $event_id ), $meta_keys['mode'], true );
	$modes     = rytkoset_theme_get_event_feedback_modes();

	return isset( $modes[ $mode ] ) ? $mode : 'disabled';
}

/**
 * Normalizes a raw `datetime-local` value into `Y-m-d\TH:i`, site timezone.
 *
 * @param string $raw_value Raw datetime-local value.
 * @return string
 */
function rytkoset_theme_normalize_event_feedback_datetime( $raw_value ) {
	$raw_value = trim( (string) $raw_value );

	if ( '' === $raw_value ) {
		return '';
	}

	$datetime = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $raw_value, wp_timezone() );

	if ( ! $datetime ) {
		return '';
	}

	return $datetime->format( 'Y-m-d\TH:i' );
}

/**
 * Returns the stored, validated feedback send datetime.
 *
 * @param int $event_id Event post ID.
 * @return string
 */
function rytkoset_theme_get_event_feedback_send_at_raw( $event_id ) {
	$meta_keys = rytkoset_theme_get_event_feedback_meta_keys();
	$value     = get_post_meta( absint( $event_id ), $meta_keys['send_at'], true );

	return rytkoset_theme_normalize_event_feedback_datetime( is_scalar( $value ) ? (string) $value : '' );
}

/**
 * Returns the feedback send datetime as a Unix timestamp, or 0 when unset/invalid.
 *
 * @param int $event_id Event post ID.
 * @return int
 */
function rytkoset_theme_get_event_feedback_send_at_timestamp( $event_id ) {
	$raw = rytkoset_theme_get_event_feedback_send_at_raw( $event_id );

	if ( '' === $raw ) {
		return 0;
	}

	$datetime = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $raw, wp_timezone() );

	return $datetime ? $datetime->getTimestamp() : 0;
}

/**
 * Checks whether a candidate feedback send datetime falls after the event's own day.
 *
 * Reuses the same "end of day" cutoff as event dates/registration deadlines
 * (`rytkoset_theme_get_registration_deadline_cutoff_from_date()`), so a send
 * time on the event's own day still counts as valid only once that day ends.
 *
 * @param int    $event_id    Event post ID.
 * @param string $send_at_raw Raw datetime-local value.
 * @return bool
 */
function rytkoset_theme_event_feedback_send_at_is_after_event( $event_id, $send_at_raw ) {
	$send_at_raw = rytkoset_theme_normalize_event_feedback_datetime( $send_at_raw );

	if ( '' === $send_at_raw ) {
		return false;
	}

	$send_at_datetime = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $send_at_raw, wp_timezone() );

	if ( ! $send_at_datetime ) {
		return false;
	}

	$event_cutoff = rytkoset_theme_get_registration_deadline_cutoff_from_date(
		rytkoset_theme_get_event_date_raw( $event_id )
	);

	if ( ! $event_cutoff instanceof DateTimeImmutable ) {
		return false;
	}

	return $send_at_datetime > $event_cutoff;
}

/**
 * Returns the stored, validated feedback response deadline.
 *
 * @param int $event_id Event post ID.
 * @return string
 */
function rytkoset_theme_get_event_feedback_deadline_raw( $event_id ) {
	$meta_keys = rytkoset_theme_get_event_feedback_meta_keys();
	$value     = get_post_meta( absint( $event_id ), $meta_keys['deadline'], true );

	return rytkoset_theme_normalize_event_registration_deadline_date( is_scalar( $value ) ? (string) $value : '' );
}

/**
 * Returns how many days after the event an open-ended survey stays open (#751).
 *
 * @return int Days; 0 keeps a survey without a stored deadline open indefinitely.
 */
function rytkoset_theme_get_event_feedback_default_open_days() {
	/**
	 * Filters the days a feedback survey without its own deadline stays open after the event.
	 *
	 * @param int $days Days after the event date. Default 60.
	 */
	return max( 0, (int) apply_filters( 'rytkoset_theme_event_feedback_default_open_days', 60 ) );
}

/**
 * Returns the deadline that actually closes the survey (#751).
 *
 * The stored deadline wins. Without one, the survey closes the default number of days
 * after the event date, so a forgotten survey is not open to automated submissions forever.
 *
 * @param int $event_id Event post ID.
 * @return string Y-m-d, or an empty string when the survey has no closing date.
 */
function rytkoset_theme_get_event_feedback_effective_deadline( $event_id ) {
	$deadline = rytkoset_theme_get_event_feedback_deadline_raw( $event_id );

	if ( '' !== $deadline ) {
		return $deadline;
	}

	$days       = rytkoset_theme_get_event_feedback_default_open_days();
	$event_date = rytkoset_theme_normalize_event_registration_deadline_date( (string) rytkoset_theme_get_event_date_raw( absint( $event_id ) ) );

	if ( $days <= 0 || '' === $event_date ) {
		return '';
	}

	$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $event_date, wp_timezone() );

	return $date instanceof DateTimeImmutable ? $date->modify( '+' . $days . ' days' )->format( 'Y-m-d' ) : '';
}

/**
 * Returns true when the survey's effective deadline has passed at a given time (#751).
 *
 * @param int      $event_id            Event post ID.
 * @param int|null $reference_timestamp Unix timestamp; defaults to now.
 * @return bool
 */
function rytkoset_theme_event_feedback_deadline_has_passed( $event_id, $reference_timestamp = null ) {
	$deadline = rytkoset_theme_get_event_feedback_effective_deadline( $event_id );
	$cutoff   = '' === $deadline ? null : rytkoset_theme_get_registration_deadline_cutoff_from_date( $deadline );

	if ( ! $cutoff instanceof DateTimeImmutable ) {
		return false;
	}

	$reference_timestamp = null === $reference_timestamp ? current_datetime()->getTimestamp() : (int) $reference_timestamp;

	return $reference_timestamp >= $cutoff->getTimestamp();
}

/**
 * Returns an event's feedback survey introduction text.
 *
 * @param int $event_id Event post ID.
 * @return string
 */
function rytkoset_theme_get_event_feedback_intro( $event_id ) {
	$meta_keys = rytkoset_theme_get_event_feedback_meta_keys();
	$value     = get_post_meta( absint( $event_id ), $meta_keys['intro'], true );

	return is_scalar( $value ) ? trim( (string) $value ) : '';
}

/**
 * Returns the timestamp a feedback request was queued for an event, if any.
 *
 * Written only by the sending code paths (manual button / auto-queue sweep),
 * never by the settings-save handler, so an already-queued state is never
 * silently lost when an admin edits mode/send_at/deadline/intro afterward.
 *
 * @param int $event_id Event post ID.
 * @return string
 */
function rytkoset_theme_get_event_feedback_queued_at( $event_id ) {
	$meta_keys = rytkoset_theme_get_event_feedback_meta_keys();
	$value     = get_post_meta( absint( $event_id ), $meta_keys['queued_at'], true );

	return is_scalar( $value ) ? (string) $value : '';
}

/**
 * Checks whether a feedback request has already been queued for an event.
 *
 * @param int $event_id Event post ID.
 * @return bool
 */
function rytkoset_theme_event_feedback_is_queued( $event_id ) {
	return '' !== rytkoset_theme_get_event_feedback_queued_at( $event_id );
}

/**
 * Marks an event's feedback request as queued.
 *
 * @param int $event_id Event post ID.
 * @return void
 */
function rytkoset_theme_mark_event_feedback_queued( $event_id ) {
	$meta_keys = rytkoset_theme_get_event_feedback_meta_keys();
	update_post_meta( absint( $event_id ), $meta_keys['queued_at'], current_time( 'mysql' ) );
}

/**
 * Checks whether new feedback responses should notify the event organizers.
 *
 * Reuses the event's existing organizer-notification recipients field
 * (`rytkoset_theme_get_event_organizer_notification_recipients()`,
 * inc/events.php) — the same field the paid order and free-registration paths
 * already use — so there is only one recipients list per event to maintain.
 * Opt-in, default off, matching the rest of this feature's disabled-by-default
 * settings.
 *
 * @param int $event_id Event post ID.
 * @return bool
 */
function rytkoset_theme_event_feedback_notifies_organizers( $event_id ) {
	$meta_keys = rytkoset_theme_get_event_feedback_meta_keys();

	return 'yes' === get_post_meta( absint( $event_id ), $meta_keys['notify_organizers'], true );
}

/**
 * Checks whether the feedback survey is currently open to the public.
 *
 * Open = mode is not 'disabled' AND the event date has passed AND the effective
 * deadline has not passed. Without a stored deadline the survey closes a default
 * number of days after the event (#751). Deliberately independent of
 * `queued_at`: a shared link works even before any request email was sent.
 *
 * @param int $event_id Event post ID.
 * @return bool
 */
function rytkoset_theme_event_feedback_survey_is_open( $event_id ) {
	$event_id = absint( $event_id );

	if ( ! rytkoset_theme_is_published_event_for_feedback( $event_id ) ) {
		return false;
	}

	if ( 'disabled' === rytkoset_theme_get_event_feedback_mode( $event_id ) ) {
		return false;
	}

	if ( ! rytkoset_theme_is_event_date_passed( $event_id ) ) {
		return false;
	}

	$deadline = rytkoset_theme_get_event_feedback_effective_deadline( $event_id );

	if ( '' === $deadline ) {
		return true;
	}

	$cutoff = rytkoset_theme_get_registration_deadline_cutoff_from_date( $deadline );

	if ( ! $cutoff instanceof DateTimeImmutable ) {
		return true;
	}

	return current_datetime() < $cutoff;
}

/**
 * Returns the maximum length accepted for a free-text feedback answer.
 *
 * @return int
 */
function rytkoset_theme_get_event_feedback_text_max_length() {
	return (int) apply_filters( 'rytkoset_theme_event_feedback_text_max_length', 1000 );
}

/**
 * Sanitizes and length-caps a free-text feedback answer.
 *
 * @param string $raw_value Raw textarea value.
 * @return string
 */
function rytkoset_theme_sanitize_event_feedback_text( $raw_value ) {
	$value = sanitize_textarea_field( (string) $raw_value );
	$max   = rytkoset_theme_get_event_feedback_text_max_length();

	if ( $max <= 0 ) {
		return $value;
	}

	return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
}

/**
 * Adds the event feedback settings metabox.
 */
function rytkoset_theme_register_event_feedback_metabox() {
	add_meta_box(
		'rytkoset_event_feedback',
		__( 'Palautekysely', 'rytkoset-theme' ),
		'rytkoset_theme_render_event_feedback_metabox',
		'rytkoset_event',
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes_rytkoset_event', 'rytkoset_theme_register_event_feedback_metabox' );

/**
 * Renders the event feedback settings metabox.
 *
 * @param WP_Post $post Event post object.
 */
function rytkoset_theme_render_event_feedback_metabox( $post ) {
	$mode              = rytkoset_theme_get_event_feedback_mode( $post->ID );
	$modes             = rytkoset_theme_get_event_feedback_modes();
	$send_at           = rytkoset_theme_get_event_feedback_send_at_raw( $post->ID );
	$deadline          = rytkoset_theme_get_event_feedback_deadline_raw( $post->ID );
	$intro             = rytkoset_theme_get_event_feedback_intro( $post->ID );
	$notify_organizers = rytkoset_theme_event_feedback_notifies_organizers( $post->ID );
	$organizer_emails  = rytkoset_theme_get_event_organizer_notification_recipients( $post->ID );
	$queued_at         = rytkoset_theme_get_event_feedback_queued_at( $post->ID );

	wp_nonce_field( 'rytkoset_save_event_feedback', 'rytkoset_event_feedback_nonce' );
	?>
	<p>
		<label for="rytkoset_event_feedback_mode"><?php esc_html_e( 'Palautekyselyn tila', 'rytkoset-theme' ); ?></label>
	</p>
	<select id="rytkoset_event_feedback_mode" name="rytkoset_event_feedback_mode" class="widefat">
		<?php foreach ( $modes as $mode_key => $mode_label ) : ?>
			<option value="<?php echo esc_attr( $mode_key ); ?>" <?php selected( $mode, $mode_key ); ?>>
				<?php echo esc_html( $mode_label ); ?>
			</option>
		<?php endforeach; ?>
	</select>

	<p>
		<label for="rytkoset_event_feedback_send_at"><?php esc_html_e( 'Automaattinen lähetysaika', 'rytkoset-theme' ); ?></label>
	</p>
	<input
		type="datetime-local"
		id="rytkoset_event_feedback_send_at"
		name="rytkoset_event_feedback_send_at"
		value="<?php echo esc_attr( $send_at ); ?>"
		class="widefat"
	/>
	<p class="description">
		<?php esc_html_e( 'Pakollinen vain tilassa "Lähetä automaattisesti". Ajan pitää olla tapahtumapäivän jälkeen; muuten tila tallennetaan "Lähetä käsin".', 'rytkoset-theme' ); ?>
	</p>

	<hr />

	<p>
		<label for="rytkoset_event_feedback_deadline"><?php esc_html_e( 'Palautteen määräpäivä', 'rytkoset-theme' ); ?></label>
	</p>
	<input
		type="date"
		id="rytkoset_event_feedback_deadline"
		name="rytkoset_event_feedback_deadline"
		value="<?php echo esc_attr( $deadline ); ?>"
		class="widefat"
	/>
	<p class="description">
		<?php
		$default_open_days = rytkoset_theme_get_event_feedback_default_open_days();
		if ( $default_open_days > 0 ) {
			printf(
				/* translators: %d: days after the event. */
				esc_html__( 'Valinnainen. Tyhjänä kysely sulkeutuu %d päivää tapahtuman jälkeen.', 'rytkoset-theme' ),
				(int) $default_open_days
			);
		} else {
			esc_html_e( 'Valinnainen. Tyhjänä kyselyllä ei ole määräpäivää.', 'rytkoset-theme' );
		}
		?>
	</p>

	<hr />

	<p>
		<label for="rytkoset_event_feedback_intro"><?php esc_html_e( 'Johdantoteksti', 'rytkoset-theme' ); ?></label>
	</p>
	<textarea
		id="rytkoset_event_feedback_intro"
		name="rytkoset_event_feedback_intro"
		rows="3"
		class="widefat"
		maxlength="<?php echo esc_attr( (string) rytkoset_theme_get_event_feedback_text_max_length() ); ?>"
	><?php echo esc_textarea( $intro ); ?></textarea>
	<p class="description">
		<?php esc_html_e( 'Näytetään palautelomakkeella ja käytetään palautepyynnön viestin alussa.', 'rytkoset-theme' ); ?>
	</p>

	<hr />

	<p>
		<label for="rytkoset_event_feedback_notify_organizers">
			<input
				type="checkbox"
				id="rytkoset_event_feedback_notify_organizers"
				name="rytkoset_event_feedback_notify_organizers"
				value="yes"
				<?php checked( $notify_organizers ); ?>
			/>
			<?php esc_html_e( 'Ilmoita järjestäjille uusista vastauksista', 'rytkoset-theme' ); ?>
		</label>
	</p>
	<p class="description">
		<?php
		if ( empty( $organizer_emails ) ) {
			esc_html_e( 'Järjestäjäilmoitukset-kenttä on tyhjä, joten ilmoitusta ei lähetetä, vaikka tämä olisi rastittuna.', 'rytkoset-theme' );
		} else {
			esc_html_e( 'Lähetetään samoille osoitteille kuin tapahtuman muutkin järjestäjäilmoitukset (ks. "Järjestäjäilmoitukset"-laatikko).', 'rytkoset-theme' );
		}
		?>
	</p>

	<?php if ( '' !== $queued_at ) : ?>
		<hr />
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: queued timestamp. */
					__( 'Palautepyyntö on jo lisätty lähetysjonoon: %s', 'rytkoset-theme' ),
					$queued_at
				)
			);
			?>
		</p>
	<?php endif; ?>
	<?php
}

/**
 * Saves the event feedback settings.
 *
 * `_rytkoset_event_feedback_queued_at` is deliberately never written here — see
 * `rytkoset_theme_get_event_feedback_queued_at()`.
 *
 * @param int $post_id Event post ID.
 */
function rytkoset_theme_save_event_feedback_settings( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}

	if ( ! isset( $_POST['rytkoset_event_feedback_nonce'] ) ) {
		return;
	}

	$nonce = sanitize_text_field( wp_unslash( $_POST['rytkoset_event_feedback_nonce'] ) );

	if ( ! wp_verify_nonce( $nonce, 'rytkoset_save_event_feedback' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$meta_keys = rytkoset_theme_get_event_feedback_meta_keys();
	$modes     = rytkoset_theme_get_event_feedback_modes();

	$mode = isset( $_POST['rytkoset_event_feedback_mode'] )
		? sanitize_key( wp_unslash( $_POST['rytkoset_event_feedback_mode'] ) )
		: 'disabled';

	if ( ! isset( $modes[ $mode ] ) ) {
		$mode = 'disabled';
	}

	$send_at = isset( $_POST['rytkoset_event_feedback_send_at'] )
		? rytkoset_theme_normalize_event_feedback_datetime( sanitize_text_field( wp_unslash( $_POST['rytkoset_event_feedback_send_at'] ) ) )
		: '';

	// Automatic mode requires a send time strictly after the event's own day.
	// Silent fallback to "manual" mirrors the discard convention used by the
	// other event metabox save handlers in inc/events.php rather than half
	// saving an unusable automatic schedule.
	if ( 'automatic' === $mode && ( '' === $send_at || ! rytkoset_theme_event_feedback_send_at_is_after_event( $post_id, $send_at ) ) ) {
		$mode = 'manual';
	}

	update_post_meta( $post_id, $meta_keys['mode'], $mode );

	if ( '' === $send_at ) {
		delete_post_meta( $post_id, $meta_keys['send_at'] );
	} else {
		update_post_meta( $post_id, $meta_keys['send_at'], $send_at );
	}

	$deadline = isset( $_POST['rytkoset_event_feedback_deadline'] )
		? rytkoset_theme_normalize_event_registration_deadline_date( sanitize_text_field( wp_unslash( $_POST['rytkoset_event_feedback_deadline'] ) ) )
		: '';

	if ( '' === $deadline ) {
		delete_post_meta( $post_id, $meta_keys['deadline'] );
	} else {
		update_post_meta( $post_id, $meta_keys['deadline'], $deadline );
	}

	$intro = isset( $_POST['rytkoset_event_feedback_intro'] )
		? rytkoset_theme_sanitize_event_feedback_text( wp_unslash( $_POST['rytkoset_event_feedback_intro'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in rytkoset_theme_sanitize_event_feedback_text().
		: '';

	if ( '' === $intro ) {
		delete_post_meta( $post_id, $meta_keys['intro'] );
	} else {
		update_post_meta( $post_id, $meta_keys['intro'], $intro );
	}

	// Checkbox: present means notify organizers on new responses (opt-in, default off).
	if ( isset( $_POST['rytkoset_event_feedback_notify_organizers'] )
		&& 'yes' === sanitize_text_field( wp_unslash( $_POST['rytkoset_event_feedback_notify_organizers'] ) ) ) {
		update_post_meta( $post_id, $meta_keys['notify_organizers'], 'yes' );
	} else {
		delete_post_meta( $post_id, $meta_keys['notify_organizers'] );
	}
}
add_action( 'save_post_rytkoset_event', 'rytkoset_theme_save_event_feedback_settings' );

/* -----------------------------------------------------------------------
 * Feedback response CPT (anonymous by design — see docs/event-feedback.md).
 * --------------------------------------------------------------------- */

/**
 * Returns meta keys used for a feedback response.
 *
 * @return array<string, string>
 */
function rytkoset_theme_get_event_feedback_response_meta_keys() {
	return array(
		'event_id' => '_rytkoset_feedback_event_id',
		'rating'   => '_rytkoset_feedback_rating',
		'well'     => '_rytkoset_feedback_well',
		'improve'  => '_rytkoset_feedback_improve',
		'wishes'   => '_rytkoset_feedback_wishes',
	);
}

/**
 * Registers the anonymous feedback response CPT.
 *
 * Deliberately shares its capability_type with `event_registration`
 * (`rytkoset_theme_get_event_registration_capability_type()`), so
 * `event_organizer`/`administrator` already have the required capabilities —
 * no role/capability-version bump needed. `show_ui` is false: there is no
 * generic post-list screen, only the dedicated aggregate admin page below.
 */
function rytkoset_theme_register_event_feedback_response_cpt() {
	$args = array(
		'labels'              => array(
			'name'          => __( 'Tapahtumapalautteet', 'rytkoset-theme' ),
			'singular_name' => __( 'Tapahtumapalaute', 'rytkoset-theme' ),
		),
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_ui'             => false,
		'show_in_menu'        => false,
		'show_in_admin_bar'   => false,
		'show_in_nav_menus'   => false,
		'show_in_rest'        => false,
		'query_var'           => false,
		'rewrite'             => false,
		'has_archive'         => false,
		'hierarchical'        => false,
		'supports'            => false,
		'capability_type'     => rytkoset_theme_get_event_registration_capability_type(),
		'map_meta_cap'        => true,
	);

	register_post_type( 'event_feedback', $args );
}
add_action( 'init', 'rytkoset_theme_register_event_feedback_response_cpt' );

/**
 * Checks whether a submitted rating value is within the accepted 1–5 range.
 *
 * @param mixed $rating Raw rating value.
 * @return bool
 */
function rytkoset_theme_is_valid_event_feedback_rating( $rating ) {
	$rating = absint( $rating );

	return $rating >= 1 && $rating <= 5;
}

/* -----------------------------------------------------------------------
 * Recipient eligibility (#666).
 *
 * #665 already built the shared "active participant" audience for exactly
 * this purpose (`rytkoset_theme_filter_active_event_participants()` in
 * inc/event-participants-admin.php, already used by
 * `rytkoset_theme_get_event_messaging_recipients()` — see that function's own
 * comment: "This same trimmed set is the safe base for a future feedback
 * request."). Reused as-is rather than maintaining a second, feedback-specific
 * definition of "active": a cancelled free registration or a cancelled/
 * refunded/failed order is excluded; pending/on-hold orders and non-cancelled
 * free registrations are kept.
 * --------------------------------------------------------------------- */

/**
 * Returns deduplicated feedback-request recipients for an event, with a
 * three-way breakdown for the admin preview (participant rows, unique
 * addresses, rows without a usable address).
 *
 * @param int $event_id Event post ID.
 * @return array{recipients: array<string, array{email: string, name: string, event_title: string}>, participant_row_count: int, no_address_count: int}
 */
function rytkoset_theme_get_event_feedback_recipients( $event_id ) {
	$event_id = absint( $event_id );
	$empty    = array(
		'recipients'            => array(),
		'participant_row_count' => 0,
		'no_address_count'      => 0,
	);

	if ( $event_id <= 0 || ! function_exists( 'rytkoset_theme_get_event_participants' ) ) {
		return $empty;
	}

	$rows = rytkoset_theme_get_event_participants( $event_id, '' );

	if ( function_exists( 'rytkoset_theme_filter_active_event_participants' ) ) {
		$rows = rytkoset_theme_filter_active_event_participants( $rows );
	}

	$result = function_exists( 'rytkoset_theme_get_event_messaging_recipients' )
		? rytkoset_theme_get_event_messaging_recipients( $event_id, '' )
		: array(
			'recipients' => array(),
			'skipped'    => 0,
		);

	return array(
		'recipients'            => $result['recipients'],
		'participant_row_count' => count( $rows ),
		'no_address_count'      => (int) ( $result['skipped'] ?? 0 ),
	);
}

/* -----------------------------------------------------------------------
 * Public route: /palaute/{event_id}/
 * --------------------------------------------------------------------- */

/**
 * Returns the public query variable used by the feedback route.
 *
 * @return string
 */
function rytkoset_theme_get_event_feedback_query_var() {
	return 'rytkoset_event_feedback_id';
}

/**
 * Returns the public feedback route URL slug.
 *
 * @return string
 */
function rytkoset_theme_get_event_feedback_slug() {
	return 'palaute';
}

/**
 * Registers the public feedback query variable.
 *
 * @param array<int, string> $vars Public WordPress query variables.
 * @return array<int, string>
 */
function rytkoset_theme_register_event_feedback_query_var( $vars ) {
	$vars[] = rytkoset_theme_get_event_feedback_query_var();

	return array_values( array_unique( $vars ) );
}
add_filter( 'query_vars', 'rytkoset_theme_register_event_feedback_query_var' );

/**
 * Registers the public `/palaute/{event_id}/` rewrite rule.
 */
function rytkoset_theme_register_event_feedback_rewrite_rule() {
	$slug      = preg_quote( rytkoset_theme_get_event_feedback_slug(), '/' );
	$query_var = rytkoset_theme_get_event_feedback_query_var();

	add_rewrite_rule(
		'^' . $slug . '/([0-9]+)/?$',
		'index.php?' . $query_var . '=$matches[1]',
		'top'
	);
}
add_action( 'init', 'rytkoset_theme_register_event_feedback_rewrite_rule', 20 );

/**
 * Checks whether the current request is the public feedback route.
 *
 * @return bool
 */
function rytkoset_theme_is_event_feedback_request() {
	return absint( get_query_var( rytkoset_theme_get_event_feedback_query_var(), 0 ) ) > 0;
}

/**
 * Rewrite-flush guard value, versioned by query var + slug.
 *
 * @return string
 */
function rytkoset_theme_get_event_feedback_rewrite_version() {
	return rytkoset_theme_get_event_feedback_query_var() . ':' . rytkoset_theme_get_event_feedback_slug() . ':v1';
}

/**
 * Checks whether the feedback route already exists in stored rewrite rules.
 *
 * @return bool
 */
function rytkoset_theme_event_feedback_rewrite_rules_exist() {
	$rules = get_option( 'rewrite_rules', array() );

	if ( ! is_array( $rules ) ) {
		return false;
	}

	$slug = rytkoset_theme_get_event_feedback_slug();

	foreach ( array_keys( $rules ) as $regex ) {
		if ( 0 === strpos( ltrim( (string) $regex, '^' ), $slug . '/' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Flushes rewrite rules once when the feedback endpoint is missing (existing installs).
 */
function rytkoset_theme_maybe_flush_event_feedback_rewrite_rules() {
	if (
		rytkoset_theme_get_event_feedback_rewrite_version() === get_option( 'rytkoset_theme_event_feedback_rewrite_flushed' )
		&& rytkoset_theme_event_feedback_rewrite_rules_exist()
	) {
		return;
	}

	flush_rewrite_rules( false );
	update_option( 'rytkoset_theme_event_feedback_rewrite_flushed', rytkoset_theme_get_event_feedback_rewrite_version() );
}
add_action( 'init', 'rytkoset_theme_maybe_flush_event_feedback_rewrite_rules', 99 );

/**
 * Flushes rewrite rules on theme activation.
 */
function rytkoset_theme_flush_event_feedback_rewrite_rules_on_activation() {
	delete_option( 'rytkoset_theme_event_feedback_rewrite_flushed' );
	flush_rewrite_rules( false );
}
add_action( 'after_switch_theme', 'rytkoset_theme_flush_event_feedback_rewrite_rules_on_activation' );

/**
 * Prevents indexing of the public feedback route (bare, guessable event ID; no
 * content value to index — see docs/event-feedback.md for the security note).
 *
 * @param array<string, bool> $robots Robots directives.
 * @return array<string, bool>
 */
function rytkoset_theme_event_feedback_robots( $robots ) {
	if ( rytkoset_theme_is_event_feedback_request() ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
	}

	return $robots;
}
add_filter( 'wp_robots', 'rytkoset_theme_event_feedback_robots' );

/**
 * Prevents Rank Math from indexing the public feedback route.
 *
 * @param array<string, string> $robots Rank Math robots directives.
 * @return array<string, string>
 */
function rytkoset_theme_event_feedback_rank_math_robots( $robots ) {
	if ( rytkoset_theme_is_event_feedback_request() ) {
		$robots['index']  = 'noindex';
		$robots['follow'] = 'nofollow';
	}

	return $robots;
}
add_filter( 'rank_math/frontend/robots', 'rytkoset_theme_event_feedback_rank_math_robots' );

/**
 * Returns the document title for the current public feedback request.
 *
 * The route has no queried object, so both WordPress and Rank Math produced an
 * empty `<title>` for it. That is a WCAG 2.4.2 (Page Titled) failure and leaves
 * the browser tab unidentifiable, which matters here because visitors arrive
 * straight from an email link.
 *
 * @return string Title, or an empty string when this is not a feedback request.
 */
function rytkoset_theme_get_event_feedback_document_title() {
	if ( ! rytkoset_theme_is_event_feedback_request() ) {
		return '';
	}

	$event_id = absint( get_query_var( rytkoset_theme_get_event_feedback_query_var(), 0 ) );

	if ( ! rytkoset_theme_can_access_event_feedback( $event_id ) ) {
		return '';
	}

	return sprintf(
		/* translators: %s: event title. */
		__( 'Palaute: %s', 'rytkoset-theme' ),
		get_the_title( $event_id )
	);
}

/**
 * Sets the WordPress document title for the public feedback route.
 *
 * @param array<string, string> $parts Document title parts.
 * @return array<string, string>
 */
function rytkoset_theme_event_feedback_document_title( $parts ) {
	$title = rytkoset_theme_get_event_feedback_document_title();

	if ( '' !== $title ) {
		$parts['title'] = $title;
	}

	return $parts;
}
add_filter( 'document_title_parts', 'rytkoset_theme_event_feedback_document_title' );

/**
 * Sets the Rank Math document title for the public feedback route.
 *
 * Rank Math replaces the core title output where it is active, so the same
 * title has to be supplied through its own filter as well.
 *
 * @param string $title Rank Math title.
 * @return string
 */
function rytkoset_theme_event_feedback_rank_math_title( $title ) {
	$feedback_title = rytkoset_theme_get_event_feedback_document_title();

	return '' !== $feedback_title ? $feedback_title : $title;
}
add_filter( 'rank_math/frontend/title', 'rytkoset_theme_event_feedback_rank_math_title' );

/**
 * Returns an event's public feedback survey URL.
 *
 * @param int $event_id Event post ID.
 * @return string
 */
function rytkoset_theme_get_event_feedback_public_url( $event_id ) {
	$event_id = absint( $event_id );

	if ( $event_id <= 0 ) {
		return '';
	}

	return home_url( '/' . rytkoset_theme_get_event_feedback_slug() . '/' . $event_id . '/' );
}

/* -----------------------------------------------------------------------
 * Public form: rate limiting, rendering, submission handling.
 * --------------------------------------------------------------------- */

/**
 * Maximum feedback submissions allowed per IP within the rolling window.
 *
 * @return int
 */
function rytkoset_theme_get_event_feedback_rate_limit() {
	return (int) apply_filters( 'rytkoset_theme_event_feedback_rate_limit', 5 );
}

/**
 * Rolling window (seconds) for the per-IP feedback submission rate limit.
 *
 * @return int
 */
function rytkoset_theme_get_event_feedback_rate_limit_window() {
	return (int) apply_filters( 'rytkoset_theme_event_feedback_rate_limit_window', 10 * MINUTE_IN_SECONDS );
}

/**
 * Whether the current client IP has exceeded the feedback submission rate limit.
 *
 * Own transient key/filters, deliberately not shared with the free-registration
 * rate limiter in inc/event-registrations.php (different abuse surface). Reuses
 * that file's `rytkoset_theme_get_event_registration_client_ip()` IP resolver.
 *
 * @return bool True when the submission should be blocked.
 */
function rytkoset_theme_event_feedback_is_rate_limited() {
	$ip = rytkoset_theme_get_event_registration_client_ip();

	if ( '' === $ip ) {
		return false;
	}

	$limit  = rytkoset_theme_get_event_feedback_rate_limit();
	$window = rytkoset_theme_get_event_feedback_rate_limit_window();

	if ( $limit <= 0 || $window <= 0 ) {
		return false;
	}

	$key  = 'rytkoset_evt_fb_rl_' . md5( $ip );
	$now  = time();
	$hits = get_transient( $key );
	$hits = is_array( $hits )
		? array_values(
			array_filter(
				$hits,
				static function ( $timestamp ) use ( $now, $window ) {
					return ( $now - (int) $timestamp ) < $window;
				}
			)
		)
		: array();

	if ( count( $hits ) >= $limit ) {
		return true;
	}

	$hits[] = $now;
	set_transient( $key, $hits, $window );

	return false;
}

/**
 * Returns the nonce action used by the public feedback submission form.
 *
 * @return string
 */
function rytkoset_theme_get_event_feedback_submit_nonce_action() {
	return 'rytkoset_submit_event_feedback';
}

/**
 * Returns the server-side signature part of a feedback form token (#751).
 *
 * @param int    $event_id Event post ID.
 * @param string $random   Random part of the token.
 * @param string $day      UTC day the form was rendered, Ymd.
 * @return string 16 lowercase hex characters.
 */
function rytkoset_theme_sign_event_feedback_submission_token( $event_id, $random, $day ) {
	return substr( wp_hash( 'rytkoset_event_feedback|' . absint( $event_id ) . '|' . $random . '|' . $day, 'nonce' ), 0, 16 );
}

/**
 * Returns how many days a rendered feedback form token stays valid (#751).
 *
 * @return int
 */
function rytkoset_theme_get_event_feedback_token_valid_days() {
	return 2;
}

/**
 * Creates a signed one-time token for a rendered feedback form.
 *
 * The token is not tied to a person, session or response. It makes one rendered
 * form idempotent when a browser sends the same POST more than once, and its
 * signature (#751) lets the server reject made-up tokens before anything is stored.
 * Format: 16 random letters and digits followed by a 16-character signature over
 * the event ID, the random part and the UTC day.
 *
 * @param int $event_id Event post ID.
 * @return string 32 characters matching [A-Za-z0-9].
 */
function rytkoset_theme_create_event_feedback_submission_token( $event_id ) {
	$random = wp_generate_password( 16, false, false );

	return $random . rytkoset_theme_sign_event_feedback_submission_token( $event_id, $random, gmdate( 'Ymd' ) );
}

/**
 * Checks that a feedback token was issued by this site for this event recently (#751).
 *
 * @param int    $event_id Event post ID.
 * @param string $token    Submitted token.
 * @return bool
 */
function rytkoset_theme_event_feedback_submission_token_is_valid( $event_id, $token ) {
	$event_id = absint( $event_id );
	$token    = (string) $token;

	if ( $event_id <= 0 || 1 !== preg_match( '/^[A-Za-z0-9]{16}[a-f0-9]{16}$/', $token ) ) {
		return false;
	}

	$random    = substr( $token, 0, 16 );
	$signature = substr( $token, 16 );
	$now       = time();

	for ( $offset = 0; $offset <= rytkoset_theme_get_event_feedback_token_valid_days(); $offset++ ) {
		$day = gmdate( 'Ymd', $now - ( $offset * DAY_IN_SECONDS ) );

		if ( hash_equals( rytkoset_theme_sign_event_feedback_submission_token( $event_id, $random, $day ), $signature ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Returns the option name used to claim a feedback submission token.
 *
 * Hashing keeps the random form token out of the options table while the event
 * ID prevents an otherwise valid token from being replayed for another event.
 *
 * @param int    $event_id Event post ID.
 * @param string $token    Submitted one-time token.
 * @return string
 */
function rytkoset_theme_get_event_feedback_submission_option_name( $event_id, $token ) {
	return 'rytkoset_evt_fb_once_' . hash( 'sha256', absint( $event_id ) . '|' . $token );
}

/**
 * Atomically claims a feedback form's one-time submission token.
 *
 * add_option() is not atomic (its INSERT overwrites a duplicate key), so the claim
 * uses `INSERT IGNORE` on the unique option_name index, like WordPress core's
 * upgrader lock: only one of two concurrent requests can insert the row (#751).
 * An expired claim is taken over with a compare-and-swap UPDATE. The claim
 * outlives the token's validity window, so a valid token cannot be replayed after
 * its claim expires. The short-lived marker contains no response content or
 * visitor identifier.
 *
 * @param int    $event_id Event post ID.
 * @param string $token    Submitted one-time token.
 * @return bool|null True on success, false for a used or invalid token, null on database error.
 */
function rytkoset_theme_claim_event_feedback_submission( $event_id, $token ) {
	global $wpdb;

	$event_id = absint( $event_id );
	$token    = sanitize_text_field( $token );

	if ( ! rytkoset_theme_event_feedback_submission_token_is_valid( $event_id, $token ) ) {
		return false;
	}

	$option_name = rytkoset_theme_get_event_feedback_submission_option_name( $event_id, $token );
	$expires_at  = (string) ( time() + ( ( rytkoset_theme_get_event_feedback_token_valid_days() + 2 ) * DAY_IN_SECONDS ) );

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
	$claimed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'off' ) /* LOCK */", $option_name, $expires_at ) );

	wp_cache_delete( $option_name, 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	if ( false === $claimed ) {
		return null;
	}

	if ( 0 === $claimed ) {
		$previous_expiry = (string) get_option( $option_name, '' );

		if ( is_numeric( $previous_expiry ) && (int) $previous_expiry <= time() ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
			$claimed = $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s /* LOCK */", $expires_at, $option_name, $previous_expiry ) );

			wp_cache_delete( $option_name, 'options' );
		}
	}

	return false === $claimed ? null : $claimed > 0;
}

/**
 * Returns the daily cron hook that removes expired feedback claims (#751).
 *
 * @return string
 */
function rytkoset_theme_get_event_feedback_claim_cleanup_cron_hook() {
	return 'rytkoset_cleanup_event_feedback_submissions';
}

/**
 * Removes expired feedback submission claims in one daily batch (#751).
 *
 * Replaces the earlier per-claim single cron event, which made the `cron` option
 * grow with every accepted submission.
 *
 * @return int Number of claims removed.
 */
function rytkoset_theme_cleanup_expired_event_feedback_claims() {
	global $wpdb;

	$names = $wpdb->get_col(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
			"SELECT option_name FROM `{$wpdb->options}` WHERE option_name LIKE %s AND CAST( option_value AS UNSIGNED ) <= %d LIMIT 1000",
			$wpdb->esc_like( 'rytkoset_evt_fb_once_' ) . '%',
			time()
		)
	);

	$removed = 0;

	foreach ( (array) $names as $name ) {
		if ( 0 === strpos( (string) $name, 'rytkoset_evt_fb_once_' ) && delete_option( (string) $name ) ) {
			++$removed;
		}
	}

	return $removed;
}
add_action( 'rytkoset_cleanup_event_feedback_submissions', 'rytkoset_theme_cleanup_expired_event_feedback_claims' );

/**
 * Schedules the daily feedback claim cleanup (#751).
 *
 * @return void
 */
function rytkoset_theme_ensure_event_feedback_claim_cleanup_scheduled() {
	$hook = rytkoset_theme_get_event_feedback_claim_cleanup_cron_hook();

	if ( ! wp_next_scheduled( $hook ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', $hook );
	}
}
add_action( 'init', 'rytkoset_theme_ensure_event_feedback_claim_cleanup_scheduled' );

/**
 * Clears the daily feedback claim cleanup when the theme is switched (#751).
 *
 * @return void
 */
function rytkoset_theme_clear_event_feedback_claim_cleanup_cron() {
	wp_clear_scheduled_hook( rytkoset_theme_get_event_feedback_claim_cleanup_cron_hook() );
}
add_action( 'switch_theme', 'rytkoset_theme_clear_event_feedback_claim_cleanup_cron' );

/**
 * Removes one expired feedback submission marker.
 *
 * Kept for the single cron events scheduled before #751 replaced them with the
 * daily batch cleanup, so those already queued events still finish cleanly.
 *
 * @param string $option_name Claimed option name passed by WP-Cron.
 */
function rytkoset_theme_cleanup_event_feedback_submission( $option_name ) {
	$option_name = sanitize_key( $option_name );

	if ( 0 !== strpos( $option_name, 'rytkoset_evt_fb_once_' ) ) {
		return;
	}

	$expires_at = (int) get_option( $option_name, 0 );

	if ( $expires_at <= time() ) {
		delete_option( $option_name );
	}
}
add_action( 'rytkoset_cleanup_event_feedback_submission', 'rytkoset_theme_cleanup_event_feedback_submission' );

/**
 * Returns the 1–5 rating scale labels shown on the public feedback form.
 *
 * Presentation only: the stored response is still the plain integer, so
 * changing a label never affects saved responses, the average rating or the
 * admin summary.
 *
 * @return array<int, string>
 */
function rytkoset_theme_get_event_feedback_rating_labels() {
	return array(
		1 => __( 'Heikko', 'rytkoset-theme' ),
		2 => __( 'Välttävä', 'rytkoset-theme' ),
		3 => __( 'Hyvä', 'rytkoset-theme' ),
		4 => __( 'Kiitettävä', 'rytkoset-theme' ),
		5 => __( 'Erinomainen', 'rytkoset-theme' ),
	);
}

/**
 * Returns the free-text questions rendered on the public feedback form.
 *
 * The `name` values are the ones the submit handler reads, so this list is the
 * single source of truth for the three optional textareas.
 *
 * @return array<int, array<string, string>>
 */
function rytkoset_theme_get_event_feedback_text_questions() {
	return array(
		array(
			'name'        => 'feedback_well',
			'slug'        => 'well',
			'label'       => __( 'Mikä onnistui hyvin?', 'rytkoset-theme' ),
			'placeholder' => __( 'Esimerkiksi aikataulu, järjestelyt, ohjelma tai tarjoilu.', 'rytkoset-theme' ),
		),
		array(
			'name'        => 'feedback_improve',
			'slug'        => 'improve',
			'label'       => __( 'Mitä voisimme parantaa?', 'rytkoset-theme' ),
			'placeholder' => __( 'Kerro rehellisesti. Myös pienet havainnot auttavat.', 'rytkoset-theme' ),
		),
		array(
			'name'        => 'feedback_wishes',
			'slug'        => 'wishes',
			'label'       => __( 'Toiveita tuleviin tapahtumiin', 'rytkoset-theme' ),
			'placeholder' => __( 'Millaisia tapahtumia toivoisit jatkossa?', 'rytkoset-theme' ),
		),
	);
}

/**
 * Renders the public feedback response form.
 *
 * @param int    $event_id   Event post ID.
 * @param string $error_code Error code from the previous submission, if any.
 *                           Only `arvio` marks a field: the other codes are
 *                           form-level and are shown in the alert above.
 */
function rytkoset_theme_render_event_feedback_form( $event_id, $error_code = '' ) {
	$event_id      = absint( $event_id );
	$max           = rytkoset_theme_get_event_feedback_text_max_length();
	$id_base       = 'event-feedback-' . $event_id;
	$labels        = rytkoset_theme_get_event_feedback_rating_labels();
	$questions     = rytkoset_theme_get_event_feedback_text_questions();
	$rating_failed = ( 'arvio' === $error_code );
	$rating_help   = $id_base . '-rating-help';
	$submit_token  = rytkoset_theme_create_event_feedback_submission_token( $event_id );
	?>
	<form method="post" action="<?php echo esc_url( rytkoset_theme_get_event_feedback_public_url( $event_id ) ); ?>" class="event-feedback-form">
		<input type="hidden" name="rytkoset_event_feedback_submit" value="1" />
		<input type="hidden" name="rytkoset_event_feedback_submission_token" value="<?php echo esc_attr( $submit_token ); ?>" />
		<input type="text" name="feedback_website" value="" autocomplete="off" tabindex="-1" aria-hidden="true" style="display:none" />
		<?php wp_nonce_field( rytkoset_theme_get_event_feedback_submit_nonce_action(), 'rytkoset_event_feedback_submit_nonce' ); ?>

		<fieldset class="event-feedback-q event-feedback-q--rating<?php echo $rating_failed ? ' is-error' : ''; ?>">
			<legend class="event-feedback-q__legend">
				<span><?php esc_html_e( 'Kokonaisarvio tapahtumasta', 'rytkoset-theme' ); ?></span>
				<span class="event-feedback-q__req"><?php esc_html_e( 'Pakollinen', 'rytkoset-theme' ); ?></span>
			</legend>
			<p class="event-feedback-q__help" id="<?php echo esc_attr( $rating_help ); ?>">
				<?php esc_html_e( 'Valitse arvosana asteikolla 1–5.', 'rytkoset-theme' ); ?>
			</p>
			<div class="event-feedback-scale">
				<?php foreach ( $labels as $value => $label ) : ?>
					<?php $option_id = $id_base . '-rating-' . (int) $value; ?>
					<input
						type="radio"
						name="feedback_rating"
						id="<?php echo esc_attr( $option_id ); ?>"
						value="<?php echo esc_attr( (string) $value ); ?>"
						aria-describedby="<?php echo esc_attr( $rating_help ); ?>"
						<?php echo $rating_failed ? 'aria-invalid="true" ' : ''; ?>
						required
					/>
					<label for="<?php echo esc_attr( $option_id ); ?>">
						<b><?php echo esc_html( (string) $value ); ?></b>
						<em><?php echo esc_html( $label ); ?></em>
					</label>
				<?php endforeach; ?>
			</div>
			<p class="event-feedback-scale__ends">
				<span><?php esc_html_e( 'En suosittelisi', 'rytkoset-theme' ); ?></span>
				<span><?php esc_html_e( 'Suosittelen lämpimästi', 'rytkoset-theme' ); ?></span>
			</p>
			<?php if ( $rating_failed ) : ?>
				<p class="event-feedback-q__error"><?php esc_html_e( 'Valitse kokonaisarvio ennen lähettämistä.', 'rytkoset-theme' ); ?></p>
			<?php endif; ?>
		</fieldset>

		<?php foreach ( $questions as $question ) : ?>
			<?php
			$field_id = $id_base . '-' . $question['slug'];
			$limit_id = $field_id . '-limit';
			?>
			<div class="event-feedback-q">
				<label class="event-feedback-q__legend" for="<?php echo esc_attr( $field_id ); ?>">
					<span><?php echo esc_html( $question['label'] ); ?></span>
					<span class="event-feedback-q__opt"><?php esc_html_e( 'Vapaaehtoinen', 'rytkoset-theme' ); ?></span>
				</label>
				<textarea
					id="<?php echo esc_attr( $field_id ); ?>"
					name="<?php echo esc_attr( $question['name'] ); ?>"
					rows="4"
					maxlength="<?php echo esc_attr( (string) $max ); ?>"
					placeholder="<?php echo esc_attr( $question['placeholder'] ); ?>"
					aria-describedby="<?php echo esc_attr( $limit_id ); ?>"
				></textarea>
				<p class="event-feedback-count">
					<span class="screen-reader-text" id="<?php echo esc_attr( $limit_id ); ?>">
						<?php
						printf(
							/* translators: %d: maximum number of characters allowed in the answer. */
							esc_html__( 'Enintään %d merkkiä.', 'rytkoset-theme' ),
							(int) $max
						);
						?>
					</span>
					<span aria-hidden="true"><span data-feedback-count-current="">0</span>/<?php echo esc_html( (string) $max ); ?></span>
				</p>
			</div>
		<?php endforeach; ?>

		<div class="event-feedback-note">
			<?php echo rytkoset_theme_inline_icon( 'shield-check', 'ui' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitoitu SVG teeman omasta ikonikansiosta. ?>
			<p>
				<strong><?php esc_html_e( 'Vastauksesi on anonyymi.', 'rytkoset-theme' ); ?></strong>
				<?php esc_html_e( 'Älä kirjoita vastauksiisi omia tai muiden terveystietoja tai muita arkaluonteisia henkilötietoja.', 'rytkoset-theme' ); ?>
				<?php
				$privacy_url = get_privacy_policy_url();

				if ( $privacy_url ) {
					printf(
						wp_kses(
							/* translators: %s: link to the privacy policy page */
							__( 'Lue lisää <a href="%s">tietosuojaselosteesta</a>.', 'rytkoset-theme' ),
							array( 'a' => array( 'href' => true ) )
						),
						esc_url( $privacy_url )
					);
				}
				?>
			</p>
		</div>

		<div class="event-feedback-actions">
			<button
				type="submit"
				class="event-feedback-submit"
				data-submitting-label="<?php esc_attr_e( 'Lähetetään…', 'rytkoset-theme' ); ?>"
				data-submitting-status="<?php esc_attr_e( 'Palautetta lähetetään.', 'rytkoset-theme' ); ?>"
			>
				<span data-feedback-submit-label><?php esc_html_e( 'Lähetä palaute', 'rytkoset-theme' ); ?></span>
				<?php echo rytkoset_theme_inline_icon( 'arrow-right', 'ui' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitoitu SVG teeman omasta ikonikansiosta. ?>
			</button>
			<span class="screen-reader-text" data-feedback-submit-status aria-live="polite"></span>
			<p class="event-feedback-actions__note"><?php esc_html_e( 'Emme kysy nimeäsi emmekä yhteystietojasi.', 'rytkoset-theme' ); ?></p>
		</div>
	</form>
	<?php
}

/**
 * Notifies event organizers about a new feedback response, when enabled.
 *
 * Opt-in via `rytkoset_theme_event_feedback_notifies_organizers()`. Recipients
 * come from the event's existing organizer notification field — an empty
 * field means no email is sent, with deliberately no `admin_email` fallback
 * (same rule as the registration/order organizer notifications). The message
 * carries only the anonymous response content (rating + any free-text
 * answers) plus a link to the admin summary; there is no participant identity
 * to leak. Independent of the main submission flow: a failed or skipped
 * notification must never affect the visitor's redirect.
 *
 * @param int    $event_id Event post ID.
 * @param int    $rating   Submitted 1–5 rating.
 * @param string $well     "Mikä onnistui hyvin?" answer.
 * @param string $improve  "Mitä voisimme parantaa?" answer.
 * @param string $wishes   "Toiveita tuleviin tapahtumiin" answer.
 * @return bool Whether WordPress accepted the email for sending.
 */
function rytkoset_theme_send_event_feedback_organizer_notification( $event_id, $rating, $well, $improve, $wishes ) {
	$event_id = absint( $event_id );

	if ( $event_id <= 0 || ! rytkoset_theme_event_feedback_notifies_organizers( $event_id ) ) {
		return false;
	}

	$recipients = rytkoset_theme_get_event_organizer_notification_recipients( $event_id );

	if ( empty( $recipients ) || ! rytkoset_theme_reserve_event_feedback_notification( $event_id ) ) {
		return false;
	}

	$event_title       = get_the_title( $event_id );
	$event_title       = '' !== $event_title ? $event_title : __( 'Tapahtuma', 'rytkoset-theme' );
	$event_title_plain = wp_specialchars_decode( $event_title, ENT_QUOTES );

	$subject = sprintf(
		/* translators: %s: event title. */
		__( 'Uusi palautevastaus: %s', 'rytkoset-theme' ),
		$event_title_plain
	);

	$lines = array(
		__( 'Tapahtumaan on tullut uusi, anonyymi palautevastaus.', 'rytkoset-theme' ),
		'',
		sprintf(
			/* translators: %s: event title. */
			__( 'Tapahtuma: %s', 'rytkoset-theme' ),
			$event_title_plain
		),
		sprintf(
			/* translators: %d: rating 1-5. */
			__( 'Kokonaisarvio: %d / 5', 'rytkoset-theme' ),
			absint( $rating )
		),
	);

	$texts = array(
		__( 'Mikä onnistui hyvin?', 'rytkoset-theme' )    => trim( (string) $well ),
		__( 'Mitä voisimme parantaa?', 'rytkoset-theme' ) => trim( (string) $improve ),
		__( 'Toiveita tuleviin tapahtumiin', 'rytkoset-theme' ) => trim( (string) $wishes ),
	);

	foreach ( $texts as $label => $value ) {
		if ( '' !== $value ) {
			$lines[] = '';
			$lines[] = $label . ':';
			$lines[] = $value;
		}
	}

	$lines[] = '';
	$lines[] = __( 'Kaikki vastaukset tapahtumalle:', 'rytkoset-theme' );
	$lines[] = add_query_arg(
		array(
			'post_type' => 'rytkoset_event',
			'page'      => 'rytkoset-event-feedback',
			'event_id'  => $event_id,
		),
		admin_url( 'edit.php' )
	);

	return wp_mail(
		$recipients,
		$subject,
		implode( "\n", $lines ),
		array( 'Content-Type: text/plain; charset=UTF-8' )
	);
}

/**
 * Returns how many organizer feedback notifications one event may send per day (#751).
 *
 * @return int
 */
function rytkoset_theme_get_event_feedback_notification_daily_limit() {
	/**
	 * Filters the daily cap of organizer feedback notifications per event.
	 *
	 * @param int $limit Notifications per event per rolling 24 hours. Default 10.
	 */
	return max( 0, (int) apply_filters( 'rytkoset_theme_event_feedback_notification_daily_limit', 10 ) );
}

/**
 * Reserves one organizer notification slot for an event within the daily cap (#751).
 *
 * Responses above the cap are still stored and visible in the admin; only the
 * email is skipped, so a flood of submissions cannot exhaust the shared mail limit.
 * The slot is reserved atomically (rytkoset_theme_reserve_rolling_quota()).
 *
 * @param int $event_id Event post ID.
 * @return bool True when a notification may be sent.
 */
function rytkoset_theme_reserve_event_feedback_notification( $event_id ) {
	return rytkoset_theme_reserve_rolling_quota(
		'evt_fb_notify_' . absint( $event_id ),
		rytkoset_theme_get_event_feedback_notification_daily_limit(),
		DAY_IN_SECONDS
	);
}

/**
 * Handles a public feedback form submission and redirects (PRG).
 *
 * Deliberately anonymous: no name, email, user, registration, order or IP
 * meta is ever written for a feedback response.
 *
 * @param int $event_id Event post ID.
 */
function rytkoset_theme_handle_event_feedback_submission( $event_id ) {
	$website = isset( $_POST['feedback_website'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Honeypot is intentionally checked before other validation.
		? trim( sanitize_text_field( wp_unslash( $_POST['feedback_website'] ) ) )
		: '';

	if ( '' !== $website ) {
		wp_safe_redirect( rytkoset_theme_get_event_feedback_public_url( $event_id ) );
		exit;
	}

	if (
		! isset( $_POST['rytkoset_event_feedback_submit_nonce'] )
		|| ! wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_POST['rytkoset_event_feedback_submit_nonce'] ) ),
			rytkoset_theme_get_event_feedback_submit_nonce_action()
		)
	) {
		wp_safe_redirect( add_query_arg( array( 'palaute_virhe' => 'nonce' ), rytkoset_theme_get_event_feedback_public_url( $event_id ) ) );
		exit;
	}

	if ( ! rytkoset_theme_can_access_event_feedback( $event_id ) || ! rytkoset_theme_event_feedback_survey_is_open( $event_id ) ) {
		wp_safe_redirect( add_query_arg( array( 'palaute_virhe' => 'suljettu' ), rytkoset_theme_get_event_feedback_public_url( $event_id ) ) );
		exit;
	}

	// Checked before save: a bot bypassing the honeypot could otherwise submit
	// the public form repeatedly and create unbounded database writes.
	if ( rytkoset_theme_event_feedback_is_rate_limited() ) {
		wp_safe_redirect( add_query_arg( array( 'palaute_virhe' => 'raja' ), rytkoset_theme_get_event_feedback_public_url( $event_id ) ) );
		exit;
	}

	$rating = isset( $_POST['feedback_rating'] ) ? absint( wp_unslash( $_POST['feedback_rating'] ) ) : 0;

	if ( ! rytkoset_theme_is_valid_event_feedback_rating( $rating ) ) {
		wp_safe_redirect( add_query_arg( array( 'palaute_virhe' => 'arvio' ), rytkoset_theme_get_event_feedback_public_url( $event_id ) ) );
		exit;
	}

	$submission_token = isset( $_POST['rytkoset_event_feedback_submission_token'] )
		? sanitize_text_field( wp_unslash( $_POST['rytkoset_event_feedback_submission_token'] ) )
		: '';

	// An unsigned, foreign or expired token never reaches the claim (#751): only a form
	// rendered by this site for this event in the last days can store a response.
	if ( ! rytkoset_theme_event_feedback_submission_token_is_valid( $event_id, $submission_token ) ) {
		wp_safe_redirect( add_query_arg( array( 'palaute_virhe' => 'istunto' ), rytkoset_theme_get_event_feedback_public_url( $event_id ) ) );
		exit;
	}

	$meta_keys = rytkoset_theme_get_event_feedback_response_meta_keys();
	$well      = isset( $_POST['feedback_well'] ) ? rytkoset_theme_sanitize_event_feedback_text( wp_unslash( $_POST['feedback_well'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in rytkoset_theme_sanitize_event_feedback_text().
	$improve   = isset( $_POST['feedback_improve'] ) ? rytkoset_theme_sanitize_event_feedback_text( wp_unslash( $_POST['feedback_improve'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in rytkoset_theme_sanitize_event_feedback_text().
	$wishes    = isset( $_POST['feedback_wishes'] ) ? rytkoset_theme_sanitize_event_feedback_text( wp_unslash( $_POST['feedback_wishes'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in rytkoset_theme_sanitize_event_feedback_text().

	$meta_input = array(
		$meta_keys['event_id'] => $event_id,
		$meta_keys['rating']   => $rating,
	);

	if ( '' !== $well ) {
		$meta_input[ $meta_keys['well'] ] = $well;
	}

	if ( '' !== $improve ) {
		$meta_input[ $meta_keys['improve'] ] = $improve;
	}

	if ( '' !== $wishes ) {
		$meta_input[ $meta_keys['wishes'] ] = $wishes;
	}

	$claimed = rytkoset_theme_claim_event_feedback_submission( $event_id, $submission_token );

	if ( true !== $claimed ) {
		$feedback = null === $claimed ? array( 'palaute_virhe' => 'tallennus' ) : array( 'palaute' => 'kiitos' );
		wp_safe_redirect( add_query_arg( $feedback, rytkoset_theme_get_event_feedback_public_url( $event_id ) ) );
		exit;
	}

	$response_id = wp_insert_post(
		array(
			'post_type'   => 'event_feedback',
			'post_status' => 'publish',
			'post_title'  => '',
			'post_author' => 0,
			'meta_input'  => $meta_input,
		),
		true
	);

	if ( is_wp_error( $response_id ) || $response_id <= 0 ) {
		delete_option( rytkoset_theme_get_event_feedback_submission_option_name( $event_id, $submission_token ) );
		wp_safe_redirect( add_query_arg( array( 'palaute_virhe' => 'tallennus' ), rytkoset_theme_get_event_feedback_public_url( $event_id ) ) );
		exit;
	}

	// Independent of the redirect below: a failed or skipped notification must
	// never block the visitor from seeing the thank-you page.
	rytkoset_theme_send_event_feedback_organizer_notification( $event_id, $rating, $well, $improve, $wishes );

	wp_safe_redirect( add_query_arg( array( 'palaute' => 'kiitos' ), rytkoset_theme_get_event_feedback_public_url( $event_id ) ) );
	exit;
}

/**
 * Returns the hero lead paragraph for the public feedback page.
 *
 * Uses the event's own intro when an organizer has written one, otherwise a
 * neutral default so the page never opens with a bare heading.
 *
 * @param int $event_id Event post ID.
 * @return string
 */
function rytkoset_theme_get_event_feedback_hero_intro( $event_id ) {
	$intro = rytkoset_theme_get_event_feedback_intro( $event_id );

	if ( '' !== $intro ) {
		return $intro;
	}

	return __( 'Kiitos, että olit mukana! Kerro, mikä onnistui ja missä voisimme vielä parantaa. Vastauksesi auttaa meitä tekemään seuraavasta tapahtumasta paremman.', 'rytkoset-theme' );
}

/**
 * Renders the breadcrumb trail above the feedback hero.
 *
 * @param int $event_id Event post ID.
 */
function rytkoset_theme_render_event_feedback_breadcrumbs( $event_id ) {
	$archive_url = get_post_type_archive_link( 'rytkoset_event' );
	$event_url   = get_permalink( $event_id );
	?>
	<nav class="event-feedback-crumbs" aria-label="<?php esc_attr_e( 'Murupolku', 'rytkoset-theme' ); ?>">
		<?php if ( $archive_url ) : ?>
			<a href="<?php echo esc_url( $archive_url ); ?>"><?php esc_html_e( 'Tapahtumat', 'rytkoset-theme' ); ?></a>
			<span class="event-feedback-crumbs__sep" aria-hidden="true">›</span>
		<?php endif; ?>
		<?php if ( $event_url ) : ?>
			<a href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( get_the_title( $event_id ) ); ?></a>
			<span class="event-feedback-crumbs__sep" aria-hidden="true">›</span>
		<?php endif; ?>
		<span class="event-feedback-crumbs__current" aria-current="page"><?php esc_html_e( 'Palaute', 'rytkoset-theme' ); ?></span>
	</nav>
	<?php
}

/**
 * Renders the feedback page hero: eyebrow, event title, lead text, location
 * and the "what this costs you" meta row.
 *
 * The eyebrow is decorative for assistive technology because the same word is
 * already part of the heading's accessible name.
 *
 * @param int  $event_id  Event post ID.
 * @param bool $show_meta Whether to show the "what this costs you" meta row.
 *                        Only meaningful while the form is on screen, so the
 *                        thank-you and closed views leave it out.
 */
function rytkoset_theme_render_event_feedback_hero( $event_id, $show_meta = true ) {
	$location = function_exists( 'rytkoset_theme_get_event_location' )
		? rytkoset_theme_get_event_location( $event_id )
		: '';
	?>
	<header class="event-feedback-hero">
		<p class="event-feedback-hero__eyebrow" aria-hidden="true"><?php esc_html_e( 'Palaute', 'rytkoset-theme' ); ?></p>
		<h1 class="event-feedback-hero__title">
			<span class="screen-reader-text"><?php esc_html_e( 'Palaute:', 'rytkoset-theme' ); ?> </span>
			<?php echo esc_html( get_the_title( $event_id ) ); ?>
		</h1>
		<p class="event-feedback-hero__sub"><?php echo esc_html( rytkoset_theme_get_event_feedback_hero_intro( $event_id ) ); ?></p>
		<?php if ( '' !== $location ) : ?>
			<p class="event-feedback-hero__route">
				<span class="event-feedback-hero__dot" aria-hidden="true"></span>
				<?php echo esc_html( $location ); ?>
			</p>
		<?php endif; ?>
		<?php if ( $show_meta ) : ?>
			<ul class="event-feedback-hero__meta">
				<li><i aria-hidden="true">◷</i><?php esc_html_e( 'Noin 2 minuuttia', 'rytkoset-theme' ); ?></li>
				<li><i aria-hidden="true">◆</i><?php esc_html_e( 'Vastaukset ovat anonyymejä', 'rytkoset-theme' ); ?></li>
			</ul>
		<?php endif; ?>
	</header>
	<?php
}

/**
 * Returns the visitor-facing message for a submission error code.
 *
 * @param string $error_code Error code carried in the redirect query string.
 * @return string
 */
function rytkoset_theme_get_event_feedback_error_message( $error_code ) {
	$messages = array(
		'nonce'     => __( 'Lomakkeen istunto on vanhentunut. Yritä uudelleen.', 'rytkoset-theme' ),
		'istunto'   => __( 'Lomakkeen istunto on vanhentunut. Lataa sivu uudelleen ja yritä uudelleen.', 'rytkoset-theme' ),
		'suljettu'  => __( 'Palautekysely ei ole avoinna.', 'rytkoset-theme' ),
		'raja'      => __( 'Liian monta lähetystä lyhyessä ajassa. Yritä hetken kuluttua uudelleen.', 'rytkoset-theme' ),
		'arvio'     => __( 'Valitse kokonaisarvio 1–5.', 'rytkoset-theme' ),
		'tallennus' => __( 'Palautetta ei voitu tallentaa. Yritä uudelleen.', 'rytkoset-theme' ),
	);

	return isset( $messages[ $error_code ] )
		? $messages[ $error_code ]
		: __( 'Palautetta ei voitu tallentaa. Yritä uudelleen.', 'rytkoset-theme' );
}

/**
 * Checks whether a post has a public feedback route.
 *
 * @param int $event_id Event post ID.
 * @return bool
 */
function rytkoset_theme_is_published_event_for_feedback( $event_id ) {
	return $event_id > 0
		&& 'rytkoset_event' === get_post_type( $event_id )
		&& 'publish' === get_post_status( $event_id );
}

/**
 * Checks access to the event behind the public feedback route.
 *
 * @param int $event_id Event post ID.
 * @return bool
 */
function rytkoset_theme_can_access_event_feedback( $event_id ) {
	return rytkoset_theme_is_published_event_for_feedback( $event_id ) && ! post_password_required( $event_id );
}

/**
 * Renders the public feedback route (form, closed notice, or thank-you) and
 * dispatches a POST submission before rendering.
 */
function rytkoset_theme_render_event_feedback_page() {
	if ( ! rytkoset_theme_is_event_feedback_request() ) {
		return;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard page-cache opt-out.
		define( 'DONOTCACHEPAGE', true );
	}

	$event_id = absint( get_query_var( rytkoset_theme_get_event_feedback_query_var(), 0 ) );

	if ( ! rytkoset_theme_can_access_event_feedback( $event_id ) ) {
		$protected_event = rytkoset_theme_is_published_event_for_feedback( $event_id );

		status_header( $protected_event ? 200 : 404 );
		nocache_headers();
		get_header();
		?>
		<main id="primary" class="site-main" tabindex="-1">
			<section class="section">
				<div class="container section__narrow">
					<?php if ( $protected_event ) : ?>
						<h1><?php esc_html_e( 'Salasanasuojattu palautelomake', 'rytkoset-theme' ); ?></h1>
						<form class="post-password-form" action="<?php echo esc_url( site_url( 'wp-login.php?action=postpass', 'login_post' ) ); ?>" method="post">
							<input type="hidden" name="redirect_to" value="<?php echo esc_url( rytkoset_theme_get_event_feedback_public_url( $event_id ) ); ?>" />
							<p><label for="rytkoset-feedback-password"><?php esc_html_e( 'Tapahtuman salasana', 'rytkoset-theme' ); ?></label></p>
							<p><input id="rytkoset-feedback-password" name="post_password" type="password" maxlength="255" required /></p>
							<button type="submit" class="btn btn--primary"><?php esc_html_e( 'Avaa palautelomake', 'rytkoset-theme' ); ?></button>
						</form>
					<?php else : ?>
						<p><?php esc_html_e( 'Palautelomaketta ei löytynyt.', 'rytkoset-theme' ); ?></p>
					<?php endif; ?>
				</div>
			</section>
		</main>
		<?php
		get_footer();
		exit;
	}

	if ( isset( $_POST['rytkoset_event_feedback_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified inside rytkoset_theme_handle_event_feedback_submission().
		rytkoset_theme_handle_event_feedback_submission( $event_id );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only receipt/error state set by the nonce-protected submission above.
	$received   = isset( $_GET['palaute'] ) && 'kiitos' === sanitize_key( wp_unslash( $_GET['palaute'] ) );
	$error_code = isset( $_GET['palaute_virhe'] ) ? sanitize_key( wp_unslash( $_GET['palaute_virhe'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$is_open = rytkoset_theme_event_feedback_survey_is_open( $event_id );

	status_header( 200 );
	nocache_headers();
	get_header();
	?>
	<main id="primary" class="site-main" tabindex="-1">
		<section class="event-feedback-section">
			<div class="event-feedback-page">
				<?php rytkoset_theme_render_event_feedback_breadcrumbs( $event_id ); ?>
				<?php rytkoset_theme_render_event_feedback_hero( $event_id, ! $received && $is_open ); ?>

				<?php if ( $received ) : ?>
					<div class="event-feedback-panel event-feedback-thanks" role="status">
						<p class="event-feedback-thanks__badge">
							<?php echo rytkoset_theme_inline_icon( 'check', 'ui' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitoitu SVG teeman omasta ikonikansiosta. ?>
						</p>
						<h2 class="event-feedback-thanks__title"><?php esc_html_e( 'Kiitos palautteestasi!', 'rytkoset-theme' ); ?></h2>
						<p class="event-feedback-thanks__text">
							<?php esc_html_e( 'Luemme kaikki vastaukset ja hyödynnämme niitä seuraavien tapahtumien suunnittelussa.', 'rytkoset-theme' ); ?>
						</p>
					</div>
				<?php elseif ( ! $is_open ) : ?>
					<div class="event-feedback-panel">
						<p class="event-feedback-closed" role="status">
							<?php esc_html_e( 'Palautekysely ei ole tällä hetkellä avoinna tälle tapahtumalle.', 'rytkoset-theme' ); ?>
						</p>
					</div>
				<?php else : ?>
					<div class="event-feedback-panel">
						<?php if ( '' !== $error_code ) : ?>
							<div class="event-feedback-alert" role="alert">
								<?php echo esc_html( rytkoset_theme_get_event_feedback_error_message( $error_code ) ); ?>
							</div>
						<?php endif; ?>
						<?php rytkoset_theme_render_event_feedback_form( $event_id, $error_code ); ?>
					</div>
				<?php endif; ?>
			</div>
		</section>
	</main>
	<?php
	get_footer();
	exit;
}
add_action( 'template_redirect', 'rytkoset_theme_render_event_feedback_page', 20 );

/* -----------------------------------------------------------------------
 * Sending: default subject/body template + manual "queue now" action.
 * --------------------------------------------------------------------- */

/**
 * Returns the default feedback request email subject for an event.
 *
 * @param int $event_id Event post ID.
 * @return string
 */
function rytkoset_theme_get_event_feedback_request_subject( $event_id ) {
	return sprintf(
		/* translators: %s: event title. */
		__( 'Palautetta tapahtumasta: %s', 'rytkoset-theme' ),
		get_the_title( $event_id )
	);
}

/**
 * Returns the default feedback request email body for an event, with the
 * `{palautelinkki}` placeholder for `rytkoset_theme_personalize_event_message()`.
 *
 * @param int $event_id Event post ID.
 * @return string
 */
function rytkoset_theme_get_event_feedback_request_body( $event_id ) {
	$intro = rytkoset_theme_get_event_feedback_intro( $event_id );
	$lines = array();

	if ( '' !== $intro ) {
		$lines[] = $intro;
		$lines[] = '';
	}

	$lines[] = __( 'Toivomme sinulta hetken palautetta tapahtumasta. Vastaaminen on anonyymia ja kestää vain hetken.', 'rytkoset-theme' );
	$lines[] = '';
	$lines[] = '{palautelinkki}';

	return implode( "\n", $lines );
}

/**
 * Renders the "Palautekysely" queue section on the event messaging admin page.
 *
 * Shown only for a single selected event ("Kaikki tapahtumat" excluded — a
 * feedback link cannot represent several events) with feedback enabled and the
 * event already over.
 *
 * @param int $event_id Selected event post ID (0 = none/"Kaikki tapahtumat").
 */
function rytkoset_theme_render_event_feedback_queue_section( $event_id ) {
	$event_id = absint( $event_id );

	if ( $event_id <= 0 || 'disabled' === rytkoset_theme_get_event_feedback_mode( $event_id ) ) {
		return;
	}

	if ( ! rytkoset_theme_is_event_date_passed( $event_id ) ) {
		return;
	}

	$result     = rytkoset_theme_get_event_feedback_recipients( $event_id );
	$recipients = $result['recipients'];
	$queued_at  = rytkoset_theme_get_event_feedback_queued_at( $event_id );
	?>
	<h2><?php esc_html_e( 'Palautekysely', 'rytkoset-theme' ); ?></h2>
	<p class="description">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: eligible participant rows, 2: unique recipient addresses, 3: rows without a usable address. */
				__( 'Osallistujarivejä %1$d, yksilöllisiä sähköpostivastaanottajia %2$d, ilman osoitetta jää %3$d. Peruutetut ilmoittautumiset sekä peruutetut, hyvitetyt ja epäonnistuneet tilaukset on rajattu pois.', 'rytkoset-theme' ),
				$result['participant_row_count'],
				count( $recipients ),
				$result['no_address_count']
			)
		);
		?>
	</p>

	<?php if ( '' !== $queued_at ) : ?>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: queued timestamp. */
					__( 'Palautepyyntö on jo lisätty lähetysjonoon: %s', 'rytkoset-theme' ),
					$queued_at
				)
			);
			?>
		</p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="rytkoset_send_event_feedback_request" />
			<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event_id ); ?>" />
			<?php wp_nonce_field( 'rytkoset_send_event_feedback_request', 'rytkoset_event_feedback_request_nonce' ); ?>
			<?php
			$button_label = empty( $recipients )
				? __( 'Ei vastaanottajia', 'rytkoset-theme' )
				: sprintf(
					/* translators: %d: recipient count. */
					_n(
						'Lisää palautepyyntö jonoon %d vastaanottajalle',
						'Lisää palautepyyntö jonoon %d vastaanottajalle',
						count( $recipients ),
						'rytkoset-theme'
					),
					count( $recipients )
				);
			?>
			<button type="submit" class="button button-primary rytkoset-feedback-queue-button" <?php disabled( empty( $recipients ) ); ?>>
				<?php echo esc_html( $button_label ); ?>
			</button>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * Handles the manual "Lisää palautepyyntö jonoon" action.
 */
function rytkoset_theme_send_event_feedback_request() {
	if ( ! current_user_can( 'edit_others_event_registrations' ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta lähettää palautepyyntöä.', 'rytkoset-theme' ) );
	}

	check_admin_referer( 'rytkoset_send_event_feedback_request', 'rytkoset_event_feedback_request_nonce' );

	$event_id = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;

	$redirect_base = add_query_arg(
		array(
			'post_type' => 'rytkoset_event',
			'page'      => 'rytkoset-event-messaging',
			'event_id'  => $event_id,
		),
		admin_url( 'edit.php' )
	);

	if (
		$event_id <= 0
		|| 'rytkoset_event' !== get_post_type( $event_id )
		|| 'disabled' === rytkoset_theme_get_event_feedback_mode( $event_id )
		|| rytkoset_theme_event_feedback_is_queued( $event_id )
		|| ! rytkoset_theme_is_event_date_passed( $event_id )
	) {
		wp_safe_redirect( add_query_arg( array( 'messaging_notice' => 'error_no_recipients' ), $redirect_base ) );
		exit;
	}

	if ( rytkoset_theme_event_feedback_deadline_has_passed( $event_id ) ) {
		wp_safe_redirect( add_query_arg( array( 'messaging_notice' => 'error_feedback_deadline' ), $redirect_base ) );
		exit;
	}

	$result     = rytkoset_theme_get_event_feedback_recipients( $event_id );
	$recipients = $result['recipients'];

	if ( empty( $recipients ) ) {
		wp_safe_redirect( add_query_arg( array( 'messaging_notice' => 'error_no_recipients' ), $redirect_base ) );
		exit;
	}

	$current_user = wp_get_current_user();
	$reply_to     = $current_user && ! empty( $current_user->user_email ) ? $current_user->user_email : '';

	$job_id = rytkoset_theme_enqueue_event_messaging_job(
		array(
			'sender_id'     => (int) get_current_user_id(),
			'sender_name'   => $current_user ? (string) $current_user->display_name : '',
			'reply_to'      => $reply_to,
			'event_id'      => $event_id,
			'event_title'   => get_the_title( $event_id ),
			'status_filter' => '',
			'status_label'  => __( 'Palautekysely', 'rytkoset-theme' ),
			'subject'       => rytkoset_theme_get_event_feedback_request_subject( $event_id ),
			'body'          => rytkoset_theme_get_event_feedback_request_body( $event_id ),
			'recipients'    => $recipients,
			'skipped_count' => $result['no_address_count'],
		)
	);

	if ( '' === $job_id ) {
		wp_safe_redirect( add_query_arg( array( 'messaging_notice' => 'error_no_recipients' ), $redirect_base ) );
		exit;
	}

	rytkoset_theme_mark_event_feedback_queued( $event_id );

	wp_safe_redirect(
		add_query_arg(
			array(
				'messaging_notice' => 'queued',
				'queued'           => count( $recipients ),
				'skipped'          => $result['no_address_count'],
			),
			$redirect_base
		)
	);
	exit;
}
add_action( 'admin_post_rytkoset_send_event_feedback_request', 'rytkoset_theme_send_event_feedback_request' );

/* -----------------------------------------------------------------------
 * Automatic queueing: idempotent WP-Cron sweep.
 * --------------------------------------------------------------------- */

/**
 * Checks whether an automatic-mode event is due to have its feedback request queued.
 *
 * Pure decision: mode is 'automatic', not yet queued, a valid send time is
 * configured, and the reference time has reached it.
 *
 * @param int      $event_id            Event post ID.
 * @param int|null $reference_timestamp Reference Unix timestamp; defaults to now.
 * @return bool
 */
function rytkoset_theme_event_feedback_auto_queue_is_due( $event_id, $reference_timestamp = null ) {
	if ( 'automatic' !== rytkoset_theme_get_event_feedback_mode( $event_id ) ) {
		return false;
	}

	if ( rytkoset_theme_event_feedback_is_queued( $event_id ) ) {
		return false;
	}

	$send_at_timestamp = rytkoset_theme_get_event_feedback_send_at_timestamp( $event_id );

	if ( $send_at_timestamp <= 0 ) {
		return false;
	}

	// Never invite participants to a survey that has already closed, e.g. when the
	// send time falls after the default 60-day deadline (#751). Without an explicit
	// reference the site clock is used, like the survey's own open check.
	if ( rytkoset_theme_event_feedback_deadline_has_passed( $event_id, $reference_timestamp ) ) {
		return false;
	}

	$reference_timestamp = null === $reference_timestamp ? time() : (int) $reference_timestamp;

	return $reference_timestamp >= $send_at_timestamp;
}

/**
 * Returns automatic-mode event IDs whose feedback request is due to be queued.
 *
 * `queued_at NOT EXISTS` is the idempotency guard, mirroring
 * `rytkoset_theme_get_pending_event_registration_ids()` in
 * inc/event-registration-anonymization.php.
 *
 * @param int|null $reference_timestamp Reference Unix timestamp; defaults to now.
 * @return int[]
 */
function rytkoset_theme_get_due_event_feedback_auto_queue_ids( $reference_timestamp = null ) {
	$meta_keys = rytkoset_theme_get_event_feedback_meta_keys();

	$ids = get_posts(
		array(
			'post_type'              => 'rytkoset_event',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'             => array(
				'relation' => 'AND',
				array(
					'key'   => $meta_keys['mode'],
					'value' => 'automatic',
				),
				array(
					'key'     => $meta_keys['queued_at'],
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);

	$due = array();

	foreach ( (array) $ids as $event_id ) {
		if ( rytkoset_theme_event_feedback_auto_queue_is_due( (int) $event_id, $reference_timestamp ) ) {
			$due[] = (int) $event_id;
		}
	}

	return $due;
}

/**
 * Returns the cron hook name used for the automatic feedback-request sweep.
 *
 * @return string
 */
function rytkoset_theme_get_event_feedback_auto_queue_cron_hook() {
	return 'rytkoset_process_event_feedback_auto_queue';
}

/**
 * Ensures the recurring auto-queue sweep is scheduled.
 *
 * Reuses the `rytkoset_five_minutes` schedule already registered by
 * inc/event-participants-messaging.php (a global WP filter, so load order
 * between the two files does not matter — both `add_filter()` calls run at
 * file-parse time, long before any `init` callback calls `wp_schedule_event()`).
 */
function rytkoset_theme_ensure_event_feedback_auto_queue_cron_scheduled() {
	$hook = rytkoset_theme_get_event_feedback_auto_queue_cron_hook();

	if ( ! wp_next_scheduled( $hook ) ) {
		wp_schedule_event( time() + ( 5 * MINUTE_IN_SECONDS ), 'rytkoset_five_minutes', $hook );
	}
}
add_action( 'init', 'rytkoset_theme_ensure_event_feedback_auto_queue_cron_scheduled' );

/**
 * Clears the auto-queue cron hook when the theme is switched.
 */
function rytkoset_theme_clear_event_feedback_auto_queue_cron() {
	wp_clear_scheduled_hook( rytkoset_theme_get_event_feedback_auto_queue_cron_hook() );
}
add_action( 'switch_theme', 'rytkoset_theme_clear_event_feedback_auto_queue_cron' );

/**
 * Processes the automatic feedback-request sweep.
 *
 * A transient lock (mirroring `rytkoset_theme_process_event_messaging_queue()`
 * in inc/event-participants-messaging.php) serializes the sweep so two
 * near-simultaneous WP-Cron requests cannot both queue the same event's
 * feedback request — the `queued_at NOT EXISTS` query alone leaves a race
 * window between two processes reading "not yet queued" before either writes.
 */
function rytkoset_theme_process_event_feedback_auto_queue() {
	$lock_key = 'rytkoset_event_feedback_auto_queue_lock';

	if ( get_transient( $lock_key ) ) {
		return;
	}

	set_transient( $lock_key, 1, 10 * MINUTE_IN_SECONDS );

	try {
		$due_event_ids = rytkoset_theme_get_due_event_feedback_auto_queue_ids();

		foreach ( $due_event_ids as $event_id ) {
			// Re-check inside the lock in case another process queued this event
			// between the query above and this loop iteration.
			if ( rytkoset_theme_event_feedback_is_queued( $event_id ) ) {
				continue;
			}

			$result     = rytkoset_theme_get_event_feedback_recipients( $event_id );
			$recipients = $result['recipients'];

			if ( empty( $recipients ) ) {
				// No eligible recipient yet (e.g. every registration was later
				// cancelled). Mark queued anyway so a past event with no further
				// registrations to come is not re-evaluated on every sweep.
				rytkoset_theme_mark_event_feedback_queued( $event_id );
				continue;
			}

			$job_id = rytkoset_theme_enqueue_event_messaging_job(
				array(
					'sender_id'     => 0,
					'sender_name'   => get_bloginfo( 'name' ),
					'reply_to'      => '',
					'event_id'      => $event_id,
					'event_title'   => get_the_title( $event_id ),
					'status_filter' => '',
					'status_label'  => __( 'Palautekysely (automaattinen)', 'rytkoset-theme' ),
					'subject'       => rytkoset_theme_get_event_feedback_request_subject( $event_id ),
					'body'          => rytkoset_theme_get_event_feedback_request_body( $event_id ),
					'recipients'    => $recipients,
					'skipped_count' => $result['no_address_count'],
				)
			);

			if ( '' !== $job_id ) {
				rytkoset_theme_mark_event_feedback_queued( $event_id );
			}
		}
	} finally {
		delete_transient( $lock_key );
	}
}
add_action( 'rytkoset_process_event_feedback_auto_queue', 'rytkoset_theme_process_event_feedback_auto_queue' );

/* -----------------------------------------------------------------------
 * Admin aggregate view: Tapahtumat > Palaute.
 * --------------------------------------------------------------------- */

/**
 * Returns published feedback responses for an event, newest first.
 *
 * @param int $event_id Event post ID.
 * @return WP_Post[]
 */
function rytkoset_theme_get_event_feedback_responses( $event_id ) {
	$event_id = absint( $event_id );

	if ( $event_id <= 0 ) {
		return array();
	}

	$meta_keys = rytkoset_theme_get_event_feedback_response_meta_keys();

	return get_posts(
		array(
			'post_type'              => 'event_feedback',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'             => array(
				array(
					'key'   => $meta_keys['event_id'],
					'value' => $event_id,
				),
			),
		)
	);
}

/**
 * Returns the average rating across a set of feedback responses, rounded to
 * one decimal, or null when there are no responses (avoids a divide-by-zero).
 *
 * @param WP_Post[] $responses Feedback response posts.
 * @return float|null
 */
function rytkoset_theme_get_event_feedback_average_rating( $responses ) {
	$count = count( $responses );

	if ( 0 === $count ) {
		return null;
	}

	$meta_keys = rytkoset_theme_get_event_feedback_response_meta_keys();
	$sum       = 0;

	foreach ( $responses as $response ) {
		$sum += absint( get_post_meta( $response->ID, $meta_keys['rating'], true ) );
	}

	return round( $sum / $count, 1 );
}

/**
 * Registers the "Palaute" admin submenu under the Events CPT.
 */
function rytkoset_theme_register_event_feedback_admin_page() {
	add_submenu_page(
		'edit.php?post_type=rytkoset_event',
		__( 'Palaute', 'rytkoset-theme' ),
		__( 'Palaute', 'rytkoset-theme' ),
		'edit_others_event_registrations',
		'rytkoset-event-feedback',
		'rytkoset_theme_render_event_feedback_admin_page'
	);
}
add_action( 'admin_menu', 'rytkoset_theme_register_event_feedback_admin_page' );

/**
 * Renders the "Palaute" admin aggregate page.
 */
function rytkoset_theme_render_event_feedback_admin_page() {
	if ( ! current_user_can( 'edit_others_event_registrations' ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta tarkastella tätä sivua.', 'rytkoset-theme' ) );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin list filters.
	$selected_event = isset( $_GET['event_id'] ) ? absint( wp_unslash( $_GET['event_id'] ) ) : 0;
	$edit_id        = isset( $_GET['rytkoset_edit_feedback'] ) ? absint( wp_unslash( $_GET['rytkoset_edit_feedback'] ) ) : 0;
	$updated        = isset( $_GET['updated'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['updated'] ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( $selected_event > 0 && 'rytkoset_event' !== get_post_type( $selected_event ) ) {
		$selected_event = 0;
	}

	$events         = rytkoset_theme_get_event_participants_admin_events();
	$responses      = $selected_event > 0 ? rytkoset_theme_get_event_feedback_responses( $selected_event ) : array();
	$average_rating = rytkoset_theme_get_event_feedback_average_rating( $responses );
	$meta_keys      = rytkoset_theme_get_event_feedback_response_meta_keys();
	$page_base_url  = add_query_arg(
		array(
			'post_type' => 'rytkoset_event',
			'page'      => 'rytkoset-event-feedback',
			'event_id'  => $selected_event,
		),
		admin_url( 'edit.php' )
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Tapahtumien palaute', 'rytkoset-theme' ); ?></h1>

		<?php if ( $updated ) : ?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'Vastaus päivitetty.', 'rytkoset-theme' ); ?></p>
			</div>
		<?php endif; ?>

		<div class="tablenav top">
			<div class="alignleft ra-toolbar">
				<form method="get" class="ra-actions">
					<input type="hidden" name="post_type" value="rytkoset_event" />
					<input type="hidden" name="page" value="rytkoset-event-feedback" />
					<label for="rytkoset-event-feedback-event"><?php esc_html_e( 'Tapahtuma:', 'rytkoset-theme' ); ?></label>
					<select name="event_id" id="rytkoset-event-feedback-event">
						<option value="0"><?php esc_html_e( 'Valitse tapahtuma', 'rytkoset-theme' ); ?></option>
						<?php foreach ( $events as $event ) : ?>
							<option value="<?php echo esc_attr( (string) $event->ID ); ?>" <?php selected( $selected_event, $event->ID ); ?>>
								<?php echo esc_html( get_the_title( $event ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( __( 'Näytä', 'rytkoset-theme' ), 'secondary', '', false ); ?>
				</form>
			</div>
			<br class="clear" />
		</div>

		<?php if ( $selected_event > 0 ) : ?>
			<div class="postbox" id="rytkoset-event-feedback-summary">
				<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Yhteenveto', 'rytkoset-theme' ); ?></h2></div>
				<div class="inside">
					<ul class="ra-summary">
						<li class="ra-summary__item">
							<span class="ra-summary__value"><?php echo esc_html( number_format_i18n( count( $responses ) ) ); ?></span>
							<span class="ra-summary__label"><?php echo esc_html( _n( 'vastaus', 'vastausta', count( $responses ), 'rytkoset-theme' ) ); ?></span>
						</li>
						<li class="ra-summary__item">
							<span class="ra-summary__value">
								<?php
								echo esc_html(
									null === $average_rating
										? '–'
										/* translators: %s: average rating with one decimal. */
										: sprintf( __( '%s / 5', 'rytkoset-theme' ), number_format_i18n( $average_rating, 1 ) )
								);
								?>
							</span>
							<span class="ra-summary__label"><?php esc_html_e( 'arvosanojen keskiarvo', 'rytkoset-theme' ); ?></span>
						</li>
					</ul>
					<?php if ( ! empty( $responses ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ra-actions ra-actions--spaced">
							<input type="hidden" name="action" value="rytkoset_export_event_feedback_csv" />
							<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $selected_event ); ?>" />
							<?php wp_nonce_field( 'rytkoset_export_event_feedback_csv', 'rytkoset_event_feedback_csv_nonce' ); ?>
							<?php submit_button( __( 'Vie CSV', 'rytkoset-theme' ), 'secondary', '', false ); ?>
						</form>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( empty( $responses ) ) : ?>
				<p><?php esc_html_e( 'Ei vastauksia vielä.', 'rytkoset-theme' ); ?></p>
			<?php else : ?>
				<?php // Explicit roles keep table semantics when the cells are restyled as cards on narrow screens. ?>
				<table class="widefat striped ra-responsive-table rytkoset-feedback-table" role="table">
					<thead role="rowgroup">
						<tr role="row">
							<th role="columnheader" scope="col" class="rytkoset-feedback-table__rating"><?php esc_html_e( 'Arvio', 'rytkoset-theme' ); ?></th>
							<th role="columnheader" scope="col"><?php esc_html_e( 'Mikä onnistui hyvin?', 'rytkoset-theme' ); ?></th>
							<th role="columnheader" scope="col"><?php esc_html_e( 'Mitä voisimme parantaa?', 'rytkoset-theme' ); ?></th>
							<th role="columnheader" scope="col"><?php esc_html_e( 'Toiveita tuleviin tapahtumiin', 'rytkoset-theme' ); ?></th>
							<th role="columnheader" scope="col" class="rytkoset-feedback-table__actions"><?php esc_html_e( 'Toiminnot', 'rytkoset-theme' ); ?></th>
						</tr>
					</thead>
					<tbody role="rowgroup">
						<?php foreach ( $responses as $response ) : ?>
							<?php
							$rating  = absint( get_post_meta( $response->ID, $meta_keys['rating'], true ) );
							$well    = (string) get_post_meta( $response->ID, $meta_keys['well'], true );
							$improve = (string) get_post_meta( $response->ID, $meta_keys['improve'], true );
							$wishes  = (string) get_post_meta( $response->ID, $meta_keys['wishes'], true );
							?>
							<?php if ( $edit_id === $response->ID ) : ?>
								<tr role="row">
									<td role="cell" colspan="5">
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="rytkoset_edit_event_feedback_response" />
											<input type="hidden" name="response_id" value="<?php echo esc_attr( (string) $response->ID ); ?>" />
											<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $selected_event ); ?>" />
											<?php wp_nonce_field( 'rytkoset_edit_event_feedback_response', 'rytkoset_event_feedback_edit_nonce' ); ?>
											<p>
												<label>
													<?php esc_html_e( 'Mikä onnistui hyvin?', 'rytkoset-theme' ); ?><br />
													<textarea name="feedback_well" rows="2" class="large-text"><?php echo esc_textarea( $well ); ?></textarea>
												</label>
											</p>
											<p>
												<label>
													<?php esc_html_e( 'Mitä voisimme parantaa?', 'rytkoset-theme' ); ?><br />
													<textarea name="feedback_improve" rows="2" class="large-text"><?php echo esc_textarea( $improve ); ?></textarea>
												</label>
											</p>
											<p>
												<label>
													<?php esc_html_e( 'Toiveita tuleviin tapahtumiin', 'rytkoset-theme' ); ?><br />
													<textarea name="feedback_wishes" rows="2" class="large-text"><?php echo esc_textarea( $wishes ); ?></textarea>
												</label>
											</p>
											<?php submit_button( __( 'Tallenna', 'rytkoset-theme' ), 'primary', '', false ); ?>
										</form>
									</td>
								</tr>
							<?php else : ?>
								<tr role="row">
									<td role="cell" data-colname="<?php esc_attr_e( 'Arvio', 'rytkoset-theme' ); ?>">
										<?php if ( $rating > 0 ) : ?>
											<?php // One element, so "/ 5" stays with the score in the mobile card grid. ?>
											<span><span class="rytkoset-feedback-table__score"><?php echo esc_html( (string) $rating ); ?></span> / 5</span>
										<?php endif; ?>
									</td>
									<td role="cell" class="rytkoset-feedback-table__text" data-colname="<?php esc_attr_e( 'Mikä onnistui hyvin?', 'rytkoset-theme' ); ?>"><?php echo esc_html( $well ); ?></td>
									<td role="cell" class="rytkoset-feedback-table__text" data-colname="<?php esc_attr_e( 'Mitä voisimme parantaa?', 'rytkoset-theme' ); ?>"><?php echo esc_html( $improve ); ?></td>
									<td role="cell" class="rytkoset-feedback-table__text" data-colname="<?php esc_attr_e( 'Toiveita tuleviin tapahtumiin', 'rytkoset-theme' ); ?>"><?php echo esc_html( $wishes ); ?></td>
									<td role="cell" data-colname="<?php esc_attr_e( 'Toiminnot', 'rytkoset-theme' ); ?>">
										<a href="<?php echo esc_url( add_query_arg( array( 'rytkoset_edit_feedback' => $response->ID ), $page_base_url ) ); ?>">
											<?php esc_html_e( 'Muokkaa', 'rytkoset-theme' ); ?>
										</a>
									</td>
								</tr>
							<?php endif; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Updates a feedback response's free-text fields only. The rating is never
 * editable through this path, keeping the numeric aggregate trustworthy.
 *
 * Used by the admin's manual redaction action (#666: the association decided
 * against automatic deletion of anonymous feedback text — see
 * docs/tietosuoja.md — but staff can still remove accidentally-entered
 * personal data from a free-text answer).
 *
 * @param int    $response_id Feedback response post ID.
 * @param string $well        "Mikä onnistui hyvin?" answer.
 * @param string $improve     "Mitä voisimme parantaa?" answer.
 * @param string $wishes      "Toiveita tuleviin tapahtumiin" answer.
 * @return bool
 */
function rytkoset_theme_update_event_feedback_response_text( $response_id, $well, $improve, $wishes ) {
	$response_id = absint( $response_id );

	if ( $response_id <= 0 || 'event_feedback' !== get_post_type( $response_id ) ) {
		return false;
	}

	$meta_keys = rytkoset_theme_get_event_feedback_response_meta_keys();
	$values    = array(
		$meta_keys['well']    => rytkoset_theme_sanitize_event_feedback_text( $well ),
		$meta_keys['improve'] => rytkoset_theme_sanitize_event_feedback_text( $improve ),
		$meta_keys['wishes']  => rytkoset_theme_sanitize_event_feedback_text( $wishes ),
	);

	foreach ( $values as $meta_key => $value ) {
		if ( '' === $value ) {
			delete_post_meta( $response_id, $meta_key );
		} else {
			update_post_meta( $response_id, $meta_key, $value );
		}
	}

	return true;
}

/**
 * Handles the admin's feedback response text edit/redaction form.
 */
function rytkoset_theme_handle_event_feedback_response_edit() {
	if ( ! current_user_can( 'edit_others_event_registrations' ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta muokata palautetta.', 'rytkoset-theme' ) );
	}

	check_admin_referer( 'rytkoset_edit_event_feedback_response', 'rytkoset_event_feedback_edit_nonce' );

	$response_id = isset( $_POST['response_id'] ) ? absint( wp_unslash( $_POST['response_id'] ) ) : 0;
	$event_id    = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
	$well        = isset( $_POST['feedback_well'] ) ? wp_unslash( $_POST['feedback_well'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in rytkoset_theme_update_event_feedback_response_text().
	$improve     = isset( $_POST['feedback_improve'] ) ? wp_unslash( $_POST['feedback_improve'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in rytkoset_theme_update_event_feedback_response_text().
	$wishes      = isset( $_POST['feedback_wishes'] ) ? wp_unslash( $_POST['feedback_wishes'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in rytkoset_theme_update_event_feedback_response_text().

	rytkoset_theme_update_event_feedback_response_text( $response_id, $well, $improve, $wishes );

	wp_safe_redirect(
		add_query_arg(
			array(
				'post_type' => 'rytkoset_event',
				'page'      => 'rytkoset-event-feedback',
				'event_id'  => $event_id,
				'updated'   => '1',
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}
add_action( 'admin_post_rytkoset_edit_event_feedback_response', 'rytkoset_theme_handle_event_feedback_response_edit' );

/**
 * Builds the anonymous feedback CSV lines for one event (#696).
 *
 * Only the rating and the three free-text answers; no dates or identifiers,
 * so the export stays as anonymous as the stored responses.
 *
 * @param WP_Post[] $responses Feedback response posts.
 * @return array<int, array<int, string>>
 */
function rytkoset_theme_get_event_feedback_csv_rows( $responses ) {
	$meta_keys = rytkoset_theme_get_event_feedback_response_meta_keys();
	$lines     = array(
		array(
			__( 'Arvio', 'rytkoset-theme' ),
			__( 'Mikä onnistui hyvin?', 'rytkoset-theme' ),
			__( 'Mitä voisimme parantaa?', 'rytkoset-theme' ),
			__( 'Toiveita tuleviin tapahtumiin', 'rytkoset-theme' ),
		),
	);

	foreach ( $responses as $response ) {
		$rating  = absint( get_post_meta( $response->ID, $meta_keys['rating'], true ) );
		$lines[] = array_map(
			'rytkoset_theme_csv_neutralize_formula',
			array(
				$rating > 0 ? (string) $rating : '',
				(string) get_post_meta( $response->ID, $meta_keys['well'], true ),
				(string) get_post_meta( $response->ID, $meta_keys['improve'], true ),
				(string) get_post_meta( $response->ID, $meta_keys['wishes'], true ),
			)
		);
	}

	return $lines;
}

/**
 * Streams one event's feedback as CSV (#696).
 *
 * @return void
 */
function rytkoset_theme_export_event_feedback_csv() {
	if ( ! current_user_can( 'edit_others_event_registrations' ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta viedä palautetta.', 'rytkoset-theme' ) );
	}

	check_admin_referer( 'rytkoset_export_event_feedback_csv', 'rytkoset_event_feedback_csv_nonce' );

	$event_id = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;

	if ( $event_id <= 0 || 'rytkoset_event' !== get_post_type( $event_id ) ) {
		wp_die( esc_html__( 'Valitse tapahtuma.', 'rytkoset-theme' ) );
	}

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="palaute-' . $event_id . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
	header( 'X-Content-Type-Options: nosniff' );

	$output = fopen( 'php://output', 'w' );

	if ( false === $output ) {
		wp_die( esc_html__( 'CSV-viennin alustaminen epäonnistui.', 'rytkoset-theme' ) );
	}

	// UTF-8 BOM so that Excel detects the encoding.
	echo "\xEF\xBB\xBF";

	foreach ( rytkoset_theme_get_event_feedback_csv_rows( rytkoset_theme_get_event_feedback_responses( $event_id ) ) as $line ) {
		// Empty escape keeps RFC 4180 quoting so a crafted answer cannot split into extra cells.
		fputcsv( $output, $line, ';', '"', '' );
	}

	fclose( $output );
	exit;
}
add_action( 'admin_post_rytkoset_export_event_feedback_csv', 'rytkoset_theme_export_event_feedback_csv' );
