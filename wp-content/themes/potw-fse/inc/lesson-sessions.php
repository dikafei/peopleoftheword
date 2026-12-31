<?php
/**
 * "Current Session" page: show one Session at a time (normally one study year),
 * with a session switcher instead of Previous / Next.
 *
 * Which Session a lesson belongs to, and each Session's own date range, both
 * come from the "Session" taxonomy (inc/lesson-session-taxonomy.php) — Dan
 * creates a Session (name + Start/End date) and lessons are attached to it
 * automatically based on their own Lesson Start Date. This replaces the old
 * fixed "every study year runs 1 Aug – 31 Jul" assumption.
 *
 * Lessons with no Session attached (dated before the oldest Session, or
 * flagged _potw_archive by the POTW Lesson Importer) fall into "Everything else".
 *
 * Applies to the Query Loop that lists lessons on the page whose slug is
 * POTW_SESSION_PAGE.
 *
 * @package potw-fse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const POTW_SESSION_PAGE = 'current-session';

/** queryId of the homepage "Lesson of The Week" list (same list, current session only). */
const POTW_HOME_QUERY_ID = 916;

/** Begin date (ACF lesson_start_date, Ymd) as a timestamp; falls back to the publish date. */
function potw_lesson_start_ts( $start, $post_date ) {
	if ( $start && preg_match( '/^\d{8}$/', $start ) ) {
		return strtotime( $start . ' 12:00:00 UTC' );
	}
	return strtotime( $post_date );
}

/**
 * Calendar fallback only: the study year a timestamp/date would belong to if
 * no Session term covers it (the year it starts in, Aug–Jul). Used just to
 * pick a sensible "current" session when nothing else matches.
 */
function potw_session_of( $date ) {
	$ts = is_numeric( $date ) ? (int) $date : strtotime( $date );
	$y  = (int) gmdate( 'Y', $ts );
	return (int) gmdate( 'n', $ts ) >= 8 ? $y : $y - 1;
}

function potw_session_label( $year, $short = false ) {
	return $short ? $year . '–' . substr( (string) ( $year + 1 ), -2 ) : $year . '–' . ( $year + 1 );
}

/**
 * All Session terms, keyed by the year their Start Date falls in: year => [
 *   'count', 'book' (majority Category among its lessons), 'term_id', 'name',
 *   'start', 'end' (Ymd), 'dates_line', 'book_name', 'excerpt', 'intro' (raw HTML),
 * ]. Newest first. Cached until a lesson or a Session term changes.
 */
function potw_sessions() {
	$cached = get_transient( 'potw_lesson_sessions_v5' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$extra_ids = array();
	if ( defined( 'POTW_EXTRA_SLUG' ) ) {
		$term = get_term_by( 'slug', POTW_EXTRA_SLUG, POTW_LESSON_TYPE );
		if ( $term ) {
			$extra_ids = array_flip( array_map( 'intval', (array) get_objects_in_term( $term->term_id, POTW_LESSON_TYPE ) ) );
		}
	}

	$terms = get_terms( array( 'taxonomy' => POTW_SESSION_TAX, 'hide_empty' => false ) );
	if ( is_wp_error( $terms ) ) {
		$terms = array();
	}

	$sessions = array();
	foreach ( $terms as $term ) {
		$start = (string) get_field( 'session_start_date', POTW_SESSION_TAX . '_' . $term->term_id );
		$end   = (string) get_field( 'session_end_date', POTW_SESSION_TAX . '_' . $term->term_id );
		if ( ! $start ) {
			continue; // not usable until Dan fills in dates.
		}
		$year = (int) substr( $start, 0, 4 );

		$ids = get_posts(
			array(
				'post_type'      => 'lesson',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'taxonomy' => POTW_SESSION_TAX,
						'field'    => 'term_id',
						'terms'    => $term->term_id,
					),
				),
			)
		);
		$ids = array_values( array_filter( $ids, fn( $id ) => ! isset( $extra_ids[ (int) $id ] ) ) );

		$books = array();
		foreach ( $ids as $id ) {
			$cats = get_the_terms( $id, 'category' );
			if ( $cats && ! is_wp_error( $cats ) && 'Uncategorized' !== $cats[0]->name ) {
				$books[ $cats[0]->name ] = ( $books[ $cats[0]->name ] ?? 0 ) + 1;
			}
		}
		arsort( $books );
		$book = $books ? (string) key( $books ) : '';

		// Introductions, Church History and the calendar are listed, but not counted as lessons.
		$lessons = array_values( array_filter( $ids, 'potw_is_numbered_lesson' ) );

		$sessions[ $year ] = array(
			'count'      => count( $lessons ),
			'starts'     => array_map( fn( $id ) => (string) get_post_meta( $id, 'lesson_start_date', true ), $lessons ),
			'book'       => $book,
			'term_id'    => $term->term_id,
			'name'       => $term->name,
			'start'      => $start,
			'end'        => $end,
			'dates_line' => (string) get_field( 'session_dates_line', POTW_SESSION_TAX . '_' . $term->term_id ),
			'book_name'  => (string) get_field( 'session_book_name', POTW_SESSION_TAX . '_' . $term->term_id ),
			'excerpt'    => (string) get_field( 'session_excerpt', POTW_SESSION_TAX . '_' . $term->term_id ),
			'intro'      => (string) get_field( 'session_intro', POTW_SESSION_TAX . '_' . $term->term_id ),
		);
	}
	krsort( $sessions );

	set_transient( 'potw_lesson_sessions_v5', $sessions, DAY_IN_SECONDS );
	return $sessions;
}

/**
 * Today (Ymd) where the study meets. The site clock is on UTC, which would put a
 * lesson live the afternoon before in California; a named site time zone wins.
 */
function potw_lesson_today() {
	$tz = (string) get_option( 'timezone_string' );
	return wp_date( 'Ymd', null, new DateTimeZone( $tz && 'UTC' !== $tz ? $tz : 'America/Los_Angeles' ) );
}

/** How many of a session's lessons are live: their Start Date has arrived. */
function potw_session_live_count( $info ) {
	$today = potw_lesson_today();
	return count( array_filter( $info['starts'] ?? array(), fn( $d ) => $d <= $today ) );
}

function potw_sessions_flush( $post_id = 0 ) {
	if ( ! $post_id || 'lesson' === get_post_type( $post_id ) ) {
		delete_transient( 'potw_lesson_sessions_v5' );
		delete_transient( 'potw_older_ids_v3' );
	}
}
add_action( 'save_post_lesson', 'potw_sessions_flush' );
add_action( 'acf/save_post', fn( $id ) => is_numeric( $id ) && potw_sessions_flush( (int) $id ), 99 ); // after the fields are saved.
add_action(
	'set_object_terms',
	function ( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( in_array( $taxonomy, array( 'lesson_type', 'category', POTW_SESSION_TAX ), true ) ) {
			potw_sessions_flush( $object_id );
		}
	},
	10,
	4
);
add_action( 'deleted_post', 'potw_sessions_flush' );
add_action( 'trashed_post', 'potw_sessions_flush' );
add_action( 'created_' . POTW_SESSION_TAX, 'potw_sessions_flush' );
add_action( 'edited_' . POTW_SESSION_TAX, 'potw_sessions_flush' );
add_action( 'delete_' . POTW_SESSION_TAX, 'potw_sessions_flush' );

/**
 * The Session year currently "live": whichever Session's date range contains
 * today, else the most recently-started one, else the Aug–Jul calendar fallback.
 */
function potw_current_session_year() {
	$today = current_time( 'Ymd' );
	$best  = null;
	$best_start = '';
	foreach ( potw_sessions() as $year => $info ) {
		if ( $info['start'] && $info['end'] && $info['start'] <= $today && $today <= $info['end'] ) {
			return $year;
		}
		if ( $info['start'] && $info['start'] <= $today && $info['start'] > $best_start ) {
			$best       = $year;
			$best_start = $info['start'];
		}
	}
	return null !== $best ? $best : potw_session_of( $today );
}

/** The session being viewed: ?session=2025, else the current one (or the latest with lessons). */
function potw_requested_session() {
	$sessions = potw_sessions();
	$asked    = isset( $_GET['session'] ) ? (int) $_GET['session'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( $asked && isset( $sessions[ $asked ] ) ) {
		return $asked;
	}
	$current = potw_current_session_year();
	if ( isset( $sessions[ $current ] ) || ! $sessions ) {
		return $current;
	}
	return (int) key( $sessions ); // newest with lessons.
}

function potw_is_session_page() {
	return is_page( POTW_SESSION_PAGE );
}

/** "Everything else": ?session=older on Current Session (lessons with no Session attached). */
function potw_is_older_view() {
	return potw_is_session_page() && isset( $_GET['session'] ) && 'older' === $_GET['session']; // phpcs:ignore WordPress.Security.NonceVerification
}

/** Oldest Session's start year, for its "before Y" label. */
function potw_oldest_session() {
	$sessions = potw_sessions();
	return $sessions ? (int) min( array_keys( $sessions ) ) : 0;
}

/**
 * IDs for "Everything else", newest first (cached): published lessons with no
 * Session term attached (archived, or dated before/outside every Session's
 * range) — leaves out Church History Biographies / Lectures (own pages) and old
 * Archive posts the old site reused for recent years.
 */
function potw_older_ids() {
	$cached = get_transient( 'potw_older_ids_v3' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$skip = array();
	foreach ( array( 'church-history-biographies', 'church-history-lectures' ) as $slug ) {
		$t = get_category_by_slug( $slug );
		if ( $t ) {
			$skip[] = (int) $t->term_id;
		}
	}
	$ids    = get_posts(
		array(
			'post_type'        => 'lesson',
			'post_status'      => 'publish',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'category__not_in' => $skip,
			'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => POTW_SESSION_TAX,
					'field'    => 'term_id',
					'operator' => 'NOT EXISTS',
				),
			),
		)
	);
	$oldest = potw_oldest_session();
	$keep   = array();
	foreach ( $ids as $id ) {
		if ( '1' === (string) get_post_meta( $id, '_potw_archive', true ) && function_exists( 'potw_all_file_years' ) ) {
			$years = potw_all_file_years( $id );
			// Files from after the first session (e.g. 2023 homework on a 2010 post) mean the
			// old site reused the post for a recent study, which has its own year button.
			if ( $years && $oldest && max( $years ) > $oldest + 1 ) {
				continue;
			}
		}
		$keep[] = $id;
	}
	if ( function_exists( 'potw_effective_date' ) ) {
		usort(
			$keep,
			function ( $a, $b ) {
				$c = potw_effective_date( $b ) <=> potw_effective_date( $a );
				return $c ? $c : strnatcasecmp( potw_sort_title( $b ), potw_sort_title( $a ) );
			}
		);
	}
	set_transient( 'potw_older_ids_v3', $keep, DAY_IN_SECONDS );
	return $keep;
}

function potw_older_count() {
	return count( potw_older_ids() );
}

/** Query: the whole session, oldest first (lesson 1, 2, 3 …). */
add_filter(
	'query_loop_block_query_vars',
	function ( $query, $block = null ) {
		$is_home_list = (int) ( $block->context['queryId'] ?? -1 ) === POTW_HOME_QUERY_ID;
		if ( ( ! potw_is_session_page() && ! $is_home_list ) || 'lesson' !== ( $query['post_type'] ?? '' ) ) {
			return $query;
		}
		if ( ! $is_home_list && potw_is_older_view() ) {
			// Everything else: all lessons with no Session, latest first (sorted in 'the_posts', see archive.php).
			$query['posts_per_page'] = 800;
			$query['paged']          = 1;
			$query['offset']         = 0;
			$ids                     = potw_older_ids();
			$query['post__in']       = $ids ? $ids : array( 0 );
			$query['orderby']        = 'post__in';
			unset( $query['date_query'], $query['order'], $query['meta_query'], $query['tax_query'] );
			return $query;
		}
		$s        = potw_requested_session();
		$sessions = potw_sessions();
		$term_id  = $sessions[ $s ]['term_id'] ?? 0;

		$query['posts_per_page'] = 200;
		$query['paged']          = 1;
		$query['offset']         = 0;
		unset( $query['date_query'], $query['order'], $query['meta_query'] );
		// Membership and order both come from the Session term (and the lesson's own
		// Begin date for ordering within it), not the lesson's publish date.
		$query['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array(
				'taxonomy' => POTW_SESSION_TAX,
				'field'    => 'term_id',
				'terms'    => $term_id ? $term_id : 0,
			),
		);
		$query['meta_key'] = 'lesson_start_date'; // phpcs:ignore WordPress.DB.SlowDBQuery
		$query['orderby']  = array(
			'meta_value' => 'ASC',
			'date'       => 'ASC',
		);
		if ( function_exists( 'potw_not_extra_clause' ) ) {
			$query['tax_query'][] = potw_not_extra_clause();
		}
		if ( $is_home_list ) {
			// Homepage: only lessons that are live. Upcoming ones are on Current Session.
			$query['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => 'lesson_start_date',
					'value'   => potw_lesson_today(),
					'compare' => '<=',
					'type'    => 'CHAR',
				),
			);
		}
		return $query;
	},
	10,
	2
);

/** Session-switcher markup. */
function potw_session_nav( $where = 'top' ) {
	$sessions = potw_sessions();
	if ( ! $sessions ) {
		return '';
	}
	$active = potw_requested_session();
	$base   = get_permalink();

	$html  = '<nav class="potw-sessions potw-sessions--' . esc_attr( $where ) . '" aria-label="' . esc_attr__( 'Study year', 'potw-fse' ) . '">';
	if ( 'home' === $where ) {
		// Homepage: just the current session, with a link to the others.
		$info  = $sessions[ $active ] ?? array( 'count' => 0, 'book' => '' );
		$page  = get_page_by_path( POTW_SESSION_PAGE );
		$html  = '<div class="potw-sessions potw-sessions--home"><div class="potw-sessions__info"><p class="potw-sessions__now"><strong>' . esc_html( potw_session_label( $active ) ) . '</strong>';
		if ( $info['book'] ) {
			$html .= ' · ' . esc_html( $info['book'] );
		}
		$html .= ' · ' . sprintf( esc_html( _n( '%d completed lesson', '%d completed lessons', potw_session_live_count( $info ), 'potw-fse' ) ), potw_session_live_count( $info ) ) . '</p>';
		// Board feedback (2026-12): the completed-lesson count alone didn't
		// make it clear the study is still underway. This notice goes right
		// beside it, only for the active session, and disappears on its
		// own once a later session becomes current -- no manual toggle needed.
		if ( (int) $active === potw_current_session_year() ) {
			$html .= '<p class="potw-sessions__notice">' . esc_html__( 'This study is still in progress: new lessons are added here each week as they’re taught, so this list will keep growing until the study finishes.', 'potw-fse' ) . '</p>';
		}
		$html .= '</div>';
		if ( $page ) {
			$html .= '<span class="potw-sessions__links">';
			$html .= '<a class="potw-sessions__more" href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html__( 'All lessons for the year', 'potw-fse' ) . ' →</a>';
			$html .= '</span>';
		}
		return $html . '</div>';
	}
	$older  = potw_is_older_view();
	$oldest = potw_oldest_session();
	if ( 'top' === $where && $older ) {
		$html .= '<p class="potw-sessions__now"><strong>' . esc_html__( 'Everything else', 'potw-fse' ) . '</strong> · ' . esc_html( sprintf( /* translators: study year */ __( 'before %s', 'potw-fse' ), potw_session_label( $oldest ) ) ) . ' · ' . sprintf( esc_html( _n( '%d lesson', '%d lessons', potw_older_count(), 'potw-fse' ) ), (int) potw_older_count() ) . '</p>';
		$series_page = get_page_by_path( 'lesson-series' );
		if ( $series_page && 'publish' === $series_page->post_status ) {
			$html .= '<p class="potw-sessions__series"><a href="' . esc_url( get_permalink( $series_page ) ) . '">' . esc_html__( 'See every lesson series by year, since 1976', 'potw-fse' ) . ' →</a></p>';
		}
	} elseif ( 'top' === $where ) {
		$info  = $sessions[ $active ] ?? array( 'count' => 0, 'book' => '' );
		$html .= '<p class="potw-sessions__now"><strong>' . esc_html( potw_session_label( $active ) ) . '</strong>';
		$series = function_exists( 'potw_series_name' ) ? potw_series_name( $active ) : '';
		if ( $series ) {
			$html .= ' · ' . esc_html( $series );
		} elseif ( $info['book'] ) {
			$html .= ' · ' . esc_html( $info['book'] );
		}
		$html .= ' · ' . sprintf( esc_html( _n( '%d completed lesson', '%d completed lessons', potw_session_live_count( $info ), 'potw-fse' ) ), potw_session_live_count( $info ) ) . '</p>';
		if ( (int) $active === potw_current_session_year() ) {
			$html .= '<p class="potw-sessions__notice">' . ( potw_session_live_count( $info ) < $info['count']
				? esc_html__( 'This study is still in progress. Upcoming lessons are listed too, with their files, so you can work ahead.', 'potw-fse' )
				: esc_html__( 'This study is still in progress: new lessons are added here each week as they’re taught, so this list will keep growing until the study finishes.', 'potw-fse' ) ) . '</p>';
		}
	} else {
		$html .= '<p class="potw-sessions__now">' . esc_html__( 'Other study years', 'potw-fse' ) . '</p>';
	}
	$html .= '<ul class="potw-sessions__list">';
	$i = 0;
	// The latest five sessions are always visible; older ones open on request, or by
	// themselves when the visitor is looking at one of them.
	$shown    = 5;
	$position = array_search( (int) $active, array_map( 'intval', array_keys( $sessions ) ), true );
	$open     = false !== $position && $position >= $shown;
	$fold     = '</ul><details class="potw-sessions__older"' . ( $open ? ' open' : '' ) . '><summary><span class="potw-sessions__show">' . esc_html__( 'Show older sessions', 'potw-fse' ) . '</span><span class="potw-sessions__hide">' . esc_html__( 'Hide older sessions', 'potw-fse' ) . '</span></summary><ul class="potw-sessions__list">';
	$folded   = false;
	foreach ( $sessions as $year => $info ) {
		// Board feedback: label the older years so it's clear the current year's
		// quick links are followed by a separate row of past sessions.
		if ( 1 === $i ) {
			$html .= '<li class="potw-sessions__divider" role="presentation">' . esc_html__( 'Previous Sessions', 'potw-fse' ) . '</li>';
		}
		if ( $shown === $i ) {
			$html  .= $fold;
			$folded = true;
		}
		++$i;
		$is   = ! $older && (int) $year === (int) $active;
		$url  = $year === potw_current_session_year() ? $base : add_query_arg( 'session', (int) $year, $base );
		$html .= '<li><a class="potw-sessions__item' . ( $is ? ' is-active' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $is ? ' aria-current="page"' : '' ) . '>';
		$html .= '<span class="potw-sessions__year">' . esc_html( potw_session_label( $year, true ) ) . '</span>';
		$html .= '<span class="potw-sessions__title">' . esc_html( $info['name'] ) . '</span></a></li>';
	}
	return $html . '</ul>' . ( $folded ? '</details>' : '' ) . '</nav>';
}

/** Split a Session's Intro HTML into its first paragraph and the rest (for "Read more"). */
function potw_session_split_intro( $html ) {
	$html = trim( (string) $html );
	if ( '' === $html ) {
		return array( '', '' );
	}
	// The visual editor saves paragraphs without <p>, so put those back first.
	// Balanced tags, so nothing typed here can break the page around it.
	$html = trim( force_balance_tags( wpautop( $html ) ) );
	if ( ! preg_match( '#^<p\b[^>]*>.*?</p>#is', $html, $m ) ) {
		return array( $html, '' ); // starts with a heading or quote: don't cut into it.
	}
	return array( $m[0], trim( substr( $html, strlen( $m[0] ) ) ) );
}

/** Plain-text first paragraph of a Session's Intro, for the homepage's short mode. */
function potw_session_intro_excerpt_text( $html ) {
	list( $first, $rest ) = potw_session_split_intro( $html );
	return trim( wp_strip_all_tags( $first ) );
}

/**
 * Intro markup for session year $s.
 * $mode 'full' (Current Session) or 'short' (homepage: excerpt / first paragraph + link).
 */
function potw_session_intro_html( $s, $mode = 'full' ) {
	$sessions = potw_sessions();
	if ( ! isset( $sessions[ $s ] ) ) {
		return '';
	}
	$info       = $sessions[ $s ];
	$is_current = (int) $s === potw_current_session_year();
	$eyebrow    = $is_current ? __( 'This year’s study', 'potw-fse' ) : sprintf( /* translators: study year like 2025–2026 */ __( 'The %s study', 'potw-fse' ), potw_session_label( $s ) );

	$html  = '<section class="potw-year-intro potw-year-intro--' . esc_attr( $mode ) . '">';
	$html .= '<p class="potw-eyebrow">' . esc_html( $eyebrow ) . '</p>';
	$html .= '<h2 class="potw-year-intro__title">' . esc_html( $info['name'] ) . '</h2>';
	if ( $info['dates_line'] ) {
		$html .= '<p class="potw-year-intro__dates">' . esc_html( $info['dates_line'] ) . '</p>';
	}

	if ( 'short' === $mode ) {
		$text = $info['excerpt'] ? $info['excerpt'] : potw_session_intro_excerpt_text( $info['intro'] );
		if ( $text ) {
			$html .= '<p class="potw-year-intro__lead">' . esc_html( $text ) . '</p>';
		}
		$page = get_page_by_path( defined( 'POTW_SESSION_PAGE' ) ? POTW_SESSION_PAGE : 'current-session' );
		if ( $page ) {
			$html .= '<p class="potw-year-intro__more"><a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html__( 'Read more about this year’s study', 'potw-fse' ) . ' →</a></p>';
		}
	} else {
		list( $first, $rest ) = potw_session_split_intro( $info['intro'] );
		$html .= '<div class="potw-year-intro__body">' . wp_kses_post( $first );
		if ( '' !== trim( $rest ) ) {
			$html .= '<details class="potw-year-intro__details"><summary><span class="potw-year-intro__open">' . esc_html__( 'Read more', 'potw-fse' ) . '</span><span class="potw-year-intro__close">' . esc_html__( 'Show less', 'potw-fse' ) . '</span></summary><div class="potw-year-intro__rest">' . wp_kses_post( $rest ) . '</div></details>';
		}
		$html .= '</div>';
	}
	return $html . '</section>';
}

/** Put the switcher above the list… */
add_filter(
	'render_block_core/query',
	function ( $content, $block ) {
		$GLOBALS['potw_in_session_list'] = false;
		if ( POTW_HOME_QUERY_ID === (int) ( $block['attrs']['queryId'] ?? -1 ) ) {
			// Homepage: this session's table, then its Extras ("Also this year") if there are any.
			$s      = potw_requested_session();
			$info   = potw_sessions()[ $s ] ?? array();
			$until  = min( $info['end'] ?? '99999999', potw_lesson_today() ); // live Extras only, like the table.
			$extras = function_exists( 'potw_session_extras_html' ) ? potw_session_extras_html( $s, $info['start'] ?? null, $until ) : '';
			$intro  = potw_session_intro_html( $s, 'short' );
			// This week's lesson and memory verse sit between the study intro and the table.
			return $intro . do_shortcode( '[potw_this_week]' ) . potw_session_nav( 'home' ) . $content . $extras;
		}
		if ( ! potw_is_session_page() || 'lesson' !== ( $block['attrs']['query']['postType'] ?? '' ) ) {
			return $content;
		}
		$intro = ! potw_is_older_view() ? potw_session_intro_html( potw_requested_session(), 'full' ) : '';
		return $intro . potw_session_nav( 'top' ) . $content;
	},
	10,
	2
);

/** …and replace Previous / Next under it. */
add_filter(
	'render_block_core/query-pagination',
	function ( $content ) {
		if ( ! potw_is_session_page() ) {
			return $content;
		}
		if ( potw_is_older_view() ) {
			return potw_session_nav( 'bottom' );
		}
		// "Also this year" (Extras) sits between the table and the session switcher.
		$s        = potw_requested_session();
		$info     = potw_sessions()[ $s ] ?? array();
		$extras   = function_exists( 'potw_session_extras_html' ) ? potw_session_extras_html( $s, $info['start'] ?? null, $info['end'] ?? null ) : '';
		return $extras . potw_session_nav( 'bottom' );
	}
);


/**
 * Mark this week's lesson (start date <= today <= end date) in the session lists,
 * on the Current Session page and on the homepage.
 */
add_filter(
	'render_block_data',
	function ( $parsed ) {
		if ( 'core/query' === ( $parsed['blockName'] ?? '' ) && 'lesson' === ( $parsed['attrs']['query']['postType'] ?? '' )
			&& ( POTW_HOME_QUERY_ID === (int) ( $parsed['attrs']['queryId'] ?? -1 ) || potw_is_session_page() ) ) {
			$GLOBALS['potw_in_session_list'] = true;
		}
		return $parsed;
	}
);

add_filter(
	'post_class',
	function ( $classes, $class, $post_id ) {
		if ( empty( $GLOBALS['potw_in_session_list'] ) || 'lesson' !== get_post_type( $post_id ) ) {
			return $classes;
		}
		$start = (string) get_post_meta( $post_id, 'lesson_start_date', true );
		$end   = (string) get_post_meta( $post_id, 'lesson_end_date', true );
		$today = potw_lesson_today();
		if ( $start && $end && $start <= $today && $today <= $end ) {
			$classes[] = 'is-this-week';
		} elseif ( $start > $today ) {
			$classes[] = 'is-upcoming';
		}
		return $classes;
	},
	10,
	3
);

/** Lesson lists are always the table (the Grid / List switch is hidden), whatever view was saved before. */
add_action(
	'wp_enqueue_scripts',
	function () {
		wp_add_inline_script( 'potw-grid-list', "document.documentElement.classList.remove('view-grid');document.documentElement.classList.add('view-list');try{localStorage.removeItem('potwPostView');}catch(e){}" );
	},
	20
);


/**
 * Every lesson needs a Begin date to land in a session: if it is left empty,
 * use the publish date, with the End date a week later.
 */
add_action(
	'acf/save_post',
	function ( $post_id ) {
		if ( ! is_numeric( $post_id ) || 'lesson' !== get_post_type( $post_id ) ) {
			return;
		}
		if ( ! get_post_meta( $post_id, 'lesson_start_date', true ) ) {
			$ts = get_post_time( 'U', false, $post_id );
			update_field( 'lesson_start_date', gmdate( 'Ymd', $ts ), $post_id );
			if ( ! get_post_meta( $post_id, 'lesson_end_date', true ) ) {
				update_field( 'lesson_end_date', gmdate( 'Ymd', $ts + 7 * DAY_IN_SECONDS ), $post_id );
			}
		}
		potw_sessions_flush( $post_id );
	},
	20
);
