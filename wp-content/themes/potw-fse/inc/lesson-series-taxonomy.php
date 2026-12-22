<?php
/**
 * "Series" taxonomy: a named teaching period (e.g. "Acts, Fall 2026") with its
 * own Start/End date. Saving a Series term's dates automatically attaches every
 * lesson whose Lesson Start Date falls in that range — and only that, nothing
 * else: Category is never touched. This replaces hand-checking each of 600+
 * lesson posts' Category box one by one.
 *
 * Workflow for Dan:
 * 1. Lessons → Series → Add New Series. Type a name (e.g. "Acts, Fall 2026") and
 *    save — the quick-add sidebar form doesn't show the date fields yet.
 * 2. Click that new term in the list to open its full edit screen. Fill in
 *    Series Start Date / Series End Date and click Update.
 * 3. On save, every lesson whose Lesson Start Date falls inside that range gets
 *    this Series term attached automatically. A green notice reports how many
 *    lessons were added/removed. Re-saving a term with a different date range
 *    re-syncs it (adds newly-matching lessons, detaches ones that no longer match).
 *
 * @package potw-fse
 */

defined( 'ABSPATH' ) || exit;

const POTW_SERIES_TAX = 'lesson_series';

/**
 * Register the Series taxonomy on Lessons.
 */
add_action(
	'init',
	function () {
		register_taxonomy(
			POTW_SERIES_TAX,
			'lesson',
			array(
				'labels'            => array(
					'name'          => __( 'Series', 'potw-fse' ),
					'singular_name' => __( 'Series', 'potw-fse' ),
					'menu_name'     => __( 'Series', 'potw-fse' ),
					'all_items'     => __( 'All Series', 'potw-fse' ),
					'edit_item'     => __( 'Edit Series', 'potw-fse' ),
					'add_new_item'  => __( 'Add New Series', 'potw-fse' ),
					'search_items'  => __( 'Search Series', 'potw-fse' ),
				),
				'description'       => __( 'A named teaching period (e.g. "Acts, Fall 2026"). Give it a Start and End date on its edit screen and every lesson taught in that window is attached to it automatically. This never changes a lesson\'s Category.', 'potw-fse' ),
				'hierarchical'      => false,
				'public'            => true,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'series' ),
			)
		);
	}
);

/**
 * Start/End Date fields on each Series term.
 */
add_action(
	'acf/init',
	function () {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		acf_add_local_field_group(
			array(
				'key'      => 'group_potw_series_dates',
				'title'    => 'Series Dates',
				'fields'   => array(
					array(
						'key'            => 'field_potw_series_start_date',
						'label'          => 'Series Start Date',
						'name'           => 'series_start_date',
						'type'           => 'date_picker',
						'instructions'   => 'The earliest Lesson Start Date this series should pick up. Saving this attaches every matching lesson automatically (Category is never touched).',
						'required'       => 1,
						'display_format' => 'F j, Y',
						'return_format'  => 'Ymd',
						'first_day'      => 0,
					),
					array(
						'key'            => 'field_potw_series_end_date',
						'label'          => 'Series End Date',
						'name'           => 'series_end_date',
						'type'           => 'date_picker',
						'instructions'   => 'The latest Lesson Start Date this series should pick up.',
						'required'       => 1,
						'display_format' => 'F j, Y',
						'return_format'  => 'Ymd',
						'first_day'      => 0,
					),
				),
				'location' => array(
					array(
						array(
							'param'    => 'taxonomy',
							'operator' => '==',
							'value'    => POTW_SERIES_TAX,
						),
					),
				),
			)
		);
	}
);

/**
 * Re-sync one Series term's lessons against its current date range.
 * Adds the term to newly-matching lessons, removes it from ones that no
 * longer match. Never touches Category or any other taxonomy.
 *
 * @param int $term_id Series term ID.
 * @return array{added:int,removed:int,total:int}|null
 */
function potw_series_sync_term( $term_id ) {
	$start = get_field( 'series_start_date', POTW_SERIES_TAX . '_' . $term_id );
	$end   = get_field( 'series_end_date', POTW_SERIES_TAX . '_' . $term_id );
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

	$current_ids = get_posts(
		array(
			'post_type'      => 'lesson',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => POTW_SERIES_TAX,
					'field'    => 'term_id',
					'terms'    => $term_id,
				),
			),
		)
	);

	$to_add    = array_diff( $should_ids, $current_ids );
	$to_remove = array_diff( $current_ids, $should_ids );

	foreach ( $to_add as $lesson_id ) {
		wp_set_post_terms( $lesson_id, array( $term_id ), POTW_SERIES_TAX, true );
	}
	foreach ( $to_remove as $lesson_id ) {
		wp_remove_object_terms( $lesson_id, $term_id, POTW_SERIES_TAX );
	}

	return array(
		'added'   => count( $to_add ),
		'removed' => count( $to_remove ),
		'total'   => count( $should_ids ),
	);
}

/**
 * Fire the sync whenever a Series term's ACF fields are saved.
 * ACF's $post_id for a taxonomy term is "{taxonomy}_{term_id}".
 */
add_action(
	'acf/save_post',
	function ( $post_id ) {
		// ACF's $post_id for a taxonomy term is "term_{id}" (not taxonomy-specific),
		// so confirm this particular term actually belongs to our Series taxonomy.
		if ( 0 !== strpos( (string) $post_id, 'term_' ) ) {
			return;
		}
		$term_id = (int) substr( (string) $post_id, strlen( 'term_' ) );
		if ( ! $term_id ) {
			return;
		}
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) || POTW_SERIES_TAX !== $term->taxonomy ) {
			return;
		}
		$result = potw_series_sync_term( $term_id );
		if ( null !== $result ) {
			set_transient( 'potw_series_sync_result_' . $term_id, $result, MINUTE_IN_SECONDS );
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
		if ( ! $screen || POTW_SERIES_TAX !== $screen->taxonomy ) {
			return;
		}
		$term_id = isset( $_GET['tag_ID'] ) ? (int) $_GET['tag_ID'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $term_id ) {
			return;
		}
		$result = get_transient( 'potw_series_sync_result_' . $term_id );
		if ( ! $result ) {
			return;
		}
		delete_transient( 'potw_series_sync_result_' . $term_id );
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: lessons added, 2: lessons removed, 3: total lessons now in range */
					__( 'Series dates saved: %1$d lesson(s) newly attached, %2$d removed. %3$d lesson(s) total now fall in this date range. Category was not changed on any lesson.', 'potw-fse' ),
					$result['added'],
					$result['removed'],
					$result['total']
				)
			)
		);
	}
);

