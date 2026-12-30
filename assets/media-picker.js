jQuery( function ( $ ) {
	var frames = {};
	$( document ).on( 'click', '.aspeedy-pick', function ( e ) {
		e.preventDefault();
		var $b = $( this ), key = $b.data( 'target' );
		if ( ! frames[ key ] ) {
			frames[ key ] = wp.media( { library: { type: 'image' }, multiple: false } );
			frames[ key ].on( 'select', function () {
				var a = frames[ key ].state().get( 'selection' ).first().toJSON();
				$( key ).val( a.id );
				var url = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
				$( $b.data( 'preview' ) ).empty().append( $( '<img>' ).attr( 'src', url ).css( 'max-width', '300px' ) );
			} );
		}
		frames[ key ].open();
	} );
	$( document ).on( 'click', '.aspeedy-pick-clear', function ( e ) {
		e.preventDefault();
		$( $( this ).data( 'target' ) ).val( 0 );
		$( $( this ).data( 'preview' ) ).empty();
	} );
} );
