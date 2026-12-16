<?php
/**
 * [potw_search_results]: site-wide keyword search results (lessons, pages,
 * posts). Board feedback (2026-12). Used on templates/search.html instead of
 * a core Query Loop block, since a Query Loop set to "inherit" the main
 * query does not reliably pick up a custom postType list together with the
 * URL's search term across WP versions -- a plain WP_Query here is simple
 * and predictable.
 *
 * @package potw-fse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode(
	'potw_search_results',
	function () {
		$term = get_search_query( false );
		if ( '' === trim( (string) $term ) ) {
			return '';
		}

		$paged = max( 1, (int) get_query_var( 'paged' ) ?: (int) get_query_var( 'page' ) );
		$query = new WP_Query(
			array(
				's'              => $term,
				'post_type'      => array( 'lesson', 'page', 'post' ),
				'posts_per_page' => 10,
				'paged'          => $paged,
				'post_status'    => 'publish',
			)
		);

		ob_start();

		if ( $query->have_posts() ) {
			echo '<div class="potw-search-results">';
			while ( $query->have_posts() ) {
				$query->the_post();
				?>
				<div class="potw-search-results__item">
					<h2 class="potw-search-results__title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
					<p class="potw-search-results__excerpt"><?php echo esc_html( wp_trim_words( get_the_excerpt(), 30 ) ); ?></p>
				</div>
				<?php
			}
			echo '</div>';

			$links = paginate_links(
				array(
					'total'     => $query->max_num_pages,
					'current'   => $paged,
					'prev_text' => '« Previous',
					'next_text' => 'Next »',
				)
			);
			if ( $links ) {
				echo '<nav class="potw-search-results__pagination">' . wp_kses_post( $links ) . '</nav>';
			}
		} else {
			?>
			<p>No results found for “<?php echo esc_html( $term ); ?>.” Try a different word, or browse the <a href="<?php echo esc_url( home_url( '/archive/' ) ); ?>">Archive</a>.</p>
			<?php
		}

		wp_reset_postdata();
		return ob_get_clean();
	}
);
