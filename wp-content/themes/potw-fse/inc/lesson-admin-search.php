<?php
/**
 * Search box on Lessons → All Lessons (wp-admin).
 *
 * WordPress looks for the letters anywhere in the full text and lists the hits by
 * date or title, so the lesson you want is buried. Here the title, verse, lecturers,
 * category and Session are searched instead, best match first, and "John 3" or
 * "Acts 11" is understood as a Bible passage. Nothing found: WordPress' own search.
 *
 * @package potw-fse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @return int[] Lesson IDs, best match first. All statuses except the bin's. */
function potw_admin_search_ids( $term ) {
	global $wpdb;
	$q     = trim( potw_search_norm( $term ), " \"'?!.," );
	$ref   = potw_search_reference( $q );
	$words = array_slice( array_values( array_unique( preg_split( '/[^\p{L}\p{N}\']+/u', $q, -1, PREG_SPLIT_NO_EMPTY ) ) ), 0, 8 );
	if ( ! $words ) {
		return array();
	}
	$posts = $wpdb->get_results( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'lesson' AND post_status NOT IN ('auto-draft','inherit')" ); // phpcs:ignore
	$meta  = array();
	foreach ( $wpdb->get_results( "SELECT m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'lesson' WHERE m.meta_value <> '' AND m.meta_key REGEXP '^(lesson_verse|lesson_start_date|(lesson_file|homework_file|lesson_bios)_[0-9]+_(lecturer_name|homework_lecturer_name|bio_name))$'" ) as $r ) { // phpcs:ignore
		$meta[ $r->post_id ][ 'lesson_verse' === $r->meta_key || 'lesson_start_date' === $r->meta_key ? $r->meta_key : 'people' ][] = $r->meta_value;
	}
	$terms = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id, tt.taxonomy, t.name FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = 'lesson' WHERE tt.taxonomy IN ('category', %s)", POTW_SESSION_TAX ) ) as $r ) { // phpcs:ignore
		$terms[ $r->object_id ][ $r->taxonomy ][] = $r->name;
	}

	$hits = array();
	foreach ( $posts as $p ) {
		$m       = $meta[ $p->ID ] ?? array();
		$t       = $terms[ $p->ID ] ?? array();
		$title   = potw_search_norm( $p->post_title );
		$session = ! empty( $t[ POTW_SESSION_TAX ] );
		$score   = 0;
		if ( $ref && $ref[1] ) {
			foreach ( array_merge( potw_search_passages( $p->post_title ), potw_search_passages( $m['lesson_verse'][0] ?? '' ) ) as $x ) {
				$at = $ref[1] * 1000 + $ref[2];
				if ( $x[0] === $ref[0] && $x[1] && $ref[1] >= $x[1] && $ref[1] <= $x[3] && ( ! $ref[2] || ( $at >= $x[1] * 1000 + $x[2] && $at <= $x[3] * 1000 + $x[4] ) ) ) {
					$score = 2000;
				}
			}
		}
		$fields = array(
			array( $title, 100 ),
			array( potw_search_norm( $m['lesson_verse'][0] ?? '' ), 60 ),
			array( potw_search_norm( implode( ' | ', $m['people'] ?? array() ) ), 50 ),
			array( potw_search_norm( implode( ' | ', $t['category'] ?? array() ) ), 30 ),
			array( potw_search_norm( implode( ' | ', $t[ POTW_SESSION_TAX ] ?? array() ) ), 30 ),
		);
		$sum = 0;
		foreach ( $words as $w ) {
			$best = 0;
			foreach ( $fields as $f ) {
				// From the start of a word, so typing "prep" already finds "Prepare". Whole numbers only.
				if ( $f[1] > $best && preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $w, '/' ) . ( ctype_digit( $w ) ? '(?!\d)' : '' ) . '/u', $f[0] ) ) {
					$best = $f[1];
				}
			}
			if ( ! $best ) {
				$sum = 0;
				break;
			}
			$sum += $best;
		}
		if ( $sum && ! ( $ref && $ref[1] ) ) {
			$score += $sum + ( $title === $q ? 1000 : ( str_contains( $title, $q ) ? 300 : 0 ) );
		}
		if ( $score ) {
			$hits[] = array( (int) $p->ID, $score + ( $session ? 5 : 0 ), $title, (string) ( $m['lesson_start_date'][0] ?? '' ) );
		}
	}
	usort( $hits, fn( $a, $b ) => $b[1] <=> $a[1] ?: strnatcasecmp( $a[2], $b[2] ) ?: strcmp( $b[3], $a[3] ) );
	return array_column( $hits, 0 );
}

add_action(
	'pre_get_posts',
	function ( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'lesson' !== $query->get( 'post_type' ) || '' === trim( (string) $query->get( 's' ) ) ) {
			return;
		}
		$ids = potw_admin_search_ids( (string) $query->get( 's' ) );
		if ( ! $ids ) {
			return;
		}
		$query->set( 'post__in', $ids );
		$query->set( 'potw_admin_search', 1 );
		if ( empty( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- a clicked column header wins.
			$query->set( 'orderby', 'post__in' );
		}
	}
);

/** The IDs are already chosen: leave out WordPress' own text condition. */
add_filter(
	'posts_search',
	function ( $sql, $query ) {
		return $query->get( 'potw_admin_search' ) ? '' : $sql;
	},
	10,
	2
);
