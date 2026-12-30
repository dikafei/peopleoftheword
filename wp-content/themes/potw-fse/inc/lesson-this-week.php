<?php
/**
 * [potw_this_week]: this week's lesson and its memory verse (homepage).
 *
 * This week = Start Date has arrived and End Date has not passed. When there is no
 * lesson this week (holidays), the next one in the study is shown, labelled as such.
 * After the last lesson of a study nothing is shown.
 *
 * @package potw-fse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @return array|null { id, current (bool) } */
function potw_this_week_lesson() {
	$today   = potw_lesson_today();
	$session = potw_sessions()[ potw_current_session_year() ] ?? null;
	if ( ! $session ) {
		return null;
	}
	$ids  = get_posts(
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
	);
	$now  = null;
	$next = null;
	foreach ( $ids as $id ) {
		$start = (string) get_post_meta( $id, 'lesson_start_date', true );
		if ( ! preg_match( '/^\d{8}$/', $start ) || preg_match( '/calendar|schedule/i', get_the_title( $id ) ) ) {
			continue;
		}
		$end = (string) get_post_meta( $id, 'lesson_end_date', true );
		$end = $end >= $start ? $end : gmdate( 'Ymd', strtotime( $start . ' +6 days' ) );
		if ( $start <= $today && $end >= $today && ( ! $now || $start > $now[1] ) ) {
			$now = array( $id, $start ); // two overlap on the changeover day: the newer one.
		} elseif ( $start > $today && ( ! $next || $start < $next[1] ) ) {
			$next = array( $id, $start );
		}
	}
	$pick = $now ? $now : $next;
	return $pick ? array( 'id' => $pick[0], 'current' => (bool) $now ) : null;
}

add_shortcode(
	'potw_this_week',
	function () {
		$lesson = potw_this_week_lesson();
		if ( ! $lesson ) {
			return '';
		}
		$id    = $lesson['id'];
		$title = get_the_title( $id );
		$verse = (string) get_post_meta( $id, 'lesson_verse', true );
		$dates = potw_date_range( get_post_meta( $id, 'lesson_start_date', true ), get_post_meta( $id, 'lesson_end_date', true ), 'F' );

		$html  = '<section class="potw-week" aria-labelledby="potw-week-title"><div class="potw-week__lesson">';
		$html .= '<p class="potw-week__eyebrow">' . ( $lesson['current'] ? esc_html__( 'This week’s lesson', 'potw-fse' ) : esc_html__( 'Next lesson', 'potw-fse' ) ) . '</p>';
		$html .= '<h2 id="potw-week-title" class="potw-week__title"><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( $title ) . '</a></h2>';
		if ( $verse && ! potw_same_text( $verse, $title ) ) {
			$html .= '<p class="potw-week__verse">' . esc_html( $verse ) . '</p>';
		}
		if ( $dates ) {
			$html .= '<p class="potw-week__dates">' . esc_html( $dates ) . '</p>';
		}
		$html .= '<p class="potw-week__action"><a class="potw-week__button" href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html__( 'Open Lesson', 'potw-fse' ) . '<span class="screen-reader-text">: ' . esc_html( $title ) . '</span></a></p></div>';

		$memory = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) get_post_meta( $id, 'memory_verse', true ) ), ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' !== $memory ) {
			$ref = '';
			// Entered as: Matthew 7:7: "Ask and it will be given to you…"
			if ( preg_match( '/^([^"“]{3,40}\d)\s*[:\-–—]\s*["“](.+?)["”]?$/u', $memory, $m ) ) {
				$ref    = trim( $m[1] );
				$memory = '“' . $m[2] . '”';
			}
			$html .= '<div class="potw-week__memory"><h3 class="potw-week__memory-title">' . ( $lesson['current'] ? esc_html__( 'This week’s memory verse', 'potw-fse' ) : esc_html__( 'Memory verse', 'potw-fse' ) ) . '</h3>';
			$html .= '<blockquote class="potw-week__quote"><p>' . esc_html( $memory ) . '</p>' . ( $ref ? '<cite>' . esc_html( $ref ) . '</cite>' : '' ) . '</blockquote></div>';
		}
		return $html . '</section>';
	}
);
