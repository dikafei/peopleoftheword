<?php
/**
 * Archive, full-year homework and small list tweaks.
 *
 * 1. "Open Lesson" button says "Open Calendar" / "Open Schedule" for those entries.
 * 3. [potw_archive]: browse everything by book of the Bible (Old / New Testament),
 *    plus Themes and Church History, like the old site's Archive pages.
 * 4. Book (category) pages: all lessons on one page in chapter order, and for
 *    lessons from the old Archive the year on their files instead of re-post dates.
 *
 * @package potw-fse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------------------ */
/* 1. Button label                                                           */
/* ------------------------------------------------------------------------ */

add_filter(
	'render_block_core/read-more',
	function ( $content, $block, $instance = null ) {
		$post_id = function_exists( 'potw_block_post_id' ) ? potw_block_post_id( $instance ) : (int) get_the_ID();
		if ( ! $post_id || 'lesson' !== get_post_type( $post_id ) ) {
			return $content;
		}
		$title = get_the_title( $post_id );
		$label = '';
		if ( preg_match( '/calendar/i', $title ) ) {
			$label = __( 'Open Calendar', 'potw-fse' );
		} elseif ( preg_match( '/schedule/i', $title ) ) {
			$label = __( 'Open Schedule', 'potw-fse' );
		}
		return $label ? str_replace( 'Open Lesson', esc_html( $label ), $content ) : $content;
	},
	10,
	3
);

/* ------------------------------------------------------------------------ */
/* Helpers                                                                   */
/* ------------------------------------------------------------------------ */

/** Years written on a lesson's files: lecture years, else homework years. */
function potw_file_years( $post_id ) {
	$years = array();
	foreach ( array( array( 'lesson_file', 'lesson_year' ), array( 'homework_file', 'homework_year' ) ) as $pair ) {
		list( $rep, $sub ) = $pair;
		$n = (int) get_post_meta( $post_id, $rep, true );
		for ( $i = 0; $i < $n; $i++ ) {
			$y = (int) get_post_meta( $post_id, "{$rep}_{$i}_{$sub}", true );
			if ( $y ) {
				$years[] = $y;
			}
		}
		if ( $years ) {
			break;
		}
	}
	$years = array_unique( $years );
	sort( $years );
	return $years;
}

/** Every year on a lesson's files (lecture and homework). */
function potw_all_file_years( $post_id ) {
	$years = array();
	foreach ( array( array( 'lesson_file', 'lesson_year' ), array( 'homework_file', 'homework_year' ) ) as $pair ) {
		list( $rep, $sub ) = $pair;
		$n = (int) get_post_meta( $post_id, $rep, true );
		for ( $i = 0; $i < $n; $i++ ) {
			$y = (int) get_post_meta( $post_id, "{$rep}_{$i}_{$sub}", true );
			if ( $y ) {
				$years[] = $y;
			}
		}
	}
	return array_values( array_unique( $years ) );
}

/**
 * Old Archive post that the old site reused for a recent study (it has files from
 * after the first study year). The recent study has its own lessons, so these
 * copies are left out of the lists.
 */
function potw_is_reused( $post_id ) {
	if ( ! potw_session_lesson_is_archived( $post_id ) || ! function_exists( 'potw_oldest_session' ) ) {
		return false;
	}
	$years = potw_all_file_years( $post_id );
	if ( ! $years || max( $years ) <= potw_oldest_session() + 1 ) {
		return false;
	}
	// Only a copy if a current (non-Archive) lesson with the same title exists.
	return isset( potw_current_titles()[ potw_sort_title( $post_id ) ] );
}

/** Sort titles of all current (non-Archive) lessons, for spotting reused copies. */
function potw_current_titles() {
	static $titles = null;
	if ( null === $titles ) {
		$titles = array();
		$ids    = get_posts(
			array(
				'post_type'      => 'lesson',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array(
						'key'     => '_potw_archive',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_potw_archive',
						'value'   => '1',
						'compare' => '!=',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			$titles[ potw_sort_title( $id ) ] = true;
		}
	}
	return $titles;
}

/** "2017" or "2016–2017". */
function potw_file_years_label( $post_id ) {
	$y = potw_file_years( $post_id );
	if ( ! $y ) {
		return '';
	}
	// "2021, 2019, 2018": the years the files are from, newest first (not a range).
	rsort( $y );
	return implode( ', ', $y );
}

/** Ymd used to sort lessons by date: Begin date, or for old Archive lessons the latest year on their files. */
function potw_effective_date( $post_id ) {
	static $cache = array();
	if ( isset( $cache[ $post_id ] ) ) {
		return $cache[ $post_id ];
	}
	if ( potw_session_lesson_is_archived( $post_id ) ) {
		$y = potw_file_years( $post_id );
		if ( $y ) {
			return $cache[ $post_id ] = (int) ( end( $y ) . '0101' );
		}
	}
	$start = (string) get_post_meta( $post_id, 'lesson_start_date', true );
	return $cache[ $post_id ] = preg_match( '/^\d{8}$/', $start ) ? (int) $start : (int) get_post_time( 'Ymd', false, $post_id );
}

/** Natural sort key for a title ("Isaiah 1:1–2:22" → "isaiah 1:1-2:22"). */
function potw_sort_title( $post_id ) {
	$t = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
	$t = strtolower( str_replace( array( '–', '—' ), '-', $t ) );
	$t = preg_replace( '/\s*-\s*/', '-', preg_replace( '/\s+/u', ' ', trim( $t ) ) ); // "34:1 – 37:36" == "34:1-37:36".
	$t = preg_replace( '/^[^\p{L}\p{N}]+/u', '', $t ); // leading quotes.
	return preg_replace( '/^the\s+/', '', $t );         // "The Priesthood" sorts under P.
}

/** The Archive's lesson counts change when a lesson does. */
function potw_flush_category_counts() {
	delete_transient( 'potw_cat_counts_v3' );
}
add_action( 'save_post_lesson', 'potw_flush_category_counts' );

/* ------------------------------------------------------------------------ */
/* 3. Archive page: [potw_archive]                                           */
/* ------------------------------------------------------------------------ */

function potw_bible_books() {
	return array(
		'ot' => array( 'Genesis', 'Exodus', 'Leviticus', 'Numbers', 'Deuteronomy', 'Joshua', 'Judges', 'Ruth', '1 Samuel', '2 Samuel', '1 Kings', '2 Kings', '1 Chronicles', '2 Chronicles', 'Ezra', 'Nehemiah', 'Esther', 'Job', 'Psalms', 'Proverbs', 'Ecclesiastes', 'Song of Solomon', 'Isaiah', 'Jeremiah', 'Lamentations', 'Ezekiel', 'Daniel', 'Hosea', 'Joel', 'Amos', 'Obadiah', 'Jonah', 'Micah', 'Nahum', 'Habakkuk', 'Zephaniah', 'Haggai', 'Zechariah', 'Malachi' ),
		'nt' => array( 'Matthew', 'Mark', 'Luke', 'John', 'Acts', 'Romans', '1 Corinthians', '2 Corinthians', 'Galatians', 'Ephesians', 'Philippians', 'Colossians', '1 Thessalonians', '2 Thessalonians', '1 Timothy', '2 Timothy', 'Titus', 'Philemon', 'Hebrews', 'James', '1 Peter', '2 Peter', '1 John', '2 John', '3 John', 'Jude', 'Revelation' ),
	);
}

/** Lesson count per category (lessons only). */
function potw_category_lesson_counts() {
	$cached = get_transient( 'potw_cat_counts_v3' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'lesson',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	$out = array();
	foreach ( $ids as $id ) {
		if ( potw_is_reused( $id ) ) {
			continue;
		}
		foreach ( wp_get_post_categories( $id ) as $c ) {
			$out[ $c ] = ( $out[ $c ] ?? 0 ) + 1;
		}
	}
	set_transient( 'potw_cat_counts_v3', $out, DAY_IN_SECONDS );
	return $out;
}

function potw_archive_shortcode() {
	$books  = potw_bible_books();
	$counts = potw_category_lesson_counts();
	$terms  = get_terms(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
		)
	);
	$by_book = array(
		'ot' => array(),
		'nt' => array(),
	);
	$other   = array();
	foreach ( $terms as $t ) {
		$n = $counts[ $t->term_id ] ?? 0;
		if ( ! $n || 'uncategorized' === $t->slug ) {
			continue;
		}
		$first = trim( explode( '/', $t->name )[0] );
		$placed = false;
		foreach ( $books as $testament => $list ) {
			$pos = array_search( $first, $list, true );
			if ( false !== $pos ) {
				$by_book[ $testament ][] = array( $pos, $t, $n );
				$placed                  = true;
				break;
			}
		}
		if ( ! $placed ) {
			$other[] = array( $t, $n );
		}
	}
	foreach ( $by_book as &$list ) {
		usort(
			$list,
			function ( $a, $b ) {
				return $a[0] <=> $b[0] ?: strcmp( $a[1]->name, $b[1]->name );
			}
		);
	}
	unset( $list );

	$card = function ( $t, $n ) {
		return '<li><a class="potw-archive__book" href="' . esc_url( get_term_link( $t ) ) . '"><span class="potw-archive__name">' . esc_html( $t->name ) . '</span><span class="potw-archive__count">' . esc_html( sprintf( _n( '%d lesson', '%d lessons', $n, 'potw-fse' ), $n ) ) . '</span></a></li>';
	};

	$html = '<div class="potw-archive">';
	foreach ( array( 'ot' => __( 'Old Testament', 'potw-fse' ), 'nt' => __( 'New Testament', 'potw-fse' ) ) as $key => $label ) {
		if ( ! $by_book[ $key ] ) {
			continue;
		}
		$html .= '<section class="potw-archive__section"><h2>' . esc_html( $label ) . '</h2><ul class="potw-archive__grid">';
		foreach ( $by_book[ $key ] as $row ) {
			$html .= $card( $row[1], $row[2] );
		}
		$html .= '</ul></section>';
	}
	$page = get_page_by_path( defined( 'POTW_SESSION_PAGE' ) ? POTW_SESSION_PAGE : 'current-session' );
	if ( $page ) {
		$html .= '<p class="potw-archive__years">' . esc_html__( 'Looking for a study year?', 'potw-fse' ) . ' <a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html__( 'Browse by year on Current Session', 'potw-fse' ) . ' →</a></p>';
	}
	return $html . '</div>';
}
add_shortcode( 'potw_archive', 'potw_archive_shortcode' );

/* ------------------------------------------------------------------------ */
/* 4. Book pages: all lessons, chapter order, file year for old lessons      */
/* ------------------------------------------------------------------------ */

function potw_is_book_archive() {
	return ! is_admin() && is_category();
}

add_action(
	'pre_get_posts',
	function ( $q ) {
		if ( $q->is_main_query() && ! is_admin() && $q->is_category() ) {
			$q->set( 'posts_per_page', 300 );
			$q->set( 'no_found_rows', true );
		}
	},
	20
);

/* Query Loop blocks that inherit the main query on book pages. */
add_filter(
	'query_loop_block_query_vars',
	function ( $query ) {
		if ( potw_is_book_archive() && 'lesson' === ( $query['post_type'] ?? '' ) ) {
			$query['posts_per_page'] = 300;
		}
		return $query;
	},
	20
);

add_filter(
	'the_posts',
	function ( $posts, $q ) {
		if ( is_admin() || ! ( $q->is_category() || $q->get( 'potw_older' ) ) ) {
			return $posts;
		}
		$posts = array_values(
			array_filter(
				$posts,
				function ( $p ) {
					return 'lesson' !== $p->post_type || ! potw_is_reused( $p->ID );
				}
			)
		);
		if ( count( $posts ) < 2 ) {
			return $posts;
		}
		if ( is_category( array( 'church-history-biographies', 'church-history-lectures' ) ) ) {
			// Biographies and lectures: A to Z.
			usort(
				$posts,
				function ( $a, $b ) {
					return strnatcasecmp( potw_sort_title( $a->ID ), potw_sort_title( $b->ID ) );
				}
			);
			return $posts;
		}
		usort(
			$posts,
			function ( $a, $b ) {
				// Latest first: Begin date for current lessons, the year on the files for old Archive lessons.
				$c = potw_effective_date( $b->ID ) <=> potw_effective_date( $a->ID );
				return $c ? $c : strnatcasecmp( potw_sort_title( $b->ID ), potw_sort_title( $a->ID ) ); // same date: later chapter first.
			}
		);
		return $posts;
	},
	10,
	2
);

/**
 * Lessons from the old Archive were re-posted in 2020–2021, so their Begin/End
 * dates say nothing. Show the year on their files instead, unless someone has since
 * given the lesson a real date (see potw_session_lesson_is_archived()).
 */
add_filter(
	'render_block_core/paragraph',
	function ( $content, $block, $instance = null ) {
		$key = $block['attrs']['metadata']['bindings']['content']['args']['key'] ?? '';
		if ( ! in_array( $key, array( 'lesson_start_date', 'lesson_end_date' ), true ) ) {
			return $content;
		}
		$post_id = function_exists( 'potw_block_post_id' ) ? potw_block_post_id( $instance ) : 0;
		if ( ! $post_id ) {
			return $content;
		}
		if ( ! potw_session_lesson_is_archived( $post_id ) ) {
			// One short range ("Sep 12 – 19, 2026") instead of two full dates; on the
			// lesson's own page the month is written out and the meeting day follows.
			if ( 'lesson' !== get_post_type( $post_id ) ) {
				return $content;
			}
			$own   = is_singular( 'lesson' ) && get_queried_object_id() === $post_id;
			$range = potw_date_range( get_post_meta( $post_id, 'lesson_start_date', true ), get_post_meta( $post_id, 'lesson_end_date', true ), $own ? 'F' : 'M' );
			if ( '' === $range ) {
				return $content;
			}
			if ( $own ) {
				$meets = potw_meeting_line( $post_id );
				return 'lesson_end_date' === $key ? '' : '<p class="potw-date-range">' . esc_html( $range ) . ( $meets ? '<span class="potw-date-range__meets">' . esc_html( $meets ) . '</span>' : '' ) . '</p>';
			}
			$range = preg_replace( '/, \d{4}/', '<span class="potw-date-range__year">$0</span>', esc_html( $range ) );
			if ( potw_shows_meeting_day() ) {
				$range = potw_meeting_cell( $post_id, $range );
			}
			return 'lesson_end_date' === $key ? '' : '<p class="potw-date-range">' . $range . '</p>';
		}
		if ( 'lesson_end_date' === $key ) {
			return '';
		}
		$label = potw_file_years_label( $post_id );
		return $label ? '<p class="potw-file-year">' . esc_html( $label ) . '</p>' : '';
	},
	20,
	3
);

/* Book pages say "Genesis", not "Category: Genesis". */
add_filter( 'get_the_archive_title_prefix', '__return_empty_string' );

/* Themes and Church History pages: every row would show the same category, so drop the Book column there. */
const POTW_NO_BOOK_CATEGORIES = array( 'themes', 'church-history-biographies', 'church-history-lectures' );

add_filter(
	'body_class',
	function ( $classes ) {
		if ( is_category( POTW_NO_BOOK_CATEGORIES ) ) {
			$classes[] = 'potw-no-book';
		}
		if ( is_category( array( 'church-history-biographies', 'church-history-lectures' ) ) ) {
			$classes[] = 'potw-no-date';
		}
		return $classes;
	}
);

/* Sortable tables: each lesson row carries its sort date (Ymd) as a class, read by table-sort.js. */
add_filter(
	'post_class',
	function ( $classes, $class, $post_id ) {
		if ( 'lesson' === get_post_type( $post_id ) && ! is_singular( 'lesson' ) && function_exists( 'potw_effective_date' ) ) {
			$classes[] = 'potw-sort-' . potw_effective_date( $post_id );
		}
		return $classes;
	},
	10,
	3
);

add_action(
	'wp_enqueue_scripts',
	function () {
		$file = get_stylesheet_directory() . '/assets/js/table-sort.js';
		if ( file_exists( $file ) ) {
			wp_enqueue_script( 'potw-table-sort', get_stylesheet_directory_uri() . '/assets/js/table-sort.js', array( 'potw-grid-list' ), filemtime( $file ), true );
		}
	},
	30
);
