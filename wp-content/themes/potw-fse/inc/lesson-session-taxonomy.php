<?php
/**
 * "Session" taxonomy: one named study period (normally one per study year, e.g.
 * "Experiencing God's Power Through Acts", 2026-27) with its own Start/End date.
 * Saving a Session term's dates automatically attaches every lesson whose Lesson
 * Start Date falls in that range -- and only that, nothing else: Category is
 * never touched. Editing a lesson's own date re-syncs it against every Session
 * too, so the two stay correct whichever side changes last.
 *
 * This single taxonomy now drives the "Current Session" page's year grouping,
 * year buttons, and the intro/title text above the lessons -- replacing the old
 * fixed "every study year runs 1 Aug - 31 Jul" assumption and the separate
 * "Study year" post type that used to hold the title/intro/dates line. Dan
 * picks the actual start and end date for each Session himself.
 *
 * (This is unrelated to "Series by Year" on /lesson-series/, which is the much
 * older, separate historical list of which book each study year covered since
 * 1976 -- see inc/lesson-series.php. A Session's "Book / series name" field
 * below can optionally override an entry in that list.)
 *
 * Workflow for Dan:
 * 1. Lessons -> Sessions -> Add New Session. Type a name (e.g. "Experiencing
 *    God's Power Through Acts") and save -- the quick-add sidebar form doesn't
 *    show the date fields yet.
 * 2. Click that new term in the list to open its full edit screen. Fill in
 *    Session Start Date / Session End Date and click Update.
 * 3. On save, every lesson whose Lesson Start Date falls inside that range gets
 *    this Session term attached automatically. A green notice reports how many
 *    lessons were added/removed. Re-saving a term with a different date range
 *    re-syncs it (adds newly-matching lessons, detaches ones that no longer match).
 *
 * @package potw-fse
 */

defined( 'ABSPATH' ) || exit;

const POTW_SESSION_TAX = 'lesson_session';

/**
 * Register the Session taxonomy on Lessons.
 */
add_action(
	'init',
	function () {
		register_taxonomy(
			POTW_SESSION_TAX,
			'lesson',
			array(
				'labels'            => array(
					'name'          => __( 'Sessions', 'potw-fse' ),
					'singular_name' => __( 'Session', 'potw-fse' ),
					'menu_name'     => __( 'Sessions', 'potw-fse' ),
					'all_items'     => __( 'All Sessions', 'potw-fse' ),
					'edit_item'     => __( 'Edit Session', 'potw-fse' ),
					'add_new_item'  => __( 'Add New Session', 'potw-fse' ),
					'search_items'  => __( 'Search Sessions', 'potw-fse' ),
				),
				'description'       => __( 'A named study period (normally one per study year). Give it a Start and End date on its edit screen and every lesson taught in that window is attached to it automatically -- and drives the Current Session page. This never changes a lesson\'s Category.', 'potw-fse' ),
				'hierarchical'      => false,
				'public'            => true,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'session' ),
			)
		);
	}
);

/**
 * Fields on each Session term: date range (drives auto-attach + the Current
 * Session page boundary) plus the display content that used to live on the
 * "Study year" post type (title/intro/excerpt/dates line).
 */
add_action(
	'acf/init',
	function () {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		acf_add_local_field_group(
			array(
				'key'      => 'group_potw_session_fields',
				'title'    => 'Session Details',
				'fields'   => array(
					array(
						'key'            => 'field_potw_session_start_date',
						'label'          => 'Session Start Date',
						'name'           => 'session_start_date',
						'type'           => 'date_picker',
						'instructions'   => 'The earliest Lesson Start Date this session should pick up. Saving this attaches every matching lesson automatically (Category is never touched).',
						'required'       => 1,
						'display_format' => 'F j, Y',
						'return_format'  => 'Ymd',
						'first_day'      => 0,
					),
					array(
						'key'            => 'field_potw_session_end_date',
						'label'          => 'Session End Date',
						'name'           => 'session_end_date',
						'type'           => 'date_picker',
						'instructions'   => 'The latest Lesson Start Date this session should pick up.',
						'required'       => 1,
						'display_format' => 'F j, Y',
						'return_format'  => 'Ymd',
						'first_day'      => 0,
					),
					array(
						'key'          => 'field_potw_session_dates_line',
						'label'        => 'Dates line (optional)',
						'name'         => 'session_dates_line',
						'type'         => 'text',
						'instructions' => 'Shown under the title on the Current Session page, e.g. "September 10, 2026 - May 20, 2027". Purely cosmetic -- it does not affect which lessons are picked up.',
						'placeholder'  => 'September 10, 2026 – May 20, 2027',
					),
					array(
						'key'          => 'field_potw_session_book_name',
						'label'        => 'Book / series name (optional)',
						'name'         => 'session_book_name',
						'type'         => 'text',
						'instructions' => 'e.g. "The Book of Acts". Shown on Current Session and Browse Series by Year. Leave empty to use the name from the series history (shown in grey there), or the most common Category among this session\'s lessons.',
						'placeholder'  => 'e.g. The Book of Acts',
					),
					array(
						'key'          => 'field_potw_session_excerpt',
						'label'        => 'Short summary (optional)',
						'name'         => 'session_excerpt',
						'type'         => 'textarea',
						'instructions' => 'Shown on the homepage. Leave empty to use the first paragraph of the Intro below.',
						'rows'         => 3,
					),
					array(
						'key'           => 'field_potw_session_intro',
						'label'        => 'Intro (optional)',
						'name'         => 'session_intro',
						'type'         => 'wysiwyg',
						'instructions' => 'The full write-up shown above the lessons on the Current Session page. The first paragraph always shows; anything after a second paragraph folds behind "Read more".',
						'tabs'         => 'all',
						'toolbar'      => 'full',
						'media_upload' => 0,
					),
				),
				'location' => array(
					array(
						array(
							'param'    => 'taxonomy',
							'operator' => '==',
							'value'    => POTW_SESSION_TAX,
						),
					),
				),
			)
		);
	}
);

/** Lessons with this flag are never auto-attached to a Session (they stay in "Everything else"). */
function potw_session_lesson_is_archived( $lesson_id ) {
	return '1' === (string) get_post_meta( $lesson_id, '_potw_archive', true );
}

/**
 * Re-sync one Session term's lessons against its current date range.
 * Adds the term to newly-matching lessons, removes it from ones that no
 * longer match. Never touches Category or any other taxonomy. Archived
 * lessons (_potw_archive) are always skipped, so they stay in "Everything else".
 *
 * @param int $term_id Session term ID.
 * @return array{added:int,removed:int,total:int}|null
 */
function potw_session_sync_term( $term_id ) {
	$start = get_field( 'session_start_date', POTW_SESSION_TAX . '_' . $term_id );
	$end   = get_field( 'session_end_date', POTW_SESSION_TAX . '_' . $term_id );
	if ( ! $start || ! $end ) {
		return null;
	}

	$should_ids = get_posts(
		array(
			'post_type'      => 'lesson',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'AND',
				array(
					'key'     => 'lesson_start_date',
					'value'   => $start,
					'compare' => '>=',
					'type'    => 'CHAR',
				),
				array(
					'key'     => 'lesson_start_date',
					'value'   => $end,
					'compare' => '<=',
					'type'    => 'CHAR',
				),
			),
		)
	);
	$should_ids = array_values( array_filter( $should_ids, fn( $id ) => ! potw_session_lesson_is_archived( $id ) ) );

	$current_ids = get_posts(
		array(
			'post_type'      => 'lesson',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => POTW_SESSION_TAX,
					'field'    => 'term_id',
					'terms'    => $term_id,
				),
			),
		)
	);

	$to_add    = array_diff( $should_ids, $current_ids );
	$to_remove = array_diff( $current_ids, $should_ids );

	foreach ( $to_add as $lesson_id ) {
		wp_set_post_terms( $lesson_id, array( $term_id ), POTW_SESSION_TAX, true );
	}
	foreach ( $to_remove as $lesson_id ) {
		wp_remove_object_terms( $lesson_id, $term_id, POTW_SESSION_TAX );
	}

	if ( $to_add || $to_remove ) {
		delete_transient( 'potw_lesson_sessions_v2' );
	}

	return array(
		'added'   => count( $to_add ),
		'removed' => count( $to_remove ),
		'total'   => count( $should_ids ),
	);
}

/**
 * Re-sync one lesson against every Session's date range (replaces its Session
 * term(s) with whichever currently match). This is what keeps a lesson correct
 * when its OWN date changes, rather than only when a Session is saved.
 */
function potw_session_sync_lesson( $lesson_id ) {
	if ( 'lesson' !== get_post_type( $lesson_id ) ) {
		return;
	}
	if ( potw_session_lesson_is_archived( $lesson_id ) ) {
		wp_set_post_terms( $lesson_id, array(), POTW_SESSION_TAX, false );
		return;
	}
	$start = (string) get_post_meta( $lesson_id, 'lesson_start_date', true );
	if ( ! $start ) {
		return;
	}
	$terms   = get_terms( array( 'taxonomy' => POTW_SESSION_TAX, 'hide_empty' => false ) );
	$matches = array();
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			$s = get_field( 'session_start_date', POTW_SESSION_TAX . '_' . $term->term_id );
			$e = get_field( 'session_end_date', POTW_SESSION_TAX . '_' . $term->term_id );
			if ( $s && $e && $start >= $s && $start <= $e ) {
				$matches[] = $term->term_id;
			}
		}
	}
	$current = wp_get_post_terms( $lesson_id, POTW_SESSION_TAX, array( 'fields' => 'ids' ) );
	if ( is_wp_error( $current ) ) {
		$current = array();
	}
	sort( $matches );
	sort( $current );
	if ( $matches !== $current ) {
		wp_set_post_terms( $lesson_id, $matches, POTW_SESSION_TAX, false );
		delete_transient( 'potw_lesson_sessions_v2' );
	}
}
add_action( 'acf/save_post', function ( $post_id ) {
	if ( is_numeric( $post_id ) && 'lesson' === get_post_type( $post_id ) ) {
		potw_session_sync_lesson( (int) $post_id );
	}
}, 21 ); // after potw_lesson-sessions.php's own acf/save_post (priority 20) fills in a missing date.

/**
 * Fire the term sync whenever a Session term's ACF fields are saved.
 * ACF's $post_id for a taxonomy term is "term_{id}" (not taxonomy-specific).
 */
add_action(
	'acf/save_post',
	function ( $post_id ) {
		if ( 0 !== strpos( (string) $post_id, 'term_' ) ) {
			return;
		}
		$term_id = (int) substr( (string) $post_id, strlen( 'term_' ) );
		if ( ! $term_id ) {
			return;
		}
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) || POTW_SESSION_TAX !== $term->taxonomy ) {
			return;
		}
		$result = potw_session_sync_term( $term_id );
		if ( null !== $result ) {
			set_transient( 'potw_session_sync_result_' . $term_id, $result, MINUTE_IN_SECONDS );
		}
	},
	20
);

/**
 * Report the sync result as an admin notice on the term's edit screen.
 */
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || POTW_SESSION_TAX !== $screen->taxonomy ) {
			return;
		}
		$term_id = isset( $_GET['tag_ID'] ) ? (int) $_GET['tag_ID'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $term_id ) {
			return;
		}
		$result = get_transient( 'potw_session_sync_result_' . $term_id );
		if ( ! $result ) {
			return;
		}
		delete_transient( 'potw_session_sync_result_' . $term_id );
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: lessons added, 2: lessons removed, 3: total lessons now in range */
					__( 'Session dates saved: %1$d lesson(s) newly attached, %2$d removed. %3$d lesson(s) total now fall in this date range. Category was not changed on any lesson.', 'potw-fse' ),
					$result['added'],
					$result['removed'],
					$result['total']
				)
			)
		);
	}
);
