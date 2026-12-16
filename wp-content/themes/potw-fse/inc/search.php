<?php
/**
 * Site-wide keyword search icon in the header (Board feedback, 2026-12).
 *
 * Adds a small magnifying-glass button right after the main menu in both
 * headers (same nav IDs the language switcher hooks onto: 370 "Menu
 * Default" and 47 "Menu Homepage"). Clicking it reveals a plain GET search
 * form that posts to the theme's own /?s= results page
 * (templates/search.html) -- no JS framework, just show/hide.
 *
 * @package potw-fse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Markup for the search toggle + form, injected after the main menu. */
function potw_site_search_markup() {
	ob_start();
	?>
	<div class="potw-search">
		<button type="button" class="potw-search__toggle" aria-expanded="false" aria-controls="potw-search-form" aria-label="Search the site">
			<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
				<circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2"/>
				<line x1="16.65" y1="16.65" x2="21" y2="21" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
			</svg>
		</button>
		<form id="potw-search-form" class="potw-search__form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<label class="screen-reader-text" for="potw-search-input">Search the site</label>
			<input id="potw-search-input" class="potw-search__input" type="search" name="s" placeholder="Search the site…" autocomplete="off" />
			<button type="submit" class="potw-search__submit" aria-label="Search">Go</button>
		</form>
	</div>
	<?php
	return ob_get_clean();
}

add_filter(
	'render_block_core/navigation',
	function ( $html, $block ) {
		$ref = (int) ( $block['attrs']['ref'] ?? 0 );
		if ( in_array( $ref, array( 370, 47 ), true ) ) {
			$html .= potw_site_search_markup();
		}
		return $html;
	},
	10,
	2
);

/** Toggle the dropdown open/closed; close on outside click or Escape. */
function potw_site_search_script() {
	?>
	<script>
	( function () {
		document.addEventListener( 'click', function ( e ) {
			var toggle = e.target.closest( '.potw-search__toggle' );
			if ( toggle ) {
				var wrap = toggle.closest( '.potw-search' );
				var open = wrap.classList.toggle( 'is-open' );
				toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				if ( open ) {
					var input = wrap.querySelector( '.potw-search__input' );
					if ( input ) {
						window.setTimeout( function () { input.focus(); }, 0 );
					}
				}
				return;
			}
			document.querySelectorAll( '.potw-search.is-open' ).forEach( function ( wrap ) {
				if ( ! wrap.contains( e.target ) ) {
					wrap.classList.remove( 'is-open' );
					var btn = wrap.querySelector( '.potw-search__toggle' );
					if ( btn ) {
						btn.setAttribute( 'aria-expanded', 'false' );
					}
				}
			} );
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				document.querySelectorAll( '.potw-search.is-open' ).forEach( function ( wrap ) {
					wrap.classList.remove( 'is-open' );
					var btn = wrap.querySelector( '.potw-search__toggle' );
					if ( btn ) {
						btn.setAttribute( 'aria-expanded', 'false' );
					}
				} );
			}
		} );
	} )();
	</script>
	<?php
}
add_action( 'wp_footer', 'potw_site_search_script' );
