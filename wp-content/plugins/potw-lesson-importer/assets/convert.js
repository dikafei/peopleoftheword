/* "Turn Word file into page content" on the lesson edit screen. */
( function ( $ ) {
	'use strict';

	function rows( field, name, year, word ) {
		return $( '.acf-field[data-name="' + field + '"]' ).first().find( '.acf-row' ).not( '.acf-clone' ).map( function () {
			var $r = $( this );
			var val = function ( n ) {
				return $r.find( '.acf-field[data-name="' + n + '"] input' ).first().val() || '';
			};
			return { name: val( name ), year: val( year ), word: val( word ) };
		} ).get();
	}

	$( document ).on( 'click', '#potw-li-convert-btn', function () {
		var $btn = $( this );
		var $msg = $( '#potw-li-convert-msg' );
		var editor = wp.data.select( 'core/editor' );
		var hasText = $( '<div>' ).html( editor.getEditedPostContent() ).text().trim() !== '' || /<(object|iframe|img|video)\b/.test( editor.getEditedPostContent() );

		// Two-step instead of a pop-up: the first click warns, the second one replaces.
		if ( hasText && ! $btn.data( 'sure' ) ) {
			$btn.data( 'sure', 1 ).text( 'Yes, replace the text' );
			$msg.text( 'This lesson already has text on the page. Click again to replace all of it with the Word file.' );
			return;
		}

		$btn.prop( 'disabled', true );
		$msg.text( 'Reading the Word file…' );
		$.post( potwConvert.ajax, {
			action: 'potw_li_convert',
			nonce: potwConvert.nonce,
			post: editor.getCurrentPostId(),
			title: editor.getEditedPostAttribute( 'title' ),
			verse: $( '.acf-field[data-name="lesson_verse"] input' ).first().val() || '',
			rows: JSON.stringify( {
				lecture: rows( 'lesson_file', 'lecturer_name', 'lesson_year', 'lesson_word' ),
				homework: rows( 'homework_file', 'homework_lecturer_name', 'homework_year', 'homework_word' )
			} )
		} ).done( function ( r ) {
			if ( ! r || ! r.success ) {
				$msg.text( ( r && r.data ) || 'That did not work. Please try again.' );
				return;
			}
			wp.data.dispatch( 'core/editor' ).resetEditorBlocks( wp.blocks.parse( r.data.content ) );
			$msg.text( 'Done. Check the text, then click Save or Publish to keep it. Undo (top left) takes it back.' );
		} ).fail( function ( x ) {
			$msg.text( ( x.responseJSON && x.responseJSON.data ) || 'That did not work. Refresh the page and try again.' );
		} ).always( function () {
			$btn.prop( 'disabled', false ).removeData( 'sure' ).text( 'Turn Word file into page content' );
		} );
	} );
}( jQuery ) );
