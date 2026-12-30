<?php
/**
 * "Turn Word files into page content": the importer's Word conversion, for files
 * uploaded on this site.
 *
 * - A button on the lesson edit screen. It reads the files as they are on screen
 *   (saved or not) and puts the result in the editor. Nothing is stored until the
 *   lesson is saved, and Undo takes it back.
 * - An admin-only tool that fills every lesson that has files but no page content.
 *
 * A lecture is used wherever it was uploaded (Lesson File or Homework File). The
 * weekly question sheet is only used when a lesson has no lecture.
 *
 * @package potw-lesson-importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class POTW_LI_Convert {

	const NONCE = 'potw_li_convert';

	public static function init() {
		add_action( 'add_meta_boxes_' . POTW_LI_Importer::POST_TYPE, array( __CLASS__, 'meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_potw_li_convert', array( __CLASS__, 'ajax_convert' ) );
		add_action( 'wp_ajax_potw_li_fill_empty', array( __CLASS__, 'ajax_fill_empty' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Conversion                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * A lecture is used wherever it was uploaded: Lesson File first, then Homework File.
	 * The weekly question sheet is only used when there is no lecture at all.
	 *
	 * @param array $rows [ 'lecture' => row[], 'homework' => row[] ], row = name, year, word (attachment ID).
	 * @return array|WP_Error { content, report[], source: lecture|homework|questions }
	 */
	public static function convert( array $rows, $title, $verse, $lesson_id ) {
		$report = array();
		$body   = self::body( $rows['lecture'] ?? array(), 'lecture', $title, $verse, $lesson_id );
		if ( $body && '' !== trim( $body['content'] ) ) {
			return $body + array( 'source' => 'lecture' );
		}
		$report = array_merge( $report, $body['report'] ?? array() );

		$lectures = array();
		$sheets   = array();
		foreach ( $rows['homework'] ?? array() as $row ) {
			$one = self::body( array( $row ), 'other', $title, $verse, $lesson_id );
			if ( ! $one || '' === trim( $one['content'] ) ) {
				$report = array_merge( $report, $one['report'] ?? array() );
			} elseif ( self::is_question_sheet( $one['content'] ) ) {
				$sheets[] = array( 'row' => $row ) + $one;
			} else {
				$row['name'] = '' === $row['name'] ? 'Lecture' : $row['name'];
				$lectures[]  = $row;
			}
		}
		if ( $lectures ) {
			return self::body( $lectures, 'lecture', $title, $verse, $lesson_id ) + array( 'source' => 'homework' );
		}
		if ( $sheets ) {
			$out = '';
			foreach ( $sheets as $sheet ) {
				$inner = self::tidy_sheet( $sheet['content'] );
				if ( count( $sheets ) > 1 ) {
					$label = trim( ( $sheet['row']['name'] ? $sheet['row']['name'] : 'Questions' ) . ( $sheet['row']['year'] ? ' · ' . $sheet['row']['year'] : '' ) );
					$inner = "<!-- wp:paragraph {\"className\":\"potw-lecture-meta\"} -->\n<p class=\"potw-lecture-meta\">" . esc_html( $label ) . "</p>\n<!-- /wp:paragraph -->\n\n" . $inner;
				}
				$out   .= "\n<!-- wp:group {\"metadata\":{\"name\":\"Questions\"},\"className\":\"potw-lecture\",\"layout\":{\"type\":\"default\"}} -->\n<div class=\"wp-block-group potw-lecture\">\n" . $inner . "\n</div>\n<!-- /wp:group -->";
				$report = array_merge( $report, $sheet['report'] );
			}
			return array(
				'content' => "<!-- wp:group {\"className\":\"potw-lectures\",\"layout\":{\"type\":\"default\"}} -->\n<div class=\"wp-block-group potw-lectures\">" . $out . "\n</div>\n<!-- /wp:group -->",
				'report'  => $report,
				'source'  => 'questions',
			);
		}
		return new WP_Error( 'potw_convert', $report ? implode( ' ', $report ) : 'There is no Word file to convert. Add one under Lesson File or Homework File first.' );
	}

	/** Run rows that have a Word file through the importer. Null when there are none. */
	private static function body( array $rows, $kind, $title, $verse, $lesson_id ) {
		$data = array();
		$acf  = array();
		foreach ( $rows as $r ) {
			if ( 'attachment' !== get_post_type( (int) $r['word'] ) ) {
				continue;
			}
			$data[] = array(
				'name' => (string) $r['name'],
				'year' => (int) $r['year'],
				'kind' => $kind,
			);
			$acf[]  = array( 'lesson_word' => (int) $r['word'] );
		}
		if ( ! $data ) {
			return null;
		}
		return POTW_LI_Importer::build_body(
			array(
				'title'         => $title,
				'verse'         => $verse,
				'content'       => '',
				'lesson_rows'   => $data,
				'homework_rows' => array(),
			),
			$acf,
			$lesson_id
		);
	}

	private static function plain( $html ) {
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** "DAY 2 – REVIEW Acts 14:1-7" → "Day 2: Review Acts 14:1-7". */
	private static function day_heading( $text ) {
		return preg_replace_callback(
			'/^(?:DAY\s*(\d*)\s*[-–:.]*\s*)?(READ|REVIEW)?\b/i',
			function ( $m ) {
				$day  = 0 === stripos( $m[0], 'DAY' ) ? trim( 'Day ' . $m[1] ) : '';
				$verb = empty( $m[2] ) ? '' : ucfirst( strtolower( $m[2] ) );
				return $day . ( $day && $verb ? ': ' : ( $day ? ' ' : '' ) ) . $verb;
			},
			$text,
			1
		);
	}

	/** The weekly homework: short, and split into "DAY 1 … DAY 5". */
	private static function is_question_sheet( $content ) {
		$t = self::plain( $content );
		return str_word_count( $t ) < 1800 && preg_match_all( '/\bDAY\s*\d/i', $t ) >= 3;
	}

	/** Question sheets come out of Word with page furniture and uneven headings. */
	private static function tidy_sheet( $content ) {
		$groups = parse_blocks( $content );
		$blocks = $groups[0]['innerBlocks'][0]['innerBlocks'] ?? array();
		$p      = function ( $html ) {
			return "<!-- wp:paragraph -->\n<p>" . $html . "</p>\n<!-- /wp:paragraph -->";
		};
		$out    = array(); // [ type, html (inner, for p) or full markup, text ]
		foreach ( $blocks as $b ) {
			$full = serialize_block( $b );
			$text = self::plain( $full );
			if ( '' === $text || preg_match( '/^(\d\s)?[A-Za-z ]+\s\d+\s?[-–]\s?\d+$/u', $text ) && 'core/heading' === $b['blockName'] ) {
				continue; // page number such as "Acts 14-2".
			}
			if ( preg_match( '/^DAY\b.{0,12}\(?\s*(continued|cont)/i', $text ) ) {
				continue; // same day, next page.
			}
			if ( preg_match( '/^(DAY\b|READ\s+[A-Z0-9])/', $text ) && mb_strlen( $text ) < 110 ) {
				$out[] = array( 'h', "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( self::day_heading( $text ) ) . "</h2>\n<!-- /wp:heading -->", $text );
				continue;
			}
			if ( 'core/quote' === $b['blockName'] && preg_match( '/^[“"]?[^a-z]+[”"]?$/u', $text ) ) {
				$out[] = array( 'p', '<strong>' . esc_html( $text ) . '</strong>', $text ); // the week's theme, not a quotation.
				continue;
			}
			if ( 'core/paragraph' === $b['blockName'] && preg_match( '/<p[^>]*>(.*)<\/p>/s', $b['innerHTML'], $m ) ) {
				$last = count( $out ) - 1;
				if ( $last >= 0 && 'p' === $out[ $last ][0] && preg_match( '/^[a-z]{2,}/', $text ) && ! preg_match( '/[.?!:”"]$/u', $out[ $last ][2] ) ) {
					$out[ $last ][1] .= ' ' . $m[1]; // one sentence over two lines.
					$out[ $last ][2] .= ' ' . $text;
					continue;
				}
				$out[] = array( 'p', $m[1], $text );
				continue;
			}
			$out[] = array( 'x', $full, $text );
		}
		return implode(
			"\n\n",
			array_map(
				function ( $o ) use ( $p ) {
					return 'p' === $o[0] ? $p( $o[1] ) : $o[1];
				},
				$out
			)
		);
	}

	/** Rows as saved on a lesson. */
	public static function saved_rows( $lesson_id ) {
		$out = array();
		foreach ( array(
			'lecture'  => array( 'lesson_file', 'lecturer_name', 'lesson_year', 'lesson_word' ),
			'homework' => array( 'homework_file', 'homework_lecturer_name', 'homework_year', 'homework_word' ),
		) as $source => $f ) {
			$out[ $source ] = array();
			$n              = (int) get_post_meta( $lesson_id, $f[0], true );
			for ( $i = 0; $i < $n; $i++ ) {
				$out[ $source ][] = array(
					'name' => (string) get_post_meta( $lesson_id, "{$f[0]}_{$i}_{$f[1]}", true ),
					'year' => (int) get_post_meta( $lesson_id, "{$f[0]}_{$i}_{$f[2]}", true ),
					'word' => (int) get_post_meta( $lesson_id, "{$f[0]}_{$i}_{$f[3]}", true ),
				);
			}
		}
		return $out;
	}

	/** No text and nothing embedded in the body? */
	public static function is_empty_body( $content ) {
		return '' === trim( wp_strip_all_tags( strip_shortcodes( $content ) ) )
			&& ! preg_match( '/<(object|iframe|img|video|audio)\b|<!-- wp:(?!paragraph|group|spacer|separator)/', $content )
			&& ! preg_match( '/\[[a-z_-]+/', $content );
	}

	/* ------------------------------------------------------------------ */
	/* Button on the edit screen                                           */
	/* ------------------------------------------------------------------ */

	public static function meta_box() {
		add_meta_box( 'potw-li-convert', 'Page content from Word', array( __CLASS__, 'render_box' ), null, 'side', 'high' );
	}

	public static function render_box() {
		?>
		<p>Puts the text of this lesson's Word file on the page. It uses the lecture. If there isn't one yet, it uses the homework questions.</p>
		<p><button type="button" class="button button-primary" id="potw-li-convert-btn">Turn Word file into page content</button></p>
		<p id="potw-li-convert-msg" role="status" aria-live="polite"></p>
		<?php
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || POTW_LI_Importer::POST_TYPE !== $screen->post_type ) {
			return;
		}
		$file = dirname( __DIR__ ) . '/assets/convert.js';
		wp_enqueue_script( 'potw-li-convert', POTW_LI_URL . 'assets/convert.js', array( 'jquery', 'wp-data', 'wp-blocks', 'wp-editor' ), filemtime( $file ), true );
		wp_localize_script(
			'potw-li-convert',
			'potwConvert',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( self::NONCE ),
			)
		);
	}

	public static function ajax_convert() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$id = (int) ( $_POST['post'] ?? 0 );
		if ( POTW_LI_Importer::POST_TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( 'You are not allowed to edit this lesson.', 403 );
		}
		$raw  = json_decode( wp_unslash( $_POST['rows'] ?? '' ), true ); // phpcs:ignore
		$rows = array();
		foreach ( array( 'lecture', 'homework' ) as $source ) {
			foreach ( (array) ( $raw[ $source ] ?? array() ) as $r ) {
				$rows[ $source ][] = array(
					'name' => sanitize_text_field( $r['name'] ?? '' ),
					'year' => (int) ( $r['year'] ?? 0 ),
					'word' => (int) ( $r['word'] ?? 0 ),
				);
			}
		}
		$r = self::convert( $rows, sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['verse'] ?? '' ) ), $id );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( $r->get_error_message() );
		}
		wp_send_json_success( $r );
	}

	/* ------------------------------------------------------------------ */
	/* Fill every lesson without page content                              */
	/* ------------------------------------------------------------------ */

	/**
	 * admin-ajax.php?action=potw_li_fill_empty&nonce=… Lists what it would do.
	 * &ids=1,2 limits it, &show=1 returns the text, &apply=1 writes. Never touches a
	 * lesson that already has content.
	 */
	public static function ajax_fill_empty() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Not allowed', 403 );
		}
		@set_time_limit( 300 ); // phpcs:ignore
		$ids = array_filter( array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_REQUEST['ids'] ?? '' ) ) ) ) );
		if ( ! $ids ) {
			$ids = get_posts(
				array(
					'post_type'      => POTW_LI_Importer::POST_TYPE,
					'post_status'    => array( 'publish', 'draft', 'future', 'pending', 'private' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
		}
		$out = array();
		foreach ( $ids as $id ) {
			if ( POTW_LI_Importer::POST_TYPE !== get_post_type( $id ) || ! self::is_empty_body( (string) get_post_field( 'post_content', $id ) ) ) {
				continue;
			}
			$title = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
			$r     = self::convert( self::saved_rows( $id ), $title, (string) get_post_meta( $id, 'lesson_verse', true ), $id );
			$row   = array( 'id' => $id, 'title' => $title );
			if ( is_wp_error( $r ) ) {
				$out[] = $row + array( 'error' => $r->get_error_message() );
				continue;
			}
			$row += array(
				'source' => $r['source'],
				'report' => $r['report'],
				'words'  => str_word_count( wp_strip_all_tags( $r['content'] ) ),
			);
			if ( ! empty( $_REQUEST['show'] ) ) {
				$row['content'] = $r['content'];
			}
			if ( ! empty( $_REQUEST['apply'] ) ) {
				$res            = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $r['content'] ) ), true );
				$row['written'] = ! is_wp_error( $res );
			}
			$out[] = $row;
		}
		wp_send_json_success( $out );
	}
}
