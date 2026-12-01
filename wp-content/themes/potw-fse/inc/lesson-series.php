<?php
/**
 * Lesson Series by Year: the old "POW Lesson Series History" list, as a real list.
 * Shortcode [potw_series] (on the Archive page). Shows past and current study years only;
 * future years appear by themselves when their study year starts (1 August).
 *
 * @package potw-fse
 */

defined( 'ABSPATH' ) || exit;

/** Study year (the year it starts in) => series name. From the POW Lesson Series History (1988 not listed). */
function potw_series_defaults() {
	return array(
			1976 => 'United Kingdom',
			1977 => 'Writings of John',
			1978 => 'Divided Kingdom',
			1979 => 'Acts & General Letters',
			1980 => 'Exodus and Possession',
			1981 => 'Life of Christ',
			1982 => 'The Prophets Speak',
			1983 => 'Writings of Paul',
			1984 => 'In the Beginning . . . Beginning Again',
			1985 => 'Gospel and Letters of John',
			1986 => 'Psalms and Proverbs',
			1987 => 'Revelation and Prophecy',
			1989 => 'United Kingdom',
			1990 => 'Life of Christ',
			1991 => 'Divided Kingdom',
			1992 => 'General Letters . . . Personal Letters',
			1993 => 'Exodus and Possession',
			1994 => 'Building Foundation Faith',
			1995 => 'In the Beginning . . . Beginning Again',
			1996 => 'Revelation and Prophecy',
			1997 => 'Psalms and Proverbs',
			1998 => 'Gospel and Letters of John',
			1999 => 'Isaiah',
			2000 => 'The Book of Acts',
			2001 => 'The Prophets Speak',
			2002 => 'General Letters . . . Personal Letters',
			2003 => 'United Kingdom',
			2004 => 'Life of Christ',
			2005 => 'Divided Kingdom',
			2006 => 'Building Foundation Faith',
			2007 => 'Exodus and Possession',
			2008 => 'Revelation and Prophecy',
			2009 => 'Psalms and Proverbs',
			2010 => 'In the Beginning . . . Beginning Again',
			2011 => 'Gospel and Letters of John',
			2012 => 'Isaiah',
			2013 => 'The Book of Acts / Church History',
			2014 => 'The Prophets Speak',
			2015 => 'General Letters . . . Personal Letters',
			2016 => 'United Kingdom',
			2017 => 'Life of Christ',
			2018 => 'Divided Kingdom',
			2019 => 'Building Foundation Faith',
			2020 => 'Exodus and Possession',
			2021 => 'Revelation and Prophecy',
			2022 => 'Psalms and Proverbs',
			2023 => 'In the Beginning . . . Beginning Again',
			2024 => 'Gospel and Letters of John',
			2025 => 'Isaiah',
			2026 => 'The Book of Acts',
			2027 => 'The Prophets Speak',
			2028 => 'General Letters . . . Personal Letters',
			2029 => 'United Kingdom',
			2030 => 'Life of Christ',
	);
}

/** Names Dan typed in Lessons → Study years ("Series name"): year => name. */
function potw_series_overrides() {
	$cached = get_transient( 'potw_series_overrides' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$out = array();
	if ( defined( 'POTW_STUDY_YEAR' ) ) {
		$ids = get_posts(
			array(
				'post_type'      => POTW_STUDY_YEAR,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_potw_series', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_compare'   => '!=',
				'meta_value'     => '', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $ids as $id ) {
			$y = (int) get_post_meta( $id, '_potw_year', true );
			$n = trim( (string) get_post_meta( $id, '_potw_series', true ) );
			if ( $y && $n ) {
				$out[ $y ] = $n;
			}
		}
	}
	set_transient( 'potw_series_overrides', $out, DAY_IN_SECONDS );
	return $out;
}

/* Refresh when a study year is published, trashed or deleted. */
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( defined( 'POTW_STUDY_YEAR' ) && POTW_STUDY_YEAR === $post->post_type ) {
		delete_transient( 'potw_series_overrides' );
	}
}, 10, 3 );
add_action( 'deleted_post', fn() => delete_transient( 'potw_series_overrides' ) );

/** All series: history list, with Dan's names on top (his names win, and he can add new years). */
function potw_series_list() {
	$list = array_replace( potw_series_defaults(), potw_series_overrides() );
	ksort( $list );
	return apply_filters( 'potw_series_list', $list );
}

/** Series name for a study year, or ''. */
function potw_series_name( $year ) {
	$list = potw_series_list();
	return $list[ (int) $year ] ?? '';
}

function potw_series_shortcode( $atts = array() ) {
	$atts     = shortcode_atts( array( 'heading' => 'yes' ), $atts, 'potw_series' );
	$now      = function_exists( 'potw_session_of' ) ? potw_session_of( current_time( 'timestamp' ) ) : (int) gmdate( 'Y' );
	$sessions = function_exists( 'potw_sessions' ) ? potw_sessions() : array();
	$page     = get_page_by_path( defined( 'POTW_SESSION_PAGE' ) ? POTW_SESSION_PAGE : 'current-session' );
	$base     = $page ? get_permalink( $page ) : '';
	$list     = array_filter( potw_series_list(), fn( $y ) => $y <= $now, ARRAY_FILTER_USE_KEY );
	krsort( $list );

	$html  = '<section class="potw-archive__section potw-series" id="lesson-series">';
	if ( 'no' !== $atts['heading'] ) {
		$html .= '<h2>' . esc_html__( 'Browse Series by Year', 'potw-fse' ) . '</h2>';
		$html .= '<p class="potw-series__intro">' . esc_html( sprintf( /* translators: first year */ __( 'Every People of the Word study since %d. The series repeat in a cycle of about thirteen years.', 'potw-fse' ), (int) min( array_keys( $list ) ) ) ) . '</p>';
	}
	$decade = null;
	foreach ( $list as $year => $name ) {
		$d = (int) floor( $year / 10 ) * 10;
		if ( $d !== $decade ) {
			if ( null !== $decade ) {
				$html .= '</ul>';
			}
			$decade = $d;
			$html  .= '<h3 class="potw-series__decade">' . esc_html( $d . 's' ) . '</h3><ul class="potw-series__list">';
		}
		$label = function_exists( 'potw_session_label' ) ? potw_session_label( $year, true ) : (string) $year;
		$is    = (int) $year === (int) $now;
		$has   = $base && isset( $sessions[ $year ] );
		$html .= '<li class="potw-series__item' . ( $is ? ' is-current' : '' ) . ( $has ? ' has-link' : '' ) . '">';
		$html .= '<span class="potw-series__year">' . esc_html( $label ) . '</span>';
		if ( $has ) {
			$html .= '<a class="potw-series__name" href="' . esc_url( $is ? $base : add_query_arg( 'session', $year, $base ) ) . '">' . esc_html( $name ) . '</a>';
		} else {
			$html .= '<span class="potw-series__name">' . esc_html( $name ) . '</span>';
		}
		if ( $is ) {
			$html .= '<span class="potw-series__now">' . esc_html__( 'Current', 'potw-fse' ) . '</span>';
		}
		if ( $has ) {
			$html .= '<span class="potw-series__go" aria-hidden="true">' . esc_html__( 'View lessons', 'potw-fse' ) . ' →</span>';
		}
		$html .= '</li>';
	}
	if ( null !== $decade ) {
		$html .= '</ul>';
	}
	$html .= '</section>';
	return $html;
}
add_shortcode( 'potw_series', 'potw_series_shortcode' );
