<?php
/**
 * Massaviestintä tapahtuman osallistujille (admin-sivu + lähetyshandler).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns deduplicated recipient list for a given event/status filter.
 *
 * Each row in the participants list is normalized to a single email recipient.
 * Falls back to contact_email and contact_name together when the participant's own email is empty.
 * Returns also a count of rows that were skipped because no usable address was found.
 *
 * @param int    $event_id       Event ID or 0 for all events.
 * @param string $status_filter  Optional status filter.
 * @param bool   $refresh_orders Whether to bypass the request's order cache.
 * @return array{recipients: array<string, array{name: string, event_title: string}>, skipped: int}
 */
function rytkoset_theme_get_event_messaging_recipients( $event_id, $status_filter = '', $refresh_orders = false ) {
	$event_id = absint( $event_id );

	if ( $event_id > 0 && ( 'rytkoset_event' !== get_post_type( $event_id ) || 'trash' === get_post_status( $event_id ) ) ) {
		return array(
			'recipients' => array(),
			'skipped'    => 0,
		);
	}

	$rows = $event_id > 0
		? rytkoset_theme_get_event_participants( $event_id, $status_filter, $refresh_orders )
		: rytkoset_theme_get_all_events_participants( $status_filter, $refresh_orders );

	// Never message a cancelled/refunded/failed order, and never message a
	// cancelled free registration unless the admin explicitly picked the
	// "Peruttu" filter. This same trimmed set is the safe base for a future
	// feedback request.
	$rows = rytkoset_theme_filter_active_event_participants( $rows, $status_filter );
	return rytkoset_theme_build_event_messaging_recipients( $rows );
}

/** Builds unique event recipients from normalized participant rows. */
function rytkoset_theme_build_event_messaging_recipients( $rows ) {

	$recipients = array();
	$skipped    = 0;

	$name_sources     = array();
	$conflicted_names = array();
	foreach ( $rows as $row ) {
		$email         = trim( (string) ( $row['email'] ?? '' ) );
		$name          = trim( (string) ( $row['name'] ?? '' ) );
		$contact_email = trim( (string) ( $row['contact_email'] ?? '' ) );
		$is_contact    = '' !== $email && '' !== $contact_email && 0 === strcasecmp( $email, $contact_email );

		if ( '' === $email ) {
			// Keep the recipient's name paired with the address we actually use.
			$email      = $contact_email;
			$is_contact = true;
		}
		if ( $is_contact ) {
			$name = trim( (string) ( $row['contact_name'] ?? '' ) );
		}

		if ( '' === $email || ! is_email( $email ) ) {
			++$skipped;
			continue;
		}

		$email_key = strtolower( $email );

		$source = $is_contact ? 2 : 1;
		if ( isset( $recipients[ $email_key ] ) ) {
			if ( $is_contact ) {
				unset( $recipients[ $email_key ]['additional_participant'] );
			}
			if ( $source > $name_sources[ $email_key ] ) {
				$recipients[ $email_key ]['name'] = $name;
				$name_sources[ $email_key ]       = $source;
				unset( $conflicted_names[ $email_key ] );
			} elseif ( $source === $name_sources[ $email_key ] && ! isset( $conflicted_names[ $email_key ] ) && 0 !== strcasecmp( $recipients[ $email_key ]['name'], $name ) ) {
				$recipients[ $email_key ]['name'] = '';
				$conflicted_names[ $email_key ]   = true;
			}
			continue;
		}

		$recipients[ $email_key ] = array(
			'email'       => $email,
			'name'        => $name,
			'event_title' => (string) ( $row['event_title'] ?? '' ),
		);
		if ( ! $is_contact && 'paid' === ( $row['source'] ?? '' ) ) {
			$recipients[ $email_key ]['additional_participant'] = true;
		}
		$name_sources[ $email_key ] = $source;
	}

	// Add unnamed recipients after the primary pass so a person's own registration wins.
	foreach ( $rows as $row ) {
		if ( 'free' !== ( $row['source'] ?? '' ) ) {
			continue;
		}
		foreach ( $row['additional_emails'] ?? array() as $email ) {
			$email_key = strtolower( $email );
			if ( ! is_email( $email ) || isset( $recipients[ $email_key ] ) ) {
				continue;
			}
			$recipients[ $email_key ] = array(
				'email'                  => $email,
				'name'                   => '',
				'event_title'            => (string) ( $row['event_title'] ?? '' ),
				'additional_participant' => true,
			);
		}
	}

	return array(
		'recipients' => $recipients,
		'skipped'    => $skipped,
	);
}

/**
 * Replaces placeholders in a message body.
 *
 * `{palautelinkki}` resolves to a single event's public feedback link (#666).
 * It is computed once per job (not per recipient) since the link carries no
 * per-recipient token, and resolves to an empty string for a "kaikki
 * tapahtumat" broadcast (`$feedback_link` left blank by the caller) — a single
 * link cannot represent multiple events.
 *
 * @param string $body          Message body.
 * @param string $name          Recipient name.
 * @param string $event_title   Event title.
 * @param string $feedback_link Optional resolved feedback survey URL for the job's event.
 * @return string
 */
function rytkoset_theme_personalize_event_message( $body, $name, $event_title, $feedback_link = '' ) {
	return str_replace(
		array( '{nimi}', '{tapahtuma}', '{palautelinkki}' ),
		array( '' !== trim( $name ) ? $name : __( 'osallistuja', 'rytkoset-theme' ), $event_title, $feedback_link ),
		(string) $body
	);
}

/**
 * Returns the option key used for the messaging log.
 *
 * @return string
 */
function rytkoset_theme_get_event_messaging_log_option_key() {
	return 'rytkoset_event_messaging_log';
}

/**
 * Returns how many days a completed messaging log entry is kept (#768).
 *
 * The log only serves troubleshooting of recent sends (counts, sender, subject),
 * so it is kept for a short period. The 50-entry cap still applies.
 *
 * @return int Days; at least 1.
 */
function rytkoset_theme_get_event_messaging_log_retention_days() {
	/**
	 * Filters how many days completed messaging log entries are kept.
	 *
	 * @param int $days Days. Default 180.
	 */
	return max( 1, (int) apply_filters( 'rytkoset_theme_event_messaging_log_retention_days', 180 ) );
}

/**
 * Returns the fields a messaging log entry may keep (#768).
 *
 * The message body is never stored in the log: the subject and counts are enough
 * to troubleshoot a send, and the body could contain personal data.
 *
 * @return string[]
 */
function rytkoset_theme_get_event_messaging_log_fields() {
	return array( 'id', 'timestamp', 'queued_at', 'sender_id', 'sender_name', 'event_id', 'event_title', 'status_filter', 'subject', 'sent_count', 'failed_count', 'skipped_count' );
}

/**
 * Drops expired entries and fields outside the allowlist from a stored log (#768).
 *
 * @param mixed    $log Stored log value.
 * @param int|null $now Unix timestamp; defaults to now.
 * @return array<int, array<string, mixed>> Entries oldest first, at most 50.
 */
function rytkoset_theme_normalize_event_messaging_log( $log, $now = null ) {
	if ( ! is_array( $log ) ) {
		return array();
	}

	// The site clock, like current_time() that writes the entry timestamps.
	$now    = null === $now ? current_datetime()->getTimestamp() : (int) $now;
	$cutoff = $now - ( rytkoset_theme_get_event_messaging_log_retention_days() * DAY_IN_SECONDS );
	$fields = array_flip( rytkoset_theme_get_event_messaging_log_fields() );
	$kept   = array();

	foreach ( $log as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}

		$completed = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) ( $entry['timestamp'] ?? '' ), wp_timezone() );

		// An entry without a readable completion time cannot be aged, so it is dropped.
		if ( ! $completed instanceof DateTimeImmutable || $completed->getTimestamp() < $cutoff ) {
			continue;
		}

		$kept[] = array_intersect_key( $entry, $fields );
	}

	return array_slice( $kept, -50 );
}

/**
 * Stores the messaging log when its normalized form differs from the stored value (#768).
 *
 * @param array $log Normalized log.
 * @param mixed $stored Previously stored value.
 * @return void
 */
function rytkoset_theme_save_event_messaging_log( $log, $stored ) {
	if ( $log === $stored ) {
		return;
	}

	if ( empty( $log ) ) {
		delete_option( rytkoset_theme_get_event_messaging_log_option_key() );
		return;
	}

	update_option( rytkoset_theme_get_event_messaging_log_option_key(), $log, false );
}

/**
 * Appends an entry to the messaging log option (FIFO, max 50 entries, #768 retention).
 *
 * @param array $entry Log entry payload.
 * @return void
 */
function rytkoset_theme_append_event_messaging_log( $entry ) {
	$stored = get_option( rytkoset_theme_get_event_messaging_log_option_key(), array() );
	$log    = is_array( $stored ) ? $stored : array();
	$log[]  = $entry;

	rytkoset_theme_save_event_messaging_log( rytkoset_theme_normalize_event_messaging_log( $log ), $stored );
}

/**
 * Removes expired messaging log entries and legacy fields (#768).
 *
 * Runs on the daily registration anonymization cron, so the retention also holds
 * when no new message completes.
 *
 * @return void
 */
function rytkoset_theme_prune_event_messaging_log() {
	$stored = get_option( rytkoset_theme_get_event_messaging_log_option_key(), array() );

	rytkoset_theme_save_event_messaging_log( rytkoset_theme_normalize_event_messaging_log( $stored ), $stored );
}
add_action( 'rytkoset_theme_event_registration_anonymization', 'rytkoset_theme_prune_event_messaging_log' );

/**
 * Returns the latest messaging log entries (newest first).
 *
 * Expired entries are hidden even before the daily cleanup removes them.
 *
 * @param int $limit Maximum number of entries to return.
 * @return array
 */
function rytkoset_theme_get_event_messaging_log( $limit = 20 ) {
	$log = rytkoset_theme_normalize_event_messaging_log( get_option( rytkoset_theme_get_event_messaging_log_option_key(), array() ) );

	if ( empty( $log ) ) {
		return array();
	}

	$log = array_reverse( $log );

	if ( $limit > 0 && count( $log ) > $limit ) {
		$log = array_slice( $log, 0, $limit );
	}

	return $log;
}

/**
 * Returns the hourly send limit for event participant messaging.
 *
 * @return int
 */
function rytkoset_theme_get_event_messaging_hourly_limit() {
	return 18;
}

/**
 * Returns the option key used for the messaging queue.
 *
 * @return string
 */
function rytkoset_theme_get_event_messaging_queue_option_key() {
	return 'rytkoset_event_messaging_queue';
}

/**
 * Returns the option key used for rolling send attempt timestamps.
 *
 * @return string
 */
function rytkoset_theme_get_event_messaging_send_attempts_option_key() {
	return 'rytkoset_event_messaging_send_attempts';
}

/**
 * Returns the cron hook name used for processing the messaging queue.
 *
 * @return string
 */
function rytkoset_theme_get_event_messaging_cron_hook() {
	return 'rytkoset_process_event_messaging_queue';
}

/**
 * Returns the event messaging queue.
 *
 * @return array
 */
function rytkoset_theme_get_event_messaging_queue() {
	$queue = get_option( rytkoset_theme_get_event_messaging_queue_option_key(), array() );

	if ( ! is_array( $queue ) ) {
		return array();
	}

	return array_values( $queue );
}

/**
 * Stores the event messaging queue as a non-autoloaded option.
 *
 * @param array $queue Queue entries.
 * @return void
 */
function rytkoset_theme_update_event_messaging_queue( $queue ) {
	update_option( rytkoset_theme_get_event_messaging_queue_option_key(), array_values( $queue ), false );
}

/**
 * Returns the option name of a messaging queue lock (#747).
 *
 * @param string $name Lock name: `process` (one queue run) or `queue` (one read-modify-write).
 * @return string
 */
function rytkoset_theme_get_event_messaging_lock_option_name( $name ) {
	return 'rytkoset_event_messaging_' . sanitize_key( (string) $name ) . '_lock';
}

/**
 * Atomically acquires a messaging queue lock (#747).
 *
 * `add_option()` is not atomic (its INSERT overwrites on a duplicate key), so the
 * lock uses the same `INSERT IGNORE` WordPress core uses for its upgrader lock:
 * the unique `option_name` index lets exactly one request insert the row. A lock
 * older than `$timeout` is taken over with a compare-and-swap `UPDATE`, so two
 * requests cannot both inherit the same stale lock.
 *
 * The stored value is `<unix time>|<random owner token>`. The token lets a request
 * release or renew only a lock it still owns.
 *
 * @param string $name    Lock name.
 * @param int    $timeout Seconds after which a held lock counts as abandoned.
 * @return bool True when this request holds the lock.
 */
function rytkoset_theme_acquire_event_messaging_lock( $name, $timeout ) {
	global $wpdb;

	$option  = rytkoset_theme_get_event_messaging_lock_option_name( $name );
	$now     = time();
	$timeout = max( 1, absint( $timeout ) );
	$value   = $now . '|' . wp_generate_password( 20, false );

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
	$acquired = (bool) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'off' ) /* LOCK */", $option, $value ) );

	wp_cache_delete( $option, 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	if ( ! $acquired ) {
		$held = get_option( $option, '' );

		if ( ! is_string( $held ) || ! is_numeric( strtok( $held, '|' ) ) || (int) $held > $now - $timeout ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
		$acquired = (bool) $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s /* LOCK */", $value, $option, $held ) );

		wp_cache_delete( $option, 'options' );
	}

	if ( $acquired ) {
		$GLOBALS['rytkoset_theme_event_messaging_locks'][ $option ] = $value;
	}

	return $acquired;
}

/**
 * Extends a lock this request owns and confirms it still owns it (#747).
 *
 * @param string $name Lock name.
 * @return bool False when the lock expired and another request took it over.
 */
function rytkoset_theme_renew_event_messaging_lock( $name ) {
	global $wpdb;

	$option = rytkoset_theme_get_event_messaging_lock_option_name( $name );
	$owned  = (string) ( $GLOBALS['rytkoset_theme_event_messaging_locks'][ $option ] ?? '' );

	if ( '' === $owned ) {
		return false;
	}

	$value = time() . '|' . substr( (string) strstr( $owned, '|' ), 1 );

	if ( $value === $owned ) {
		// Same second: nothing to write, but ownership still has to be confirmed.
		wp_cache_delete( $option, 'options' );

		return get_option( $option, '' ) === $owned;
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
	$renewed = (bool) $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s /* LOCK */", $value, $option, $owned ) );

	wp_cache_delete( $option, 'options' );

	if ( $renewed ) {
		$GLOBALS['rytkoset_theme_event_messaging_locks'][ $option ] = $value;
	} else {
		unset( $GLOBALS['rytkoset_theme_event_messaging_locks'][ $option ] );
	}

	return $renewed;
}

/**
 * Releases a messaging queue lock, but only when this request still owns it (#747).
 *
 * A request whose lock expired and was taken over must not delete the new owner's lock.
 *
 * @param string $name Lock name.
 * @return void
 */
function rytkoset_theme_release_event_messaging_lock( $name ) {
	global $wpdb;

	$option = rytkoset_theme_get_event_messaging_lock_option_name( $name );
	$owned  = (string) ( $GLOBALS['rytkoset_theme_event_messaging_locks'][ $option ] ?? '' );

	if ( '' === $owned ) {
		return;
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE `option_name` = %s AND `option_value` = %s /* LOCK */", $option, $owned ) );

	wp_cache_delete( $option, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	unset( $GLOBALS['rytkoset_theme_event_messaging_locks'][ $option ] );
}

/**
 * Reads the queue from the database, bypassing this request's option cache (#747).
 *
 * `get_option()` serves a per-request cached copy, which would hide a job another
 * request added after this request first read the queue.
 *
 * @return array
 */
function rytkoset_theme_get_fresh_event_messaging_queue() {
	wp_cache_delete( rytkoset_theme_get_event_messaging_queue_option_key(), 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	return rytkoset_theme_get_event_messaging_queue();
}

/**
 * Runs one read-modify-write of the queue under the short queue lock (#747).
 *
 * Every queue write goes through this helper, so a job added while the cron run
 * is sending cannot be overwritten and a sent recipient cannot return to pending.
 *
 * @param callable $mutator     Receives the current queue and returns the new queue.
 * @param int      $max_wait_ms Longest time to wait for the lock, in milliseconds.
 * @return bool True when the queue was updated under the lock. False means nothing was written.
 */
function rytkoset_theme_mutate_event_messaging_queue( $mutator, $max_wait_ms = 5000 ) {
	$waited_ms = 0;

	while ( ! rytkoset_theme_acquire_event_messaging_lock( 'queue', 30 ) ) {
		if ( $waited_ms >= $max_wait_ms ) {
			return false;
		}

		usleep( 100000 );
		$waited_ms += 100;
	}

	try {
		$queue = call_user_func( $mutator, rytkoset_theme_get_fresh_event_messaging_queue() );

		// A request that stalled past the lease may have lost the lock; it must not write.
		if ( ! rytkoset_theme_renew_event_messaging_lock( 'queue' ) ) {
			return false;
		}

		rytkoset_theme_update_event_messaging_queue( is_array( $queue ) ? $queue : array() );
	} finally {
		rytkoset_theme_release_event_messaging_lock( 'queue' );
	}

	return true;
}

/**
 * Returns pruned send attempt timestamps from the last rolling hour.
 *
 * @param int|null $now Current Unix timestamp.
 * @return int[]
 */
function rytkoset_theme_get_event_messaging_send_attempts( $now = null ) {
	$now      = null === $now ? time() : absint( $now );
	$cutoff   = $now - HOUR_IN_SECONDS;
	$attempts = get_option( rytkoset_theme_get_event_messaging_send_attempts_option_key(), array() );

	if ( ! is_array( $attempts ) ) {
		return array();
	}

	$recent_attempts = array();

	foreach ( $attempts as $timestamp ) {
		$timestamp = absint( $timestamp );

		if ( $timestamp > $cutoff && $timestamp <= $now ) {
			$recent_attempts[] = $timestamp;
		}
	}

	return $recent_attempts;
}

/**
 * Stores send attempt timestamps as a non-autoloaded option.
 *
 * @param int[] $attempts Unix timestamps.
 * @return void
 */
function rytkoset_theme_update_event_messaging_send_attempts( $attempts ) {
	$clean_attempts = array();

	foreach ( $attempts as $timestamp ) {
		$timestamp = absint( $timestamp );

		if ( $timestamp > 0 ) {
			$clean_attempts[] = $timestamp;
		}
	}

	update_option( rytkoset_theme_get_event_messaging_send_attempts_option_key(), $clean_attempts, false );
}

/**
 * Counts pending recipients for a queued messaging job.
 *
 * @param array $job Queue job.
 * @return int
 */
function rytkoset_theme_get_event_messaging_pending_recipient_count( $job ) {
	$recipients = isset( $job['recipients'] ) && is_array( $job['recipients'] ) ? $job['recipients'] : array();
	$count      = 0;

	foreach ( $recipients as $recipient ) {
		if ( 'pending' === (string) ( $recipient['status'] ?? 'pending' ) ) {
			++$count;
		}
	}

	return $count;
}

/**
 * Returns a human-readable status for a queued messaging job.
 *
 * @param array $job Queue job.
 * @return string
 */
function rytkoset_theme_get_event_messaging_job_status_label( $job ) {
	$pending = rytkoset_theme_get_event_messaging_pending_recipient_count( $job );

	if ( 0 === $pending ) {
		return __( 'Valmis', 'rytkoset-theme' );
	}

	if ( (int) ( $job['sent_count'] ?? 0 ) > 0 || (int) ( $job['failed_count'] ?? 0 ) > 0 ) {
		return __( 'Käsittelyssä', 'rytkoset-theme' );
	}

	return __( 'Jonossa', 'rytkoset-theme' );
}

/**
 * Queues an event participant message for cron-based sending.
 *
 * @param array $args Job arguments.
 * @return string Queued job ID, or empty string on failure.
 */
function rytkoset_theme_enqueue_event_messaging_job( $args ) {
	$raw_recipients = isset( $args['recipients'] ) && is_array( $args['recipients'] ) ? $args['recipients'] : array();
	$recipients     = array();

	foreach ( $raw_recipients as $recipient ) {
		$email = sanitize_email( (string) ( $recipient['email'] ?? '' ) );

		if ( '' === $email || ! is_email( $email ) ) {
			continue;
		}

		$recipients[] = array(
			'email'                  => $email,
			'name'                   => sanitize_text_field( (string) ( $recipient['name'] ?? '' ) ),
			'event_title'            => sanitize_text_field( (string) ( $recipient['event_title'] ?? '' ) ),
			'additional_participant' => ! empty( $recipient['additional_participant'] ),
			'status'                 => 'pending',
			'sent_at'                => '',
			'failed_at'              => '',
		);
	}

	if ( empty( $recipients ) ) {
		return '';
	}

	$body    = trim( (string) ( $args['body'] ?? '' ) );
	$subject = sanitize_text_field( (string) ( $args['subject'] ?? '' ) );

	if ( '' === $subject || '' === $body ) {
		return '';
	}

	$job = array(
		'id'            => uniqid( 'msg_', true ),
		'created_at'    => current_time( 'mysql' ),
		'sender_id'     => absint( $args['sender_id'] ?? 0 ),
		'sender_name'   => sanitize_text_field( (string) ( $args['sender_name'] ?? '' ) ),
		'reply_to'      => sanitize_email( (string) ( $args['reply_to'] ?? '' ) ),
		'event_id'      => absint( $args['event_id'] ?? 0 ),
		'event_title'   => sanitize_text_field( (string) ( $args['event_title'] ?? '' ) ),
		'status_filter' => sanitize_key( (string) ( $args['status_filter'] ?? '' ) ),
		'status_label'  => sanitize_text_field( (string) ( $args['status_label'] ?? '' ) ),
		'subject'       => $subject,
		'body'          => $body,
		'total_count'   => count( $recipients ),
		'sent_count'    => 0,
		'failed_count'  => 0,
		'skipped_count' => absint( $args['skipped_count'] ?? 0 ),
		'last_sent_at'  => '',
		'completed_at'  => '',
		'recipients'    => $recipients,
	);

	$queued = rytkoset_theme_mutate_event_messaging_queue(
		static function ( $queue ) use ( $job ) {
			$queue[] = $job;

			return $queue;
		}
	);

	if ( ! $queued ) {
		return '';
	}

	rytkoset_theme_ensure_event_messaging_cron_scheduled();

	return $job['id'];
}

/**
 * Adds a five-minute cron schedule for event message queue processing.
 *
 * @param array $schedules Registered schedules.
 * @return array
 */
function rytkoset_theme_add_event_messaging_cron_schedule( $schedules ) {
	if ( ! isset( $schedules['rytkoset_five_minutes'] ) ) {
		$schedules['rytkoset_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes', 'rytkoset-theme' ),
		);
	}

	return $schedules;
}
add_filter( 'cron_schedules', 'rytkoset_theme_add_event_messaging_cron_schedule' );

/**
 * Ensures the recurring event messaging queue processor is scheduled.
 *
 * @return void
 */
function rytkoset_theme_ensure_event_messaging_cron_scheduled() {
	$hook = rytkoset_theme_get_event_messaging_cron_hook();

	if ( ! wp_next_scheduled( $hook ) ) {
		wp_schedule_event( time() + ( 5 * MINUTE_IN_SECONDS ), 'rytkoset_five_minutes', $hook );
	}
}
add_action( 'init', 'rytkoset_theme_ensure_event_messaging_cron_scheduled' );

/**
 * Clears the event messaging cron hook when the theme is switched.
 *
 * @return void
 */
function rytkoset_theme_clear_event_messaging_cron() {
	wp_clear_scheduled_hook( rytkoset_theme_get_event_messaging_cron_hook() );
}
add_action( 'switch_theme', 'rytkoset_theme_clear_event_messaging_cron' );

/**
 * Adds a completed queued job to the existing aggregate messaging log.
 *
 * @param array $job Queue job.
 * @return void
 */
function rytkoset_theme_append_completed_event_messaging_job_to_log( $job ) {
	$completed_at = (string) ( $job['completed_at'] ?? '' );

	rytkoset_theme_append_event_messaging_log(
		array(
			'id'            => (string) ( $job['id'] ?? uniqid( 'msg_', true ) ),
			'timestamp'     => '' !== $completed_at ? $completed_at : current_time( 'mysql' ),
			'queued_at'     => (string) ( $job['created_at'] ?? '' ),
			'sender_id'     => (int) ( $job['sender_id'] ?? 0 ),
			'sender_name'   => (string) ( $job['sender_name'] ?? '' ),
			'event_id'      => (int) ( $job['event_id'] ?? 0 ),
			'event_title'   => (string) ( $job['event_title'] ?? '' ),
			'status_filter' => (string) ( $job['status_filter'] ?? '' ),
			'subject'       => (string) ( $job['subject'] ?? '' ),
			'sent_count'    => (int) ( $job['sent_count'] ?? 0 ),
			'failed_count'  => (int) ( $job['failed_count'] ?? 0 ),
			'skipped_count' => (int) ( $job['skipped_count'] ?? 0 ),
		)
	);
}

/**
 * Sends a queued message to one recipient.
 *
 * @param array  $job           Queue job.
 * @param array  $recipient     Recipient entry of the job.
 * @param array  $headers       Mail headers of the job.
 * @param string $feedback_link Feedback link of the job's event, or an empty string.
 * @return bool True when wp_mail() accepted the message.
 */
function rytkoset_theme_send_event_messaging_recipient( $job, $recipient, $headers, $feedback_link ) {
	$message = rytkoset_theme_personalize_event_message(
		(string) ( $job['body'] ?? '' ),
		sanitize_text_field( (string) ( $recipient['name'] ?? '' ) ),
		sanitize_text_field( (string) ( $recipient['event_title'] ?? '' ) ),
		$feedback_link
	);

	if ( ! empty( $recipient['additional_participant'] ) ) {
		$message    .= "\n\n" . __( 'Saat tämän viestin, koska tapahtumaan ilmoittautunut henkilö antoi sähköpostiosoitteesi ilmoittautumisen yhteydessä. Osoitetta käytetään vain tämän tapahtuman viestintään ja palautepyyntöön, ei uutiskirjeisiin tai markkinointiin. Jos et halua näitä viestejä, vastaa tähän viestiin ja pyydä osoitteesi poistamista.', 'rytkoset-theme' );
		$privacy_url = get_privacy_policy_url();
		if ( $privacy_url ) {
			$message .= "\n" . __( 'Tietosuojaseloste: ', 'rytkoset-theme' ) . $privacy_url;
		}
	}

	return (bool) wp_mail( sanitize_email( (string) ( $recipient['email'] ?? '' ) ), (string) ( $job['subject'] ?? '' ), $message, $headers );
}

/**
 * Sends one job's pending recipients within the remaining send allowance.
 *
 * @param array $job       Queue job.
 * @param int   $available Send attempts still allowed in this run.
 * @param int[] $attempts  Send attempt timestamps of the rolling hour.
 * @return array{job:array,available:int,attempts:int[]} Updated job, allowance and attempts.
 */
function rytkoset_theme_process_event_messaging_job( $job, $available, $attempts ) {
	$recipients = isset( $job['recipients'] ) && is_array( $job['recipients'] ) ? $job['recipients'] : array();
	$headers    = array( 'Content-Type: text/plain; charset=UTF-8' );
	$reply_to   = sanitize_email( (string) ( $job['reply_to'] ?? '' ) );

	if ( '' !== $reply_to && is_email( $reply_to ) ) {
		$headers[] = 'Reply-To: ' . $reply_to;
	}

	// Resolved once per job, not per recipient: the link carries no
	// per-recipient token (#666). Empty for a "kaikki tapahtumat"
	// broadcast (event_id 0), since one link cannot represent several events.
	$feedback_link = function_exists( 'rytkoset_theme_get_event_feedback_public_url' )
		? rytkoset_theme_get_event_feedback_public_url( (int) ( $job['event_id'] ?? 0 ) )
		: '';

	$current_recipients = null;

	foreach ( $recipients as $index => $recipient ) {
		if ( $available <= 0 ) {
			break;
		}

		if ( 'pending' !== (string) ( $recipient['status'] ?? 'pending' ) ) {
			continue;
		}

		$email = sanitize_email( (string) ( $recipient['email'] ?? '' ) );

		if ( '' === $email || ! is_email( $email ) ) {
			$recipients[ $index ]['status']    = 'failed';
			$recipients[ $index ]['failed_at'] = current_time( 'mysql' );
			$job['failed_count']               = (int) ( $job['failed_count'] ?? 0 ) + 1;
			continue;
		}

		// Rebuild the audience at the start of each sending batch. The stored
		// addresses still define who was selected when the job was queued.
		if ( null === $current_recipients ) {
			$audience           = rytkoset_theme_get_event_messaging_recipients( (int) ( $job['event_id'] ?? 0 ), (string) ( $job['status_filter'] ?? '' ), true );
			$current_recipients = $audience['recipients'];
		}

		$current_recipient = $current_recipients[ strtolower( $email ) ] ?? null;

		if ( null === $current_recipient ) {
			$recipients[ $index ] = array( 'status' => 'skipped' );
			$job['skipped_count'] = (int) ( $job['skipped_count'] ?? 0 ) + 1;
			continue;
		}

		$attempts[] = time();
		$ok         = rytkoset_theme_send_event_messaging_recipient( $job, $current_recipient, $headers, $feedback_link );
		$sent_at    = current_time( 'mysql' );

		if ( $ok ) {
			$recipients[ $index ]['status']  = 'sent';
			$recipients[ $index ]['sent_at'] = $sent_at;
			$job['sent_count']               = (int) ( $job['sent_count'] ?? 0 ) + 1;
		} else {
			$recipients[ $index ]['status']    = 'failed';
			$recipients[ $index ]['failed_at'] = $sent_at;
			$job['failed_count']               = (int) ( $job['failed_count'] ?? 0 ) + 1;
		}

		$job['last_sent_at'] = $sent_at;
		--$available;
	}

	$job['recipients'] = $recipients;

	return array(
		'job'       => $job,
		'available' => $available,
		'attempts'  => $attempts,
	);
}

/**
 * Writes one processed job back to the queue without touching other jobs (#747).
 *
 * The queue is re-read under the queue lock and only the job with the same ID is
 * replaced, or removed when it has no pending recipients left. Jobs added while
 * the run was sending are therefore kept.
 *
 * @param array $job Processed queue job.
 * @return bool True when the queue was written under the lock. False means the job's
 *              progress was not stored and the run must stop.
 */
function rytkoset_theme_commit_event_messaging_job( $job ) {
	$job_id    = (string) ( $job['id'] ?? '' );
	$completed = 0 === rytkoset_theme_get_event_messaging_pending_recipient_count( $job );
	$mutator   = static function ( $queue ) use ( $job, $job_id, $completed ) {
		$next_queue = array();

		foreach ( $queue as $queued_job ) {
			if ( '' === $job_id || (string) ( $queued_job['id'] ?? '' ) !== $job_id ) {
				$next_queue[] = $queued_job;
			} elseif ( ! $completed ) {
				$next_queue[] = $job;
			}
		}

		return $next_queue;
	};

	// The wait is longer than the queue lock's 30-second lease, so an abandoned lock
	// is taken over instead of being bypassed. The queue is never written unlocked.
	/**
	 * Filters how long a processed job waits for the queue lock, in milliseconds.
	 *
	 * @param int $wait_ms Wait in milliseconds. Default 45000.
	 */
	$wait_ms = absint( apply_filters( 'rytkoset_theme_event_messaging_commit_wait_ms', 45000 ) );

	return rytkoset_theme_mutate_event_messaging_queue( $mutator, $wait_ms );
}

/**
 * Processes pending event participant messages within the rolling hourly limit.
 *
 * Only one run at a time holds the `process` lock. Progress is written back job
 * by job, so an interrupted run cannot resend more than the job it was working on.
 *
 * @return void
 */
function rytkoset_theme_process_event_messaging_queue() {
	if ( ! rytkoset_theme_acquire_event_messaging_lock( 'process', 10 * MINUTE_IN_SECONDS ) ) {
		return;
	}

	try {
		$attempts  = rytkoset_theme_get_event_messaging_send_attempts( time() );
		$available = max( 0, rytkoset_theme_get_event_messaging_hourly_limit() - count( $attempts ) );

		foreach ( rytkoset_theme_get_fresh_event_messaging_queue() as $job ) {
			$has_pending = rytkoset_theme_get_event_messaging_pending_recipient_count( $job ) > 0;

			if ( $has_pending && $available <= 0 ) {
				break;
			}

			$result    = rytkoset_theme_process_event_messaging_job( $job, $available, $attempts );
			$job       = $result['job'];
			$available = $result['available'];
			$attempts  = $result['attempts'];

			$completed = 0 === rytkoset_theme_get_event_messaging_pending_recipient_count( $job );

			if ( $completed ) {
				$job['completed_at'] = current_time( 'mysql' );
			}

			rytkoset_theme_update_event_messaging_send_attempts( $attempts );

			// The run stops when its progress cannot be stored.
			if ( ! rytkoset_theme_commit_event_messaging_job( $job ) ) {
				break;
			}

			if ( $completed ) {
				rytkoset_theme_append_completed_event_messaging_job_to_log( $job );
			}

			// A long run keeps its lock fresh so a later cron run does not take it over,
			// and stops when it no longer owns the lock.
			if ( ! rytkoset_theme_renew_event_messaging_lock( 'process' ) ) {
				break;
			}
		}

		rytkoset_theme_update_event_messaging_send_attempts( $attempts );
	} finally {
		rytkoset_theme_release_event_messaging_lock( 'process' );
	}
}
add_action( 'rytkoset_process_event_messaging_queue', 'rytkoset_theme_process_event_messaging_queue' );

/**
 * Registers the bulk messaging submenu under the Events CPT.
 */
function rytkoset_theme_register_event_messaging_admin_page() {
	add_submenu_page(
		'edit.php?post_type=rytkoset_event',
		__( 'Viestintä', 'rytkoset-theme' ),
		__( 'Viestintä', 'rytkoset-theme' ),
		'edit_others_event_registrations',
		'rytkoset-event-messaging',
		'rytkoset_theme_render_event_messaging_admin_page'
	);
}
add_action( 'admin_menu', 'rytkoset_theme_register_event_messaging_admin_page' );

/**
 * Combines queued jobs and the sent log into one list for the admin page (#696).
 *
 * Queued jobs come first, newest log entries after them.
 *
 * @param array $queue Queue jobs.
 * @param array $log   Log entries.
 * @return array<int, array{subject:string,event_title:string,sender_name:string,status_label:string,variant:string,recipients:int,sent:int,failed:int,skipped:int,time:string}>
 */
function rytkoset_theme_get_event_messaging_overview_rows( $queue, $log ) {
	$rows = array();

	foreach ( (array) $queue as $job ) {
		if ( ! is_array( $job ) ) {
			continue;
		}

		$pending = rytkoset_theme_get_event_messaging_pending_recipient_count( $job );
		$total   = isset( $job['recipients'] ) && is_array( $job['recipients'] ) ? count( $job['recipients'] ) : 0;
		$rows[]  = array(
			'subject'      => (string) ( $job['subject'] ?? '' ),
			'event_title'  => (string) ( $job['event_title'] ?? '' ),
			'sender_name'  => (string) ( $job['sender_name'] ?? '' ),
			'status_label' => 0 === $pending
				? __( 'Valmis', 'rytkoset-theme' )
				/* translators: 1: messages still waiting, 2: all recipients of the job */
				: sprintf( __( 'Jonossa, %1$d / %2$d jäljellä', 'rytkoset-theme' ), $pending, $total ),
			'variant'      => 0 === $pending ? 'success' : 'info',
			'recipients'   => $total,
			'sent'         => (int) ( $job['sent_count'] ?? 0 ),
			'failed'       => (int) ( $job['failed_count'] ?? 0 ),
			'skipped'      => (int) ( $job['skipped_count'] ?? 0 ),
			'time'         => (string) ( $job['created_at'] ?? '' ),
		);
	}

	foreach ( (array) $log as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}

		$sent   = (int) ( $entry['sent_count'] ?? 0 );
		$failed = (int) ( $entry['failed_count'] ?? 0 );
		$label  = __( 'Lähetetty', 'rytkoset-theme' );
		$style  = $failed > 0 ? 'warning' : 'success';

		if ( 0 === $sent ) {
			$label = $failed > 0 ? __( 'Epäonnistui', 'rytkoset-theme' ) : __( 'Ohitettu', 'rytkoset-theme' );
			$style = $failed > 0 ? 'error' : 'neutral';
		}

		$rows[] = array(
			'subject'      => (string) ( $entry['subject'] ?? '' ),
			'event_title'  => (string) ( $entry['event_title'] ?? '' ),
			'sender_name'  => (string) ( $entry['sender_name'] ?? '' ),
			'status_label' => $label,
			'variant'      => $style,
			'recipients'   => $sent + $failed,
			'sent'         => $sent,
			'failed'       => $failed,
			'skipped'      => (int) ( $entry['skipped_count'] ?? 0 ),
			'time'         => (string) ( $entry['timestamp'] ?? '' ),
		);
	}

	return $rows;
}

/**
 * Renders the bulk messaging admin page.
 */
function rytkoset_theme_render_event_messaging_admin_page() {
	if ( ! current_user_can( 'edit_others_event_registrations' ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta tarkastella tätä sivua.', 'rytkoset-theme' ) );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin list filters.
	$selected_event  = isset( $_GET['event_id'] ) ? absint( wp_unslash( $_GET['event_id'] ) ) : 0;
	$selected_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$status_options = rytkoset_theme_get_event_participants_admin_status_options();

	if ( ! isset( $status_options[ $selected_status ] ) ) {
		$selected_status = '';
	}

	$events = rytkoset_theme_get_event_participants_admin_events();

	if ( $selected_event > 0 && 'rytkoset_event' !== get_post_type( $selected_event ) ) {
		$selected_event = 0;
	}

	$result          = rytkoset_theme_get_event_messaging_recipients( $selected_event, $selected_status );
	$recipients      = $result['recipients'];
	$skipped_count   = $result['skipped'];
	$recipient_count = count( $recipients );

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only redirect feedback set by nonce-protected messaging actions.
	$notice = isset( $_GET['messaging_notice'] ) ? sanitize_key( wp_unslash( $_GET['messaging_notice'] ) ) : '';
	$sent   = isset( $_GET['sent'] ) ? absint( wp_unslash( $_GET['sent'] ) ) : 0;
	$failed = isset( $_GET['failed'] ) ? absint( wp_unslash( $_GET['failed'] ) ) : 0;
	$skip   = isset( $_GET['skipped'] ) ? absint( wp_unslash( $_GET['skipped'] ) ) : 0;
	$queued = isset( $_GET['queued'] ) ? absint( wp_unslash( $_GET['queued'] ) ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$queue_entries     = rytkoset_theme_get_event_messaging_queue();
	$recent_attempts   = rytkoset_theme_get_event_messaging_send_attempts();
	$hourly_limit      = rytkoset_theme_get_event_messaging_hourly_limit();
	$available_attempt = max( 0, $hourly_limit - count( $recent_attempts ) );

	$participants_url = add_query_arg(
		array(
			'post_type' => 'rytkoset_event',
			'page'      => 'rytkoset-event-participants',
			'event_id'  => $selected_event,
			'status'    => $selected_status,
		),
		admin_url( 'edit.php' )
	);
	$overview_rows    = rytkoset_theme_get_event_messaging_overview_rows( $queue_entries, rytkoset_theme_get_event_messaging_log( 20 ) );

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Tapahtumien viestintä', 'rytkoset-theme' ); ?></h1>
		<p class="description"><?php esc_html_e( 'Lisää sähköpostiviesti tapahtuman osallistujien lähetysjonoon kolmessa vaiheessa.', 'rytkoset-theme' ); ?></p>

		<?php if ( 'queued' === $notice ) : ?>
			<div class="notice notice-success is-dismissible">
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: queued recipients, 2: skipped recipients, 3: hourly limit */
							__( 'Viesti lisättiin lähetysjonoon. Vastaanottajia %1$d, ohitettuja (ei osoitetta) %2$d. Jono lähettää enintään %3$d viestiä tunnissa.', 'rytkoset-theme' ),
							$queued,
							$skip,
							$hourly_limit
						)
					);
					?>
				</p>
			</div>
		<?php elseif ( 'sent' === $notice ) : ?>
			<div class="notice notice-success is-dismissible">
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: sent, 2: failed, 3: skipped */
							__( 'Viesti lähetetty. Onnistuneita %1$d, epäonnistuneita %2$d, ohitettuja (ei osoitetta) %3$d.', 'rytkoset-theme' ),
							$sent,
							$failed,
							$skip
						)
					);
					?>
				</p>
			</div>
		<?php elseif ( 'error_empty' === $notice ) : ?>
			<div class="notice notice-error is-dismissible">
				<p><?php esc_html_e( 'Aihe ja viesti ovat pakollisia.', 'rytkoset-theme' ); ?></p>
			</div>
		<?php elseif ( 'error_feedback_deadline' === $notice ) : ?>
			<div class="notice notice-error is-dismissible">
				<p><?php esc_html_e( 'Palautekyselyn määräpäivä on ohitettu. Päivitä määräpäivä tapahtuman asetuksissa ennen palautepyynnön lähettämistä.', 'rytkoset-theme' ); ?></p>
			</div>
		<?php elseif ( 'error_no_recipients' === $notice ) : ?>
			<div class="notice notice-error is-dismissible">
				<p><?php esc_html_e( 'Valitulla suodatuksella ei ole yhtään vastaanottajaa.', 'rytkoset-theme' ); ?></p>
			</div>
		<?php endif; ?>

		<div class="ra-steps">
			<div class="postbox" id="rytkoset-messaging-recipients">
				<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Valitse vastaanottajat', 'rytkoset-theme' ); ?></h2></div>
				<div class="inside">
					<form method="get" id="rytkoset-event-messaging-filter" class="ra-actions">
						<input type="hidden" name="post_type" value="rytkoset_event" />
						<input type="hidden" name="page" value="rytkoset-event-messaging" />

						<?php // Before the selects so the advance notice (WCAG 3.2.2) is read first; event-messaging-admin.js links it with aria-describedby. ?>
						<p class="description hide-if-no-js" id="rytkoset-event-messaging-filter-help"><?php esc_html_e( 'Vastaanottajat päivittyvät heti, kun valitset tapahtuman tai tilan. Sivu latautuu uudelleen; kirjoittamasi viesti säilyy.', 'rytkoset-theme' ); ?></p>

						<label for="rytkoset-event-messaging-event">
							<?php esc_html_e( 'Tapahtuma:', 'rytkoset-theme' ); ?>
						</label>
						<select name="event_id" id="rytkoset-event-messaging-event">
							<option value="0"><?php esc_html_e( 'Kaikki tapahtumat', 'rytkoset-theme' ); ?></option>
							<?php foreach ( $events as $event ) : ?>
								<?php
								$event_date   = rytkoset_theme_get_event_date_display( $event->ID );
								$option_label = $event->post_title;

								if ( '' !== $event_date ) {
									$option_label .= ' (' . $event_date . ')';
								}
								?>
								<option value="<?php echo esc_attr( $event->ID ); ?>" <?php selected( $selected_event, $event->ID ); ?>>
									<?php echo esc_html( $option_label ); ?>
								</option>
							<?php endforeach; ?>
						</select>

						<label for="rytkoset-event-messaging-status">
							<?php esc_html_e( 'Status:', 'rytkoset-theme' ); ?>
						</label>
						<select name="status" id="rytkoset-event-messaging-status">
							<?php foreach ( $status_options as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected_status, $value ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>

						<?php // Without JavaScript the explicit button remains; with it the page updates on change (see the advisory text). ?>
						<?php submit_button( __( 'Päivitä vastaanottajat', 'rytkoset-theme' ), 'secondary hide-if-js', '', false ); ?>
					</form>
					<div class="notice notice-warning inline" id="rytkoset-event-messaging-filter-error" role="alert" hidden>
						<p><?php esc_html_e( 'Kirjoittamaasi viestiä ei voitu tallentaa selaimeen, joten sivua ei päivitetty. Kopioi viesti talteen ja paina Päivitä vastaanottajat. Lähetys on pois käytöstä, kunnes vastaanottajat on päivitetty.', 'rytkoset-theme' ); ?></p>
					</div>

					<div class="notice notice-info inline">
						<p>
							<strong>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: recipient count */
										_n( '%d vastaanottaja.', '%d vastaanottajaa.', $recipient_count, 'rytkoset-theme' ),
										$recipient_count
									)
								);
								?>
							</strong>
							<?php if ( $skipped_count > 0 ) : ?>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: participants without an email address */
										_n( '%d osallistujalta puuttuu sähköpostiosoite.', '%d osallistujalta puuttuu sähköpostiosoite.', $skipped_count, 'rytkoset-theme' ),
										$skipped_count
									)
								);
								?>
							<?php endif; ?>
							<a href="<?php echo esc_url( $participants_url ); ?>"><?php esc_html_e( 'Näytä osallistujat', 'rytkoset-theme' ); ?></a>
						</p>
					</div>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="rytkoset-event-messaging-form">
				<input type="hidden" name="action" value="rytkoset_send_event_participants_message" />
				<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $selected_event ); ?>" />
				<input type="hidden" name="status" value="<?php echo esc_attr( $selected_status ); ?>" />
				<?php wp_nonce_field( 'rytkoset_send_event_participants_message', 'rytkoset_event_messaging_nonce' ); ?>

				<div class="postbox" id="rytkoset-messaging-compose">
					<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Kirjoita viesti', 'rytkoset-theme' ); ?></h2></div>
					<div class="inside">
						<table class="form-table" role="presentation">
							<tbody>
								<tr>
									<th scope="row">
										<label for="rytkoset-event-messaging-subject"><?php esc_html_e( 'Aihe', 'rytkoset-theme' ); ?></label>
									</th>
									<td>
										<input
											type="text"
											name="subject"
											id="rytkoset-event-messaging-subject"
											class="large-text"
											required
											maxlength="200"
										/>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="rytkoset-event-messaging-body"><?php esc_html_e( 'Viesti', 'rytkoset-theme' ); ?></label>
									</th>
									<td>
										<textarea
											name="body"
											id="rytkoset-event-messaging-body"
											rows="10"
											class="large-text"
											required
										></textarea>
										<p class="description">
											<?php
											echo wp_kses(
												__( 'Voit käyttää placeholdereita: <code>{nimi}</code> korvautuu osallistujan nimellä, <code>{tapahtuma}</code> tapahtuman otsikolla ja <code>{palautelinkki}</code> valitun tapahtuman palautelomakkeen osoitteella (toimii vain kun yksi tapahtuma on valittuna). Viesti lähetetään tekstimuotoisena.', 'rytkoset-theme' ),
												array( 'code' => array() )
											);
											?>
										</p>
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>

				<?php
				$button_label = 0 === $recipient_count
					? __( 'Ei vastaanottajia', 'rytkoset-theme' )
					: sprintf(
						/* translators: %d: recipient count */
						_n(
							'Lisää jonoon %d vastaanottajalle',
							'Lisää jonoon %d vastaanottajalle',
							$recipient_count,
							'rytkoset-theme'
						),
						$recipient_count
					);

				$confirm_message = sprintf(
					/* translators: 1: recipient count, 2: hourly limit */
					__( 'Lisätäänkö viesti jonoon %1$d vastaanottajalle? Jono lähettää enintään %2$d viestiä tunnissa.', 'rytkoset-theme' ),
					$recipient_count,
					$hourly_limit
				);
				?>
				<div class="postbox" id="rytkoset-messaging-send">
					<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Lisää lähetysjonoon', 'rytkoset-theme' ); ?></h2></div>
					<div class="inside">
						<div class="ra-actions">
							<button
								type="submit"
								id="rytkoset-event-messaging-submit"
								class="button button-primary"
								<?php disabled( 0 === $recipient_count ); ?>
								onclick="return confirm(<?php echo wp_json_encode( $confirm_message ); ?>);"
							>
								<?php echo esc_html( $button_label ); ?>
							</button>
							<span class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: hourly limit, 2: available send attempts */
										__( 'Jono lähettää enintään %1$d viestiä 60 minuutin aikana. Vapaita lähetyksiä nyt: %2$d.', 'rytkoset-theme' ),
										$hourly_limit,
										$available_attempt
									)
								);
								?>
							</span>
						</div>
					</div>
				</div>
			</form>
		</div>

		<?php if ( function_exists( 'rytkoset_theme_render_event_feedback_queue_section' ) ) : ?>
			<?php rytkoset_theme_render_event_feedback_queue_section( $selected_event ); ?>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Lähetysjono ja loki', 'rytkoset-theme' ); ?></h2>

		<?php if ( empty( $overview_rows ) ) : ?>
			<p><?php esc_html_e( 'Ei jonossa olevia tai lähetettyjä viestejä.', 'rytkoset-theme' ); ?></p>
		<?php else : ?>
			<?php // Explicit roles keep table semantics when the cells are restyled as cards on narrow screens. ?>
			<table class="widefat striped ra-responsive-table rytkoset-messaging-table" role="table">
				<thead role="rowgroup">
					<tr role="row">
						<th role="columnheader" scope="col" class="column-primary"><?php esc_html_e( 'Aihe', 'rytkoset-theme' ); ?></th>
						<th role="columnheader" scope="col"><?php esc_html_e( 'Tila', 'rytkoset-theme' ); ?></th>
						<th role="columnheader" scope="col"><?php esc_html_e( 'Vastaanottajia', 'rytkoset-theme' ); ?></th>
						<th role="columnheader" scope="col"><?php esc_html_e( 'Aika', 'rytkoset-theme' ); ?></th>
					</tr>
				</thead>
				<tbody role="rowgroup">
					<?php foreach ( $overview_rows as $row ) : ?>
						<tr role="row">
							<td role="cell" class="column-primary" data-colname="<?php esc_attr_e( 'Aihe', 'rytkoset-theme' ); ?>">
								<strong><?php echo esc_html( $row['subject'] ); ?></strong>
								<span class="ra-sub"><?php echo esc_html( implode( ' · ', array_filter( array( $row['event_title'], $row['sender_name'] ) ) ) ); ?></span>
							</td>
							<td role="cell" data-colname="<?php esc_attr_e( 'Tila', 'rytkoset-theme' ); ?>">
								<span class="ra-cell">
									<span class="ra-badge ra-badge--<?php echo esc_attr( $row['variant'] ); ?>"><?php echo esc_html( $row['status_label'] ); ?></span>
									<?php if ( $row['failed'] > 0 || $row['skipped'] > 0 ) : ?>
										<?php /* translators: 1: sent count, 2: failed count, 3: skipped count */ ?>
										<span class="ra-sub"><?php echo esc_html( sprintf( __( 'Lähetetty %1$d, epäonnistui %2$d, ohitettu %3$d', 'rytkoset-theme' ), $row['sent'], $row['failed'], $row['skipped'] ) ); ?></span>
									<?php endif; ?>
								</span>
							</td>
							<td role="cell" data-colname="<?php esc_attr_e( 'Vastaanottajia', 'rytkoset-theme' ); ?>"><?php echo esc_html( (string) $row['recipients'] ); ?></td>
							<td role="cell" data-colname="<?php esc_attr_e( 'Aika', 'rytkoset-theme' ); ?>"><?php echo esc_html( $row['time'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Loads the messaging page script: updates recipients on filter change and keeps
 * the message draft across that reload (#696).
 *
 * @param string $hook_suffix Admin page hook.
 * @return void
 */
function rytkoset_theme_enqueue_event_messaging_admin_script( $hook_suffix ) {
	if ( 'rytkoset_event_page_rytkoset-event-messaging' !== $hook_suffix ) {
		return;
	}

	$path = get_template_directory() . '/assets/js/event-messaging-admin.js';

	wp_enqueue_script(
		'rytkoset-event-messaging-admin',
		get_template_directory_uri() . '/assets/js/event-messaging-admin.js',
		array(),
		rytkoset_theme_get_asset_version( $path ),
		true
	);
}
add_action( 'admin_enqueue_scripts', 'rytkoset_theme_enqueue_event_messaging_admin_script' );

/**
 * Handles the bulk message form: validates input, queues recipients,
 * and redirects back to the admin page with a notice.
 *
 * @return void
 */
function rytkoset_theme_send_event_participants_message() {
	if ( ! current_user_can( 'edit_others_event_registrations' ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta lähettää viestejä.', 'rytkoset-theme' ) );
	}

	check_admin_referer( 'rytkoset_send_event_participants_message', 'rytkoset_event_messaging_nonce' );

	$event_id        = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
	$selected_status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
	$subject         = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
	$body_raw        = isset( $_POST['body'] ) ? (string) wp_unslash( $_POST['body'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized with wp_strip_all_tags() on the next line.
	$body            = trim( wp_strip_all_tags( $body_raw ) );

	$status_options = rytkoset_theme_get_event_participants_admin_status_options();

	if ( ! isset( $status_options[ $selected_status ] ) ) {
		$selected_status = '';
	}

	if ( $event_id > 0 && 'rytkoset_event' !== get_post_type( $event_id ) ) {
		$event_id = 0;
	}

	$redirect_base = add_query_arg(
		array(
			'post_type' => 'rytkoset_event',
			'page'      => 'rytkoset-event-messaging',
			'event_id'  => $event_id,
			'status'    => $selected_status,
		),
		admin_url( 'edit.php' )
	);

	if ( '' === $subject || '' === $body ) {
		wp_safe_redirect( add_query_arg( 'messaging_notice', 'error_empty', $redirect_base ) );
		exit;
	}

	$result        = rytkoset_theme_get_event_messaging_recipients( $event_id, $selected_status );
	$recipients    = $result['recipients'];
	$skipped_count = (int) $result['skipped'];

	if ( empty( $recipients ) ) {
		wp_safe_redirect( add_query_arg( 'messaging_notice', 'error_no_recipients', $redirect_base ) );
		exit;
	}

	$current_user = wp_get_current_user();
	$reply_to     = $current_user && ! empty( $current_user->user_email ) ? $current_user->user_email : '';

	$event_title_for_log = $event_id > 0
		? get_the_title( $event_id )
		: __( 'Kaikki tapahtumat', 'rytkoset-theme' );

	$job_id = rytkoset_theme_enqueue_event_messaging_job(
		array(
			'sender_id'     => (int) get_current_user_id(),
			'sender_name'   => $current_user ? (string) $current_user->display_name : '',
			'reply_to'      => $reply_to,
			'event_id'      => $event_id,
			'event_title'   => (string) $event_title_for_log,
			'status_filter' => $selected_status,
			'status_label'  => (string) ( $status_options[ $selected_status ] ?? '' ),
			'subject'       => $subject,
			'body'          => $body,
			'recipients'    => $recipients,
			'skipped_count' => $skipped_count,
		)
	);

	if ( '' === $job_id ) {
		wp_safe_redirect( add_query_arg( 'messaging_notice', 'error_no_recipients', $redirect_base ) );
		exit;
	}

	wp_safe_redirect(
		add_query_arg(
			array(
				'messaging_notice' => 'queued',
				'queued'           => count( $recipients ),
				'skipped'          => $skipped_count,
			),
			$redirect_base
		)
	);
	exit;
}
add_action( 'admin_post_rytkoset_send_event_participants_message', 'rytkoset_theme_send_event_participants_message' );
