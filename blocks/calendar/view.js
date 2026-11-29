( function ( C ) {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '[data-swimlog-calendar="1"]' ).forEach( C.init );
	} );
} )( window.SwimLogCalendar = window.SwimLogCalendar || {} );
