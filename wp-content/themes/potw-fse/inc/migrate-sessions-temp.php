<?php
/**
 * ONE-TIME migration: create Session terms for every study year Dan's site
 * already has lessons for (so the Current Session page looks identical right
 * after cutover), carrying over the old "Study year" post's title/intro/dates
 * line/excerpt for 2026-27. Run once via:
 *   /wp-admin/admin-ajax.php?action=potw_migrate_sessions&_wpnonce=...&apply=1
 * (dry run without apply=1). This file is not required anywhere once the
 * migration has run -- it's left in place only as a record of what ran.
 *
 * @package potw-fse
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_ajax_potw_migrate_sessions',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Not allowed', 403 );
		}
		$apply = ! empty( $_REQUEST['apply'] ); // phpcs:ignore
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'wp_rest' ) ) {
			wp_send_json_error( 'Bad nonce', 403 );
		}

		$acts_intro_first = 'From September 10, 2026 to May 20, 2027 we will be studying the Book of Acts. This unit will cover all 28 chapters covering the early church from its beginning. As added bonuses, we’ll be providing teachings on how the Bible came to be; the first and second 1,000 years of the Church; and sharing mini-biographies on key influential figures who impacted the church, their community, and the world. We also have a team of seven lecturers who will bring insight and application to each study.';

		$acts_intro_rest = <<<'HTML'
<h3 class="wp-block-heading">And you will receive…</h3>

<blockquote class="wp-block-quote is-layout-flow wp-block-quote-is-layout-flow">
<p class="wp-block-paragraph">“Peter replied, “Repent and be baptized, every one of you, in the name of Jesus Christ so that your sins may be forgiven. And you will receive the gift of the Holy Spirit. The promise is for you and your children and for all who are far off for all whom the Lord our God will call.”</p>



<p class="wp-block-paragraph">“Those who accepted his message were baptized and about three thousand were added to their number that day.“</p>
<cite>Acts 2:38, 39, 41</cite></blockquote>

<blockquote class="wp-block-quote is-layout-flow wp-block-quote-is-layout-flow">
<p class="wp-block-paragraph">“For we cannot help speaking about what we have seen and heard.”</p>
<cite>Acts 4:20</cite></blockquote>

<h3 class="wp-block-heading">…and in all Judea and Samaria</h3>

<blockquote class="wp-block-quote is-layout-flow wp-block-quote-is-layout-flow">
<p class="wp-block-paragraph">“On that day a great persecution broke out against the church at Jerusalem, and all except the apostles were scattered throughout Judea and Samaria.”</p>
<cite>Acts 8:1</cite></blockquote>

<blockquote class="wp-block-quote is-layout-flow wp-block-quote-is-layout-flow">
<p class="wp-block-paragraph">Then Philip began with that very passage of Scripture and told him [the Ethiopian eunuch] the good news about Jesus.”</p>
<cite>Acts 8:35</cite></blockquote>

<h3 class="wp-block-heading">and to the ends of the earth.</h3>

<blockquote class="wp-block-quote is-layout-flow wp-block-quote-is-layout-flow">
<p class="wp-block-paragraph">“At Iconium, Paul and Barnabas went as usual to the Jewish synagogue. There they spoke so effectively that a great number of Jews and Gentiles believed.</p>
<cite>Acts 14:1</cite></blockquote>

<blockquote class="wp-block-quote is-layout-flow wp-block-quote-is-layout-flow">
<p class="wp-block-paragraph">“So Paul stayed for a year and a half [in Corinth] teaching them the Word of God.”</p>
<cite>Acts 18:11</cite></blockquote>

<blockquote class="wp-block-quote is-layout-flow wp-block-quote-is-layout-flow">
<p class="wp-block-paragraph">“The following night the Lord stood near Paul and said, “Take courage! As you have testified about me in Jerusalem, so you must also testify in Rome.”</p>
<cite>Acts 23:11</cite></blockquote>
HTML;

		// Note: years below are named after the Category that's actually most common
		// among their lessons (what the site already showed as the year's "book" badge),
		// NOT the official /lesson-series/ history list -- a few years' lesson dates are
		// known to be stale imports, so the two don't always agree (e.g. 2020-21 here is
		// "Revelation" by lesson data, though the 1976- history list says "Exodus and
		// Possession" for that year). Using what's already visibly displayed avoids
		// introducing a brand-new, possibly-wrong title. The separate "Book / series name"
		// override field is left empty for these, so /lesson-series/ is completely
		// unaffected and keeps showing exactly what it always has.
		$plan = array(
			2026 => array(
				'name'       => 'Experiencing God’s Power Through Acts',
				'start'      => '20260801',
				'end'        => '20270731',
				'dates_line' => 'September 10, 2026 – May 20, 2027',
				'book_name'  => '',
				'excerpt'    => 'From September 10, 2026 to May 20, 2027 we will be studying the Book of Acts: all 28 chapters, covering the early church from its beginning.',
				'intro'      => '<p>' . $acts_intro_first . "</p>\n" . $acts_intro_rest,
			),
			2025 => array( 'name' => 'Isaiah', 'start' => '20250801', 'end' => '20260731' ),
			2024 => array( 'name' => 'John', 'start' => '20240801', 'end' => '20250731' ),
			2023 => array( 'name' => 'Genesis', 'start' => '20230801', 'end' => '20240731' ),
			2022 => array( 'name' => 'Psalms', 'start' => '20220801', 'end' => '20230731' ),
			2020 => array( 'name' => 'Revelation', 'start' => '20200801', 'end' => '20210731' ),
		);

		$report = array();
		foreach ( $plan as $year => $cfg ) {
			$existing = term_exists( $cfg['name'], POTW_SESSION_TAX );
			$term_id  = 0;
			if ( $existing && ! is_wp_error( $existing ) ) {
				$term_id = (int) $existing['term_id'];
				$row     = array( 'year' => $year, 'name' => $cfg['name'], 'status' => 'exists', 'term_id' => $term_id );
			} elseif ( $apply ) {
				$ins = wp_insert_term( $cfg['name'], POTW_SESSION_TAX );
				if ( is_wp_error( $ins ) ) {
					$report[] = array( 'year' => $year, 'name' => $cfg['name'], 'status' => 'error', 'error' => $ins->get_error_message() );
					continue;
				}
				$term_id = (int) $ins['term_id'];
				$row     = array( 'year' => $year, 'name' => $cfg['name'], 'status' => 'created', 'term_id' => $term_id );
			} else {
				$row = array( 'year' => $year, 'name' => $cfg['name'], 'status' => 'would create (dry run)' );
			}

			if ( $apply && $term_id ) {
				update_field( 'session_start_date', $cfg['start'], POTW_SESSION_TAX . '_' . $term_id );
				update_field( 'session_end_date', $cfg['end'], POTW_SESSION_TAX . '_' . $term_id );
				if ( ! empty( $cfg['dates_line'] ) ) {
					update_field( 'session_dates_line', $cfg['dates_line'], POTW_SESSION_TAX . '_' . $term_id );
				}
				if ( ! empty( $cfg['book_name'] ) ) {
					update_field( 'session_book_name', $cfg['book_name'], POTW_SESSION_TAX . '_' . $term_id );
				}
				if ( ! empty( $cfg['excerpt'] ) ) {
					update_field( 'session_excerpt', $cfg['excerpt'], POTW_SESSION_TAX . '_' . $term_id );
				}
				if ( ! empty( $cfg['intro'] ) ) {
					update_field( 'session_intro', $cfg['intro'], POTW_SESSION_TAX . '_' . $term_id );
				}
				$sync        = potw_session_sync_term( $term_id );
				$row['sync'] = $sync;
			}
			$report[] = $row;
		}

		if ( $apply ) {
			// Catch any lesson the term-by-term sync missed/mismatched (e.g. one whose
			// date matches no plan above), and tidy the "Study year" post now it's migrated.
			$lesson_ids = get_posts( array( 'post_type' => 'lesson', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) );
			foreach ( $lesson_ids as $lid ) {
				potw_session_sync_lesson( $lid );
			}
			if ( defined( 'POTW_STUDY_YEAR' ) ) {
				$old = get_posts( array( 'post_type' => POTW_STUDY_YEAR, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
				foreach ( $old as $pid ) {
					wp_trash_post( $pid );
				}
				$report[] = array( 'trashed_study_year_posts' => $old );
			}
			delete_transient( 'potw_lesson_sessions_v2' );
			delete_transient( 'potw_older_ids_v3' );
			delete_transient( 'potw_series_overrides' );
		}

		wp_send_json_success( array( 'apply' => $apply, 'plan' => $report, 'older_count_after' => function_exists( 'potw_older_ids' ) ? count( potw_older_ids() ) : null ) );
	}
);

add_action(
	'wp_ajax_potw_trash_old_study_year_posts',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Not allowed', 403 );
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'wp_rest' ) ) {
			wp_send_json_error( 'Bad nonce', 403 );
		}
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status != 'trash'", 'study_year' ) );
		$done = array();
		foreach ( $ids as $id ) {
			$done[] = array( 'id' => (int) $id, 'result' => (bool) wp_trash_post( (int) $id ) );
		}
		wp_send_json_success( $done );
	}
);
