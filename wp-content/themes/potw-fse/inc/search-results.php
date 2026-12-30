<?php
/**
 * [potw_search_results]: site search (templates/search.html).
 *
 * WordPress' own search only looks for the letters anywhere in the text, newest
 * first. This one:
 * - understands Bible references: "John 3", "1 cor 13", "Acts 11:19", "Phillipians";
 * - searches titles, verses, lecturers, biographies, study names and memory verses
 *   as well as the text, on whole words, best match first;
 * - lists a lesson once, although the old site had many of them twice.
 *
 * @package potw-fse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const POTW_SEARCH_INDEX = 'potw_search_index_v1';

/** Book => other ways people type it. */
function potw_search_books() {
	return array(
		'Genesis' => 'gen', 'Exodus' => 'exod ex', 'Leviticus' => 'lev', 'Numbers' => 'num', 'Deuteronomy' => 'deut', 'Joshua' => 'josh',
		'Judges' => 'judg', 'Ruth' => '', '1 Samuel' => 'sam', '2 Samuel' => 'sam', '1 Kings' => 'kgs king', '2 Kings' => 'kgs king',
		'1 Chronicles' => 'chron chr', '2 Chronicles' => 'chron chr', 'Ezra' => '', 'Nehemiah' => 'neh', 'Esther' => 'esth', 'Job' => '',
		'Psalms' => 'psalm ps psa', 'Proverbs' => 'proverb prov', 'Ecclesiastes' => 'eccl', 'Song of Solomon' => 'song', 'Isaiah' => 'isa',
		'Jeremiah' => 'jer', 'Lamentations' => 'lam', 'Ezekiel' => 'ezek', 'Daniel' => 'dan', 'Hosea' => 'hos', 'Joel' => '', 'Amos' => '',
		'Obadiah' => 'obad', 'Jonah' => '', 'Micah' => 'mic', 'Nahum' => 'nah', 'Habakkuk' => 'hab', 'Zephaniah' => 'zeph', 'Haggai' => 'hag',
		'Zechariah' => 'zech', 'Malachi' => 'mal', 'Matthew' => 'matt mt', 'Mark' => 'mk', 'Luke' => 'lk', 'John' => 'jn', 'Acts' => 'act',
		'Romans' => 'rom', '1 Corinthians' => 'cor', '2 Corinthians' => 'cor', 'Galatians' => 'gal', 'Ephesians' => 'eph', 'Philippians' => 'phil',
		'Colossians' => 'col', '1 Thessalonians' => 'thess', '2 Thessalonians' => 'thess', '1 Timothy' => 'tim', '2 Timothy' => 'tim',
		'Titus' => '', 'Philemon' => 'phlm', 'Hebrews' => 'heb', 'James' => 'jas', '1 Peter' => 'pet', '2 Peter' => 'pet', '1 John' => 'jn',
		'2 John' => 'jn', '3 John' => 'jn', 'Jude' => '', 'Revelation' => 'rev revelations',
	);
}

/** Lower case, plain dashes and quotes, single spaces. */
function potw_search_norm( $s ) {
	$s = html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' );
	$s = str_replace( array( '–', '—', '’', '‘', '“', '”', "\xC2\xA0" ), array( '-', '-', "'", "'", '"', '"', ' ' ), $s );
	return trim( preg_replace( '/\s+/u', ' ', mb_strtolower( $s ) ) );
}

/** Match a typed book name (number prefix split off). Exact and short forms first, then small typos. */
function potw_search_book( $number, $name, $fuzzy = true ) {
	$best  = '';
	$score = 3;
	foreach ( potw_search_books() as $book => $short ) {
		$has_no = preg_match( '/^([123]) (.+)$/', $book, $m );
		$plain  = strtolower( $has_no ? $m[2] : $book );
		if ( (string) $number !== ( $has_no ? $m[1] : '' ) ) {
			continue;
		}
		if ( $name === $plain || in_array( $name, array_filter( explode( ' ', $short ) ), true ) ) {
			return $book;
		}
		$d = levenshtein( $name, $plain );
		if ( $fuzzy && strlen( $name ) >= 5 && $name[0] === $plain[0] && $d < $score && $d <= ( strlen( $plain ) >= 8 ? 2 : 1 ) ) {
			$best  = $book;
			$score = $d;
		}
	}
	return $best;
}

/** "john 3:16" → [ book, chapter, verse ]; chapter / verse 0 when not given. Null when it is not a reference. */
function potw_search_reference( $q ) {
	$q = preg_replace( array( '/^(first|1st|i) (?=[a-z])/', '/^(second|2nd|ii) (?=[a-z])/', '/^(third|3rd|iii) (?=[a-z])/' ), array( '1 ', '2 ', '3 ' ), $q );
	if ( ! preg_match( '/^(?:([123]) ?)?([a-z][a-z ]*?)\.?(?: ?(\d{1,3})(?: ?[:.] ?(\d{1,3}))?(?: ?- ?[\d:]+)?)?$/', $q, $m ) ) {
		return null;
	}
	$book = potw_search_book( $m[1] ?? '', $m[2], true );
	return $book ? array( $book, (int) ( $m[3] ?? 0 ), (int) ( $m[4] ?? 0 ) ) : null;
}

/** Passages a lesson covers, from its title or verse: [ book, c1, v1, c2, v2 ][]. */
function potw_search_passages( $text ) {
	$names = array_keys( potw_search_books() );
	usort( $names, fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
	$names[] = 'Psalm';
	$out     = array();
	$text    = potw_search_norm( $text );
	$text    = preg_replace( '/\b2 (?:&|and) 3 john\b/', '2 john; 3 john', $text );
	$re      = '/(?<![\w])(' . strtolower( implode( '|', array_map( fn( $n ) => preg_quote( $n, '/' ), $names ) ) ) . ')\b((?:[\s,;&]*(?:and )?\d+(?::\d+)?(?:\s*-\s*\d+(?::\d+)?)?(?!\s*[a-z]))*)/';
	preg_match_all( $re, $text, $all, PREG_SET_ORDER );
	foreach ( $all as $m ) {
		$book = 'psalm' === $m[1] ? 'Psalms' : ucwords( $m[1] );
		$book = 'Song Of Solomon' === $book ? 'Song of Solomon' : $book;
		if ( ! preg_match_all( '/(\d+)(?::(\d+))?(?:\s*-\s*(\d+)(?::(\d+))?)?/', $m[2], $rs, PREG_SET_ORDER ) ) {
			$out[] = array( $book, 0, 0, 999, 999 );
			continue;
		}
		foreach ( $rs as $r ) {
			$c1 = (int) $r[1];
			$v1 = (int) ( $r[2] ?? 0 );
			$x  = (int) ( $r[3] ?? 0 );
			$y  = (int) ( $r[4] ?? 0 );
			if ( ! $x ) {
				$out[] = array( $book, $c1, $v1, $c1, $v1 ? $v1 : 999 );
			} elseif ( $y ) {
				$out[] = array( $book, $c1, $v1, $x, $y );
			} else {
				$out[] = $v1 ? array( $book, $c1, $v1, $c1, $x ) : array( $book, $c1, 0, $x, 999 ); // 3:1-15, or chapters 3-5.
			}
		}
	}
	return $out;
}

/** Everything about each page and lesson except its text. Cached until something is saved. */
function potw_search_index() {
	$index = get_transient( POTW_SEARCH_INDEX );
	if ( is_array( $index ) ) {
		return $index;
	}
	global $wpdb;
	$posts = $wpdb->get_results( "SELECT ID, post_title, post_type, post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN ('lesson','page','post') AND post_content NOT LIKE '%[potw_guide %'" ); // phpcs:ignore
	$meta  = array();
	foreach ( $wpdb->get_results( "SELECT m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'lesson' AND p.post_status = 'publish' WHERE m.meta_value <> '' AND m.meta_key REGEXP '^(lesson_verse|memory_verse|lesson_start_date|(lesson_file|homework_file|lesson_bios)_[0-9]+_(lecturer_name|homework_lecturer_name|bio_name))$'" ) as $r ) { // phpcs:ignore
		$meta[ $r->post_id ][ $r->meta_key ] = $r->meta_value;
	}
	_prime_post_caches( wp_list_pluck( $posts, 'ID' ), true, false );

	$years = array();
	foreach ( potw_sessions() as $year => $s ) {
		$years[ $s['term_id'] ] = array( $year, $s['name'], $s['book_name'] );
	}
	$index = array();
	foreach ( $posts as $p ) {
		$id = (int) $p->ID;
		if ( 'page' === $p->post_type && ( in_array( $p->post_name, array( 'donate-charitable-demo' ), true ) || (int) get_option( 'page_on_front' ) === $id ) ) {
			continue;
		}
		$m       = $meta[ $id ] ?? array();
		$people  = array();
		$bios    = array();
		foreach ( $m as $k => $v ) {
			if ( str_ends_with( $k, 'bio_name' ) ) {
				$bios[] = $v;
			} elseif ( str_ends_with( $k, 'lecturer_name' ) ) {
				$people[] = trim( $v );
			}
		}
		$books   = 'lesson' === $p->post_type ? wp_get_post_terms( $id, 'category', array( 'fields' => 'names' ) ) : array();
		$terms   = 'lesson' === $p->post_type ? wp_get_post_terms( $id, POTW_SESSION_TAX, array( 'fields' => 'ids' ) ) : array();
		$session = $terms && ! is_wp_error( $terms ) ? ( $years[ $terms[0] ] ?? null ) : null;
		$verse   = (string) ( $m['lesson_verse'] ?? '' );
		$index[ $id ] = array(
			'title'    => html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ),
			'type'     => $p->post_type,
			'key'      => 'lesson' === $p->post_type ? potw_sort_title( $id ) : 'p' . $id,
			'passages' => 'lesson' === $p->post_type ? array_merge( potw_search_passages( $p->post_title ), potw_search_passages( $verse ) ) : array(),
			'people'   => array_values( array_unique( array_filter( $people ) ) ),
			'bios'     => $bios,
			'book'     => implode( ', ', array_diff( is_wp_error( $books ) ? array() : $books, array( 'Uncategorized' ) ) ),
			'year'     => $session ? $session[0] : 0,
			'study'    => $session ? $session[1] . ' ' . $session[2] : '',
			'memory'   => wp_strip_all_tags( $m['memory_verse'] ?? '' ),
			'start'    => (string) ( $m['lesson_start_date'] ?? '' ),
		);
	}
	set_transient( POTW_SEARCH_INDEX, $index, DAY_IN_SECONDS );
	return $index;
}
foreach ( array( 'save_post', 'deleted_post', 'trashed_post' ) as $potw_hook ) {
	add_action( $potw_hook, fn() => delete_transient( POTW_SEARCH_INDEX ) );
}
add_action( 'acf/save_post', fn() => delete_transient( POTW_SEARCH_INDEX ), 40 );

/** Whole-word pattern; also finds simple endings (prayer / prayers, heal / healing). */
function potw_search_word_re( $w ) {
	$stem = strlen( $w ) > 4 ? preg_replace( '/(ies|es|s)$/', '', $w ) : $w;
	$stem = strlen( $stem ) < 3 ? $w : $stem;
	return '(?<![\p{L}\p{N}])' . preg_quote( $stem, '/' ) . ( ctype_digit( $w ) ? '(?![\p{N}])' : '(?:\'?s|es|ies|y|ed|ing|er|ers|ness)?(?![\p{L}\p{N}])' );
}

/** @return array [ id => [ score, snippet pattern ] ], best first. */
function potw_search_run( $term ) {
	global $wpdb;
	$q     = trim( potw_search_norm( $term ), " \"'?!.," );
	$index = potw_search_index();
	$ref   = potw_search_reference( $q );
	$stop  = array( 'the', 'a', 'an', 'of', 'and', 'or', 'in', 'on', 'to', 'for', 'is', 'are', 'was', 'by', 'with', 'what', 'who', 'how', 'does', 'do', 'about' );
	$words = array_values( array_unique( preg_split( '/[^\p{L}\p{N}\']+/u', $q, -1, PREG_SPLIT_NO_EMPTY ) ) );
	$keep  = array_values( array_diff( $words, $stop ) );
	$words = $keep ? $keep : $words;
	if ( ! $words ) {
		return array();
	}
	$words  = array_slice( $words, 0, 8 );
	$res    = array_map( fn( $w ) => '/' . potw_search_word_re( $w ) . '/iu', $words );
	$scores = array();
	$marks  = array();

	$chapter_text = '';
	if ( $ref && $ref[1] ) {
		// In the text, only the reference itself counts, not "John" here and "3" there.
		$plain        = strtolower( $ref[0] );
		$plain        = 'psalms' === $plain ? 'psalms?' : preg_quote( $plain, '/' );
		$no           = preg_match( '/^\d/', $ref[0] ) ? '' : '(?<!\d )'; // "John 3" is not "1 John 3".
		$chapter_text = '(?<![\p{L}\p{N}])' . $no . $plain . '\s+' . $ref[1] . ( $ref[2] ? '\s*:\s*' . $ref[2] : '' ) . '(?!\d)';
	}

	foreach ( $index as $id => $d ) {
		$s = 0;
		if ( $ref ) {
			foreach ( $d['passages'] as $p ) {
				if ( $p[0] !== $ref[0] ) {
					continue;
				}
				$s     = max( $s, $ref[1] ? 0 : 600 );
				$in_ch = $ref[1] && $p[1] && $ref[1] >= $p[1] && $ref[1] <= $p[3];
				if ( $in_ch ) {
					$at = $ref[1] * 1000 + $ref[2];
					$ok = ! $ref[2] || ( $at >= $p[1] * 1000 + $p[2] && $at <= $p[3] * 1000 + $p[4] );
					$s  = max( $s, $ok ? 1000 : 0 );
				}
			}
		}
		if ( ! ( $ref && $ref[1] ) ) {
			$title = potw_search_norm( $d['title'] );
			if ( $title === $q ) {
				$s += 1200;
			} elseif ( count( $words ) > 1 && str_contains( $title, $q ) ) {
				$s += 400;
			}
			$fields = array(
				array( $title, 150 ),
				array( implode( ' | ', $d['people'] ), 120 ),
				array( implode( ' | ', $d['bios'] ), 130 ),
				array( $d['book'], 60 ),
				array( $d['study'], 50 ),
				array( $d['memory'], 60 ),
			);
			$found = 0;
			$sum   = 0;
			foreach ( $res as $re ) {
				$best = 0;
				foreach ( $fields as $f ) {
					if ( $f[1] > $best && preg_match( $re, $f[0] ) ) {
						$best = $f[1];
					}
				}
				$found += $best ? 1 : 0;
				$sum   += $best;
			}
			if ( count( $res ) === $found ) {
				$s += 200 + $sum;
			}
		}
		if ( $s ) {
			$scores[ $id ] = $s;
		}
	}

	// The text itself. LIKE narrows it down, whole words are checked here.
	$like   = $chapter_text ? array( strtolower( preg_replace( '/^\d /', '', 'Psalms' === $ref[0] ? 'psalm' : $ref[0] ) ), (string) $ref[1] ) : array_map( fn( $w ) => strlen( $w ) > 4 ? preg_replace( '/(ies|es|s)$/', '', $w ) : $w, $words );
	$where  = implode( ' AND ', array_fill( 0, count( $like ), 'post_content LIKE %s' ) );
	$params = array_map( fn( $w ) => '%' . $wpdb->esc_like( $w ) . '%', $like );
	$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('lesson','page','post') AND {$where}", $params ) ); // phpcs:ignore
	$phrase = count( $words ) > 1 && ! $chapter_text ? '/(?<![\p{L}\p{N}])' . str_replace( '\ ', '\s+', preg_quote( $q, '/' ) ) . '(?![\p{L}\p{N}])/iu' : '';
	foreach ( $rows as $row ) {
		$id = (int) $row->ID;
		if ( ! isset( $index[ $id ] ) ) {
			continue;
		}
		$text = potw_search_text( $row->post_content );
		if ( $chapter_text ) {
			$n = preg_match_all( '/' . $chapter_text . '/iu', $text );
			if ( $n ) {
				$scores[ $id ] = ( $scores[ $id ] ?? 0 ) + 20 + min( 60, 12 * $n );
				$marks[ $id ]  = '/' . $chapter_text . '/iu';
			}
			continue;
		}
		$sum = 0;
		foreach ( $res as $re ) {
			$n = preg_match_all( $re, $text );
			if ( ! $n ) {
				continue 2;
			}
			$sum += log( 1 + $n );
		}
		$s = 15 * $sum / count( $res ) * 2 / max( 1, log10( max( 10, strlen( $text ) / 1000 ) ) );
		if ( $phrase && ( $n = preg_match_all( $phrase, $text ) ) ) {
			$s           += 90 + min( 60, 15 * $n );
			$marks[ $id ] = $phrase;
		}
		$scores[ $id ] = ( $scores[ $id ] ?? 0 ) + $s;
		$marks[ $id ]  = $marks[ $id ] ?? $res[0];
	}

	// One entry per lesson: the study-year version rather than the old Archive copy.
	$by_key = array();
	foreach ( $scores as $id => $s ) {
		$k = $index[ $id ]['key'];
		if ( ! isset( $by_key[ $k ] ) || $index[ $id ]['year'] > $index[ $by_key[ $k ] ]['year'] ) {
			$scores[ $id ] = max( $s, isset( $by_key[ $k ] ) ? $scores[ $by_key[ $k ] ] : 0 );
			$by_key[ $k ]  = $id;
		} else {
			$scores[ $by_key[ $k ] ] = max( $scores[ $by_key[ $k ] ], $s );
		}
	}
	$ids = array_values( $by_key );
	usort(
		$ids,
		function ( $a, $b ) use ( $scores, $index, $ref ) {
			if ( $ref && $scores[ $a ] >= 600 && $scores[ $b ] >= 600 ) {
				return strnatcasecmp( $index[ $a ]['key'], $index[ $b ]['key'] ); // the book, or passage, in order.
			}
			$c = $scores[ $b ] <=> $scores[ $a ];
			return $c ? $c : strcmp( $index[ $b ]['start'], $index[ $a ]['start'] );
		}
	);
	$out = array();
	foreach ( $ids as $id ) {
		$out[ $id ] = array( $scores[ $id ], $marks[ $id ] ?? '' );
	}
	return $out;
}

/** Page text without markup. */
function potw_search_text( $content ) {
	$content = preg_replace( array( '/<!--.*?-->/s', '#<(style|script)\b.*?</\1>#si', '/<p class="potw-lecture-meta">.*?<\/p>/s', '#</(p|h\d|li|blockquote|div)>#i' ), array( ' ', ' ', ' ', ' $0' ), $content );
	return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_shortcodes( wp_strip_all_tags( $content ) ), ENT_QUOTES, 'UTF-8' ) ) );
}

/** About 30 words around the first match, with the match marked. */
function potw_search_snippet( $text, $re ) {
	if ( $re && preg_match( $re, $text, $m, PREG_OFFSET_CAPTURE ) ) {
		$before = preg_split( '/\s+/u', substr( $text, 0, $m[0][1] ), -1, PREG_SPLIT_NO_EMPTY );
		$after  = preg_split( '/\s+/u', substr( $text, $m[0][1] ), -1, PREG_SPLIT_NO_EMPTY );
		$cut    = implode( ' ', array_slice( $before, -12 ) ) . ' ' . implode( ' ', array_slice( $after, 0, 24 ) );
		$html   = preg_replace( $re, "\x01$0\x02", trim( $cut ) );
		$html   = str_replace( array( "\x01", "\x02" ), array( '<mark>', '</mark>' ), esc_html( $html ) );
		return ( count( $before ) > 12 ? '… ' : '' ) . $html . ( count( $after ) > 24 ? ' …' : '' );
	}
	return esc_html( wp_trim_words( $text, 30, ' …' ) );
}

add_shortcode(
	'potw_search_results',
	function () {
		$term = trim( (string) get_search_query( false ) );
		if ( '' === $term ) {
			return '';
		}
		$found = potw_search_run( $term );
		if ( ! $found ) {
			return '<p>' . sprintf( 'No results found for “%s.” Try fewer words, a Bible passage such as “John 3”, or browse the <a href="%s">Archive</a>.', esc_html( $term ), esc_url( home_url( '/archive/' ) ) ) . '</p>';
		}
		$index = potw_search_index();
		$per   = 15;
		$pages = (int) ceil( count( $found ) / $per );
		$page  = min( $pages, max( 1, (int) ( $_GET['results'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$ref   = potw_search_reference( trim( potw_search_norm( $term ), " \"'?!.," ) );

		$html = '<p class="potw-search-results__count">' . esc_html( sprintf( _n( '%d result', '%d results', count( $found ), 'potw-fse' ), count( $found ) ) );
		if ( $ref && ! str_contains( potw_search_norm( $term ), strtolower( $ref[0] ) ) ) {
			$html .= ' ' . esc_html( 'for ' . $ref[0] . ( $ref[1] ? ' ' . $ref[1] . ( $ref[2] ? ':' . $ref[2] : '' ) : '' ) );
		}
		$html .= '</p><div class="potw-search-results">';
		foreach ( array_slice( $found, ( $page - 1 ) * $per, $per, true ) as $id => $hit ) {
			$d    = $index[ $id ];
			$meta = array( 'lesson' === $d['type'] ? '' : ( 'page' === $d['type'] ? 'Page' : 'News' ), $d['book'] );
			if ( $d['year'] ) {
				$meta[] = potw_session_label( $d['year'] );
			}
			$meta[] = implode( ', ', array_slice( array_filter( $d['people'], fn( $n ) => mb_strlen( $n ) < 40 ), 0, 3 ) );
			$html  .= '<div class="potw-search-results__item"><h2 class="potw-search-results__title"><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( $d['title'] ) . '</a></h2>';
			$html  .= '<p class="potw-search-results__meta">' . esc_html( implode( ' · ', array_filter( $meta ) ) ) . '</p>';
			$html  .= '<p class="potw-search-results__excerpt">' . potw_search_snippet( potw_search_text( get_post_field( 'post_content', $id ) ), $hit[1] ) . '</p></div>';
		}
		$html .= '</div>';
		if ( $pages > 1 ) {
			$html .= '<nav class="potw-search-results__pagination" aria-label="Search results pages">' . paginate_links(
				array(
					'base'      => add_query_arg( array( 's' => rawurlencode( $term ), 'results' => '%#%' ), home_url( '/' ) ),
					'format'    => '',
					'total'     => $pages,
					'current'   => $page,
					'prev_text' => '« Previous',
					'next_text' => 'Next »',
				)
			) . '</nav>';
		}
		return $html;
	}
);
