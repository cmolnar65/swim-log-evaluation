( function ( C ) {
	'use strict';

	var isLand = C.isLand, workoutLabel = C.workoutLabel, unitPreferences = C.unitPreferences, numberText = C.numberText, distanceText = C.distanceText, landDistanceText = C.landDistanceText, healthValue = C.healthValue, healthGroups = C.healthGroups, healthSummary = C.healthSummary, applyDayOverflow = C.applyDayOverflow, healthURL = C.healthURL, fetchHealth = C.fetchHealth, renderHealthDay = C.renderHealthDay, loadHealthDay = C.loadHealthDay, paintHealth = C.paintHealth, loadHealthRange = C.loadHealthRange, pad = C.pad, dateKey = C.dateKey, monthName = C.monthName, firstDayNumber = C.firstDayNumber, labelsFor = C.labelsFor, duration = C.duration, item = C.item, goalItem = C.goalItem, planDateButton = C.planDateButton, agendaItemsByDate = C.agendaItemsByDate, dayButton = C.dayButton, closeDayView = C.closeDayView, renderDayContents = C.renderDayContents, loadDayContents = C.loadDayContents, showDayView = C.showDayView;

	function markToday( root, cell, date ) { if ( root.dataset.siteToday === date ) cell.classList.add( 'is-today' ); }
	function renderAgenda( root, data, start, end ) {
		var agenda = root.querySelector( '[data-calendar-agenda]' ); if ( ! agenda ) return;
		agenda.textContent = ''; var byDate = agendaItemsByDate( data, root ), cursor = new Date( start.getFullYear(), start.getMonth(), start.getDate() ), itemCount = 0;
		var weekIndex = 0, daysInWeek = 0;
		while ( cursor <= end ) {
			var key = dateKey( cursor ), items = byDate[ key ] || [];
			var group = document.createElement( 'section' ); group.className = 'swimlog-calendar-agenda-day'; group.dataset.date = key; markToday( root, group, key );
			var heading = document.createElement( 'h3' ); heading.className = 'swimlog-calendar-agenda-date'; heading.appendChild( dayButton( key, cursor.toLocaleDateString( undefined, { weekday: 'long', month: 'long', day: 'numeric' } ) ) ); group.appendChild( heading ); var planButton = planDateButton( key, root ); if ( planButton ) group.appendChild( planButton );
			if ( ! items.length ) { var none = document.createElement( 'p' ); none.className = 'swimlog-calendar-agenda-day-empty'; none.textContent = 'No workouts or events.'; group.appendChild( none ); }
			items.forEach( function ( child ) { group.appendChild( child ); itemCount++; } ); agenda.appendChild( group );
			daysInWeek++;
			if ( 7 === daysInWeek ) { appendWeekSummary( agenda, ( data.weeks || [] )[ weekIndex ] ); weekIndex++; daysInWeek = 0; }
			cursor.setDate( cursor.getDate() + 1 );
		}
		if ( ! itemCount ) { var empty = document.createElement( 'p' ); empty.className = 'swimlog-calendar-agenda-empty'; empty.textContent = 'No workouts or events in this period. You can still plan a workout on any date above.'; agenda.appendChild( empty ); }
	}
	function renderMonth( root, data, focus ) {
		closeDayView( root, false );
		var firstDay = data.range.first_day || root.dataset.firstDay || 'sunday';
		root.dataset.firstDay = firstDay; root.dataset.year = focus.getFullYear(); root.dataset.month = focus.getMonth() + 1; root.dataset.focusDate = dateKey( focus );
		root.querySelector( '.swimlog-calendar-title' ).textContent = monthName( focus );
		var grid = root.querySelector( '.swimlog-calendar-grid' ); grid.textContent = ''; grid.classList.remove( 'is-week-view' );
		labelsFor( firstDay ).forEach( function ( label ) {
			var h = document.createElement( 'div' ); h.className = 'swimlog-calendar-weekday'; h.setAttribute( 'role', 'columnheader' ); h.textContent = label; grid.appendChild( h );
		} );
		var byDate = {};
		( data.workouts || [] ).forEach( function ( workout ) {
			var key = String( workout.workout_start || '' ).slice( 0, 10 ), parts = [ workoutLabel(workout.workout_type) ];
			if ( workout.total_distance_m !== null ) parts.push( distanceText( workout.total_distance_m, workout.workout_type, root, workout.pool_length_unit ) );
			var active = Number( workout.moving_time_ms || workout.elapsed_time_ms || 0 ); if ( active > 0 ) parts.push( duration( active ) );
			( byDate[ key ] = byDate[ key ] || [] ).push( item( 'swimlog-calendar-workout', parts, false, workout ) );
		} );
		( data.planned_workouts || [] ).forEach( function ( plan ) {
			var parts = [ plan.title || 'Planned Workout' ]; if ( plan.planned_distance_m !== null ) parts.push( distanceText( plan.planned_distance_m, plan.workout_type, root, plan.pool_course ) );
			( byDate[ plan.planned_date ] = byDate[ plan.planned_date ] || [] ).push( item( 'swimlog-calendar-planned-workout status-' + ( plan.status || 'planned' ), parts, true, null, plan ) );
		} );
		( data.events || [] ).forEach( function ( event ) {
			( byDate[ event.event_date ] = byDate[ event.event_date ] || [] ).push( item( 'swimlog-calendar-event', [ event.event_name || 'Swim Event' ], true, null, null, event ) );
		} );
		( data.goals || [] ).forEach( function ( goal ) { ( byDate[ goal.date ] = byDate[ goal.date ] || [] ).push( goalItem( goal ) ); } );
		var first = new Date( focus.getFullYear(), focus.getMonth(), 1 ), last = new Date( focus.getFullYear(), focus.getMonth() + 1, 0 );
		// Keep full grid data for display and totals, but only use it as a day-detail cache for the month itself.
		root._calendarData = Object.assign( {}, data, { range: Object.assign( {}, data.range, { start: dateKey( first ), end: dateKey( last ) } ) } );
		var back = ( first.getDay() - firstDayNumber( firstDay ) + 7 ) % 7, forward = ( firstDayNumber( firstDay ) + 6 - last.getDay() + 7 ) % 7;
		var gridStart = new Date( first.getFullYear(), first.getMonth(), 1 - back ), end = new Date( last.getFullYear(), last.getMonth(), last.getDate() + forward );
		var cursor = new Date( gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() ), weekIndex = 0, daysInWeek = 0;
		while ( cursor <= end ) {
			var key = dateKey( cursor ), cell = document.createElement( 'div' ); cell.className = 'swimlog-calendar-day'; cell.setAttribute( 'role', 'gridcell' ); cell.dataset.date = key; markToday( root, cell, key );
			if ( cursor.getMonth() !== focus.getMonth() ) cell.classList.add( 'is-outside-month' );
			var n = dayButton( key, cursor.getDate() ); cell.appendChild( n ); var planButton = planDateButton( key, root ); if ( planButton ) cell.appendChild( planButton );
			( byDate[ key ] || [] ).forEach( function ( child ) { cell.appendChild( child ); } ); grid.appendChild( cell );
			daysInWeek++;
			if ( 7 === daysInWeek ) { appendWeekSummary( grid, ( data.weeks || [] )[ weekIndex ] ); weekIndex++; daysInWeek = 0; }
			cursor.setDate( cursor.getDate() + 1 );
		}
		renderAgenda( root, data, gridStart, end );
        loadHealthRange(root);
	}
	function appendWeekSummary( container, summary ) {
		if ( ! summary ) return;
		var totals = document.createElement( 'div' ); totals.className = 'swimlog-calendar-week-summary';
		var start = new Date( String( summary.start || '' ) + 'T12:00:00' );
		var heading = document.createElement( 'strong' ); heading.textContent = 'Week of ' + ( isNaN( start.getTime() ) ? String( summary.start || '' ) : start.toLocaleDateString( undefined, { month: 'short', day: 'numeric' } ) ); totals.appendChild( heading );
		var swimming = Number( summary.distance_m || 0 );
		var swim = document.createElement( 'span' ); swim.textContent = 'Swimming: ' + weeklyDistance( swimming ) + ' · ' + Number( summary.workout_count || 0 ).toLocaleString() + ' sessions'; totals.appendChild( swim );
		[ [ 'running', 'Running' ], [ 'walking', 'Walking' ], [ 'cycling', 'Cycling' ], [ 'hiking', 'Hiking' ], [ 'indoor_rowing', 'Indoor Rowing' ] ].forEach( function ( pair ) {
			if ( ! Number( summary[ pair[0] + '_count' ] || 0 ) ) return;
			var samples = Number( summary[ pair[0] + '_distance_samples' ] || 0 ), value = document.createElement( 'span' );
			value.textContent = pair[1] + ': ' + ( samples ? weeklyDistance( summary[ pair[0] + '_distance_m' ] ) : 'Distance unavailable' );
			totals.appendChild( value );
		} );
		container.appendChild( totals );
	}
	function weeklyDistance( meters ) {
		var value = Number( meters || 0 );
		return numberText( value, Number.isInteger( value ) ? 0 : 1 ) + ' m';
	}
	function signedPercentText( value ) { return ( Number( value ) >= 0 ? '+' : '−' ) + Math.abs( Number( value ) ).toLocaleString( undefined, { maximumFractionDigits: 1 } ) + '%'; }
	function startOffsetText( seconds ) {
		var value = Number( seconds ), remaining = Math.abs( value ), parts = [];
		if ( value > 0 ) parts.push( '+' ); else if ( value < 0 ) parts.push( '−' );
		var days = Math.floor( remaining / 86400 ); remaining %= 86400;
		var hours = Math.floor( remaining / 3600 ); remaining %= 3600;
		var minutes = Math.floor( remaining / 60 ); remaining %= 60;
		if ( days ) parts.push( days + 'd' );
		if ( hours ) parts.push( hours + 'h' );
		if ( minutes ) parts.push( minutes + 'm' );
		if ( remaining > 0 || ! parts.length ) parts.push( remaining + 's' );
		return parts.join( ' ' );
	}
	function detailRow( list, label, value ) {
		if ( value === null || value === undefined || value === '' ) return;
		var dt = document.createElement( 'dt' ); dt.textContent = label;
		var dd = document.createElement( 'dd' ); dd.textContent = value;
		list.appendChild( dt ); list.appendChild( dd );
	}

	C.markToday = markToday;
	C.renderAgenda = renderAgenda;
	C.renderMonth = renderMonth;
	C.appendWeekSummary = appendWeekSummary;
	C.weeklyDistance = weeklyDistance;
	C.signedPercentText = signedPercentText;
	C.startOffsetText = startOffsetText;
	C.detailRow = detailRow;
} )( window.SwimLogCalendar = window.SwimLogCalendar || {} );
