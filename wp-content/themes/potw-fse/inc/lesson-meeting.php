<?php
/**
 * Meeting date: the day the class meets for a lesson.
 *
 * Normally the last day of the lesson's week, its End Date. The optional "Meeting
 * Date" field on a lesson overrides that. Always read it with potw_meeting_date().
 *
 * @package potw-fse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'acf/init',
	function () {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		acf_add_local_field_group(
			array(
				'key'        => 'group_potw_meeting_date',
				'title'      => 'Meeting date and lesson number',
				'fields'     => array(
					array(
						'key'            => 'field_potw_meeting_date',
						'label'          => 'Meeting Date (optional)',
						'name'           => 'lesson_meeting_date',
						'type'           => 'date_picker',
						'instructions'   => 'Leave empty to use the Lesson End Date. Only fill this in when the class meets on a different day.',
						'required'       => 0,
						'display_format' => 'F j, Y',
						'return_format'  => 'Ymd',
						'first_day'      => 0,
					),
					array(
						'key'          => 'field_potw_no_number',
						'label'        => 'No lesson number',
						'name'         => 'lesson_no_number',
						'type'         => 'true_false',
						'message'      => 'Leave this one out of the lesson numbers',
						'instructions' => 'Introductions, Church History and calendars are left out by themselves. Tick this for anything else that is not a numbered lesson.',
						'default_value' => 0,
					),
				),
				'location'   => array(
					array(
						array(
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => 'lesson',
						),
					),
				),
				'menu_order' => 5,
				'position'   => 'normal',
			)
		);
	}
);

/** Ymd, or '' when unknown (old Archive imports have no real dates). */
function potw_meeting_date( $post_id ) {
	$own = (string) get_post_meta( $post_id, 'lesson_meeting_date', true );
	if ( preg_match( '/^\d{8}$/', $own ) ) {
		return $own;
	}
	$end = (string) get_post_meta( $post_id, 'lesson_end_date', true );
	return preg_match( '/^\d{8}$/', $end ) && ! potw_session_lesson_is_archived( $post_id ) ? $end : '';
}

/**
 * "Meets Thursday, January 7, 2027" for the lesson page. Only for the study that is
 * running now: past years' End Dates were imported and are often not meeting days.
 * A date typed into the Meeting Date field always shows.
 */
function potw_meeting_line( $post_id ) {
	$date = potw_meeting_date( $post_id );
	if ( ! $date || preg_match( '/calendar|schedule/i', get_the_title( $post_id ) ) ) {
		return '';
	}
	if ( ! get_post_meta( $post_id, 'lesson_meeting_date', true ) ) {
		$session = potw_sessions()[ potw_current_session_year() ] ?? null;
		if ( ! $session || ! has_term( (int) $session['term_id'], POTW_SESSION_TAX, $post_id ) ) {
			return '';
		}
	}
	$word = $date < potw_lesson_today() ? __( 'Met %s', 'potw-fse' ) : __( 'Meets %s', 'potw-fse' );
	return sprintf( $word, date_i18n( 'l, F j, Y', strtotime( $date . ' 12:00:00' ) ) );
}

/* Current study's table: lesson number and meeting day ---------------------- */

/**
 * Does this count as a lesson (a number, and a place in "28 lessons")? Not the calendar,
 * a study's introduction, Church History, or anything ticked "No lesson number".
 */
function potw_is_numbered_lesson( $post_id ) {
	return ! get_post_meta( $post_id, 'lesson_no_number', true )
		&& ! preg_match( '/calendar|schedule|\bintroduction\b/i', get_the_title( $post_id ) )
		&& ! has_category( array( 'church-history-biographies', 'church-history-lectures' ), $post_id );
}

/**
 * The lesson's number in the running study: 1, 2, 3… in the order the class meets.
 * 0 when it isn't a numbered lesson, or has no date.
 */
function potw_lesson_number( $post_id ) {
	static $numbers = null;
	if ( null === $numbers ) {
		$numbers = array();
		$session = potw_sessions()[ potw_current_session_year() ] ?? null;
		$ids     = $session ? get_posts(
			array(
				'post_type'      => 'lesson',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'taxonomy' => POTW_SESSION_TAX,
						'field'    => 'term_id',
						'terms'    => $session['term_id'],
					),
					potw_not_extra_clause(),
				),
			)
		) : array();
		$order   = array();
		foreach ( $ids as $id ) {
			$date = potw_meeting_date( $id );
			if ( $date && potw_is_numbered_lesson( $id ) ) {
				$order[ $id ] = $date . potw_sort_title( $id );
			}
		}
		uasort( $order, 'strnatcasecmp' );
		foreach ( array_keys( $order ) as $i => $id ) {
			$numbers[ $id ] = $i + 1;
		}
	}
	return $numbers[ $post_id ] ?? 0;
}

/** Date cell: the lesson number (running study only), then the meeting day. */
function potw_meeting_cell( $post_id, $week_html ) {
	if ( preg_match( '/calendar|schedule/i', get_the_title( $post_id ) ) ) {
		return '';
	}
	$date = potw_meeting_date( $post_id );
	if ( ! $date ) {
		return $week_html;
	}
	$ts     = strtotime( $date . ' 12:00:00' );
	$number = potw_is_current_table() ? potw_lesson_number( $post_id ) : 0;
	/* translators: 1: lesson number, 2: full date */
	$spoken = $number ? sprintf( __( 'Lesson %1$d. Meets %2$s.', 'potw-fse' ), $number, date_i18n( 'l, F j, Y', $ts ) ) : sprintf( __( 'Meets %s.', 'potw-fse' ), date_i18n( 'l, F j, Y', $ts ) );
	return '<span class="screen-reader-text">' . esc_html( $spoken ) . ' </span>'
		. ( potw_is_current_table() ? '<span class="potw-lesson-number" aria-hidden="true">' . ( $number ? '#' . (int) $number : '' ) . '</span>' : '' )
		. '<span class="potw-day" aria-hidden="true"><span class="potw-day__name">' . esc_html( date_i18n( 'D', $ts ) ) . '</span><span class="potw-day__number">' . esc_html( date_i18n( 'j', $ts ) ) . '</span><span class="potw-day__month">' . esc_html( date_i18n( 'M Y', $ts ) ) . '</span></span>';
}

/**
 * Is the lesson table on this page the one of the study that is running now? That is
 * the homepage (lessons so far) and Current Session (all of them, upcoming too).
 */
function potw_is_current_table() {
	if ( is_front_page() ) {
		return true;
	}
	return function_exists( 'potw_is_session_page' ) && potw_is_session_page() && ! potw_is_older_view() && (int) potw_requested_session() === (int) potw_current_session_year();
}

/** Tables that show the meeting day instead of the week: the running study, and Themes. */
function potw_shows_meeting_day() {
	return is_category( 'themes' ) || ( potw_is_current_table() && ! empty( $GLOBALS['potw_in_session_list'] ) );
}

add_filter(
	'body_class',
	function ( $classes ) {
		if ( function_exists( 'potw_is_session_page' ) && potw_is_session_page() ) {
			$classes[] = 'potw-session-page';
		}
		if ( potw_is_current_table() ) {
			$classes[] = 'potw-current-table';
		}
		if ( potw_is_current_table() || is_category( 'themes' ) ) {
			$classes[] = 'potw-meeting-days'; // grouped by month (table-sort.js).
		}
		return $classes;
	}
);

/** Meeting date on the row, for grouping by month (table-sort.js). */
add_filter(
	'post_class',
	function ( $classes, $class, $post_id ) {
		if ( 'lesson' === get_post_type( $post_id ) && potw_shows_meeting_day() ) {
			$date = potw_meeting_date( $post_id );
			if ( $date ) {
				$classes[] = 'potw-meets-' . $date;
			}
		}
		return $classes;
	},
	10,
	3
);
