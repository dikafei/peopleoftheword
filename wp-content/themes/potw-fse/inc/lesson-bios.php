<?php
/**
 * Biographies with each lesson.
 *
 * - "Biographies" field on lessons (name + Word / PDF), editable in the lesson editor.
 * - Shown in the right-hand download column under Homework.
 * - Filled automatically from the old site: files named bio-… attached to the lesson,
 *   or to the older post with the same title that carries this year's homework.
 *
 * Admin tool: admin-ajax.php?action=potw_fill_bios&apply=0|1 (wp_rest nonce to apply).
 *
 * @package potw-fse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const POTW_BIOS_FIELD = 'field_potw_lesson_bios';

add_action(
	'acf/init',
	function () {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		acf_add_local_field_group(
			array(
				'key'        => 'group_potw_lesson_bios',
				'title'      => 'Biographies',
				'fields'     => array(
					array(
						'key'          => POTW_BIOS_FIELD,
						'label'        => 'Biographies',
						'name'         => 'lesson_bios',
						'type'         => 'repeater',
						'instructions' => 'Biographies handed out with this lesson. Add a name and the Word and/or PDF file.',
						'layout'       => 'table',
						'button_label' => 'Add biography',
						'sub_fields'   => array(
							array(
								'key'   => 'field_potw_bio_name',
								'label' => 'Name',
								'name'  => 'bio_name',
								'type'  => 'text',
							),
							array(
								'key'           => 'field_potw_bio_word',
								'label'         => 'Word',
								'name'          => 'bio_word',
								'type'          => 'file',
								'return_format' => 'url',
							),
							array(
								'key'           => 'field_potw_bio_pdf',
								'label'         => 'PDF',
								'name'          => 'bio_pdf',
								'type'          => 'file',
								'return_format' => 'url',
							),
						),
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
				'menu_order' => 30,
				'position'   => 'normal',
			)
		);
	}
);

/** "bio-martin-luther-1483-1546" → "Martin Luther (1483–1546)". */
function potw_bio_name_from_file( $file ) {
	$base  = preg_replace( '/\.[a-z0-9]+$/i', '', basename( $file ) );
	$base  = preg_replace( '/^bio[-_ ]*/i', '', $base );
	$base  = preg_replace( '/-\d$/', '', $base ); // WordPress "-1" duplicates.
	$years = array();
	if ( preg_match_all( '/(?:^|-)(\d{3,4})(?=-|$)/', $base, $m ) ) {
		$years = $m[1];
		$base  = preg_replace( '/(?:^|-)\d{3,4}(?=-|$)/', '', $base );
	}
	$name  = ucwords( strtolower( trim( str_replace( array( '-', '_' ), ' ', $base ) ) ) );
	$circa = '';
	if ( $years && preg_match( '/\s+C$/', $name ) ) { // "helena-c-250-335": c. = circa.
		$name  = preg_replace( '/\s+C$/', '', $name );
		$circa = 'c. ';
	}
	return $years ? $name . ' (' . $circa . implode( '–', $years ) . ')' : $name;
}

/** Bio files (attachments named bio-…) on a lesson and on same-title lessons sharing its year. */
function potw_find_bios( $post_id ) {
	$parents = array( (int) $post_id );
	if ( function_exists( 'potw_title_key' ) && function_exists( 'potw_lecture_years' ) && function_exists( 'potw_homework_rows' ) ) {
		$years = array_merge( potw_lecture_years( $post_id ), wp_list_pluck( potw_homework_rows( $post_id ), 'homework_year' ) );
		$key   = potw_title_key( $post_id );
		$cand  = get_posts(
			array(
				'post_type'      => 'lesson',
				'post_status'    => array( 'publish', 'private', 'draft', 'future' ),
				'posts_per_page' => 20,
				'post__not_in'   => array( $post_id ),
				's'              => get_the_title( $post_id ),
				'search_columns' => array( 'post_title' ),
				'fields'         => 'ids',
			)
		);
		foreach ( $cand as $cid ) {
			if ( potw_title_key( $cid ) !== $key ) {
				continue;
			}
			$theirs = array_merge( potw_lecture_years( $cid ), wp_list_pluck( potw_homework_rows( $cid ), 'homework_year' ) );
			if ( array_intersect( array_map( 'intval', $years ), array_map( 'intval', $theirs ) ) ) {
				$parents[] = (int) $cid;
			}
		}
	}
	$files = get_posts(
		array(
			'post_type'       => 'attachment',
			'post_status'     => 'inherit',
			'posts_per_page'  => 50,
			'post_parent__in' => $parents,
			'orderby'         => 'ID',
			'order'           => 'ASC',
		)
	);
	$bios = array();
	foreach ( $files as $f ) {
		$path = (string) get_attached_file( $f->ID );
		$file = basename( $path );
		if ( ! preg_match( '/^bio[-_ ]/i', $file ) ) {
			continue;
		}
		$key = strtolower( preg_replace( '/(-\d)?\.[a-z0-9]+$/i', '', $file ) );
		$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		if ( ! isset( $bios[ $key ] ) ) {
			$bios[ $key ] = array(
				'bio_name' => potw_bio_name_from_file( $file ),
				'bio_word' => 0,
				'bio_pdf'  => 0,
			);
		}
		if ( 'pdf' === $ext && ! $bios[ $key ]['bio_pdf'] ) {
			$bios[ $key ]['bio_pdf'] = $f->ID;
		} elseif ( in_array( $ext, array( 'doc', 'docx' ), true ) && ! $bios[ $key ]['bio_word'] ) {
			$bios[ $key ]['bio_word'] = $f->ID;
		}
	}
	return array_values( $bios );
}

/** Fill the Biographies field when it is empty. Returns rows added. */
function potw_fill_bios( $post_id ) {
	if ( ! function_exists( 'update_field' ) || (int) get_post_meta( $post_id, 'lesson_bios', true ) > 0 ) {
		return 0;
	}
	$rows = potw_find_bios( $post_id );
	if ( $rows ) {
		update_field( POTW_BIOS_FIELD, $rows, $post_id );
	}
	return count( $rows );
}
add_action( 'potw_fill_homework_one', 'potw_fill_bios', 20 );

/** Right-hand column: Biographies under Homework. */
add_filter(
	'do_shortcode_tag',
	function ( $output, $tag ) {
		if ( 'homework_repeater' !== $tag || ! function_exists( 'have_rows' ) || ! have_rows( 'lesson_bios' ) ) {
			return $output;
		}
		$html = '<div class="lesson-repeater-wrap potw-bios"><h2 class="lesson-repeater-title">' . esc_html__( 'Biographies', 'potw-fse' ) . '</h2><div class="lesson-repeater-box">';
		$i    = 0;
		while ( have_rows( 'lesson_bios' ) ) {
			the_row();
			$name = (string) get_sub_field( 'bio_name' );
			$word = (string) get_sub_field( 'bio_word' );
			$pdf  = (string) get_sub_field( 'bio_pdf' );
			if ( ! $word && ! $pdf ) {
				continue;
			}
			$html .= ( $i++ ? '<hr class="lesson-repeater-divider">' : '' ) . '<div class="lesson-repeater-item"><div class="lesson-repeater-header"><span class="lesson-repeater-name">' . esc_html( $name ) . '</span></div><div class="lesson-repeater-buttons">';
			if ( $pdf ) {
				$html .= '<a href="' . esc_url( $pdf ) . '" class="lesson-repeater-btn" target="_blank">PDF</a>';
			}
			if ( $word ) {
				$html .= '<a href="' . esc_url( $word ) . '" class="lesson-repeater-btn" target="_blank">Word</a>';
			}
			$html .= '</div></div>';
		}
		$html .= '</div></div>';
		return $i ? $output . $html : $output;
	},
	10,
	2
);

add_action(
	'wp_ajax_potw_fill_bios',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Not allowed', 403 );
		}
		$apply = ! empty( $_REQUEST['apply'] ); // phpcs:ignore
		if ( $apply && ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'wp_rest' ) ) {
			wp_send_json_error( 'Bad nonce', 403 );
		}
		@set_time_limit( 300 ); // phpcs:ignore
		$only = (int) ( $_REQUEST['post'] ?? 0 ); // phpcs:ignore
		$ids  = $only ? array( $only ) : get_posts(
			array(
				'post_type'      => 'lesson',
				'post_status'    => array( 'publish', 'private', 'draft', 'future' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$out  = array();
		foreach ( $ids as $id ) {
			if ( (int) get_post_meta( $id, 'lesson_bios', true ) > 0 ) {
				continue;
			}
			$rows = potw_find_bios( $id );
			if ( ! $rows ) {
				continue;
			}
			if ( $apply ) {
				update_field( POTW_BIOS_FIELD, $rows, $id );
			}
			$out[] = array(
				'id'    => $id,
				'title' => get_the_title( $id ),
				'bios'  => wp_list_pluck( $rows, 'bio_name' ),
			);
		}
		wp_send_json_success(
			array(
				'applied' => $apply,
				'count'   => count( $out ),
				'lessons' => $out,
			)
		);
	}
);
