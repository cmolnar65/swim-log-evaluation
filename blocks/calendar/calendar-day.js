( function ( C ) {
	'use strict';

	var isLand = C.isLand, workoutLabel = C.workoutLabel, unitPreferences = C.unitPreferences, numberText = C.numberText, distanceText = C.distanceText, landDistanceText = C.landDistanceText, healthValue = C.healthValue, healthGroups = C.healthGroups, healthSummary = C.healthSummary, applyDayOverflow = C.applyDayOverflow, healthURL = C.healthURL, fetchHealth = C.fetchHealth, renderHealthDay = C.renderHealthDay, loadHealthDay = C.loadHealthDay, paintHealth = C.paintHealth, loadHealthRange = C.loadHealthRange;

	function pad( value ) { return String( value ).padStart( 2, '0' ); }
	function dateKey( date ) { return date.getFullYear() + '-' + pad( date.getMonth() + 1 ) + '-' + pad( date.getDate() ); }
	function monthName( date ) { return date.toLocaleDateString( undefined, { month: 'long', year: 'numeric' } ); }
	function firstDayNumber( value ) { return value === 'monday' ? 1 : ( value === 'saturday' ? 6 : 0 ); }
	function labelsFor( value ) {
		if ( value === 'monday' ) return [ 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ];
		if ( value === 'saturday' ) return [ 'Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri' ];
		return [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ];
	}
	function duration( milliseconds ) {
		var minutes = Math.floor( Number( milliseconds || 0 ) / 60000 ), hours = Math.floor( minutes / 60 );
		minutes %= 60;
		return hours ? hours + 'h ' + String( minutes ).padStart( 2, '0' ) + 'm' : minutes + 'm';
	}
	function item( className, parts, strong, workout, plannedWorkout, calendarEvent ) {
		var interactive = workout || plannedWorkout || calendarEvent, div = document.createElement( interactive ? 'button' : 'div' ); div.className = 'swimlog-calendar-item ' + className; if ( workout && ( !isLand( workout.workout_type ) || workout.workout_type === 'indoor_rowing' ) && workout.matched_to_plan ) div.classList.add( 'is-matched-to-plan' );
		var kind = className.indexOf( 'planned-workout' ) !== -1 ? 'Planned' : ( className.indexOf( 'calendar-event' ) !== -1 ? 'Event' : 'Recorded' );
		var badge = document.createElement( 'span' ); badge.className = 'swimlog-calendar-kind'; badge.textContent = kind; div.appendChild( badge );
		if ( workout && !isLand( workout.workout_type ) && workout.has_personal_best ) { var star = document.createElement( 'span' ); star.className = 'swimlog-calendar-personal-best'; star.textContent = '★'; star.setAttribute( 'aria-label', 'Personal best' ); star.title = 'Personal best'; div.appendChild( star ); }
		if ( workout ) { div.type = 'button'; div.dataset.calendarWorkout = JSON.stringify( workout ); div.setAttribute( 'aria-expanded', 'false' ); div.setAttribute( 'aria-controls', 'swimlog-calendar-detail-' + workout.id ); }
		if ( plannedWorkout ) { if ( plannedWorkout.status === 'planned' && !plannedWorkout.completed_workout_id ) div.draggable = true; div.type = 'button'; div.dataset.calendarPlannedWorkout = JSON.stringify( plannedWorkout ); div.setAttribute( 'aria-expanded', 'false' ); div.setAttribute( 'aria-controls', 'swimlog-calendar-detail-plan-' + plannedWorkout.id ); }
		if ( calendarEvent ) { div.type = 'button'; div.dataset.calendarEvent = JSON.stringify( calendarEvent ); div.setAttribute( 'aria-expanded', 'false' ); div.setAttribute( 'aria-controls', 'swimlog-calendar-detail-event-' + calendarEvent.id ); }
		parts.forEach( function ( part, index ) {
			if ( index ) div.appendChild( document.createTextNode( ' · ' ) );
			var node = strong && index === 0 ? document.createElement( 'strong' ) : document.createTextNode( part );
			if ( node.nodeType === 1 ) { node.textContent = part; div.appendChild( node ); } else div.appendChild( node );
		} );
		return div;
	}
	function goalItem( goal ) {
		var button = document.createElement( 'button' ); button.type = 'button'; button.className = 'swimlog-calendar-item swimlog-calendar-goal status-' + ( goal.status || 'in_progress' ); button.dataset.calendarGoal = JSON.stringify( goal ); button.setAttribute( 'aria-expanded', 'false' ); button.setAttribute( 'aria-controls', 'swimlog-calendar-detail-goal-' + goal.id + '-' + goal.marker );
		var marker = goal.marker === 'goal_due' ? 'Due' : ( goal.marker === 'goal_start' ? 'Starts' : ( goal.marker === 'goal_start_end' ? 'Starts and ends' : 'Ends' ) );
		var badge = document.createElement( 'span' ); badge.className = 'swimlog-calendar-kind'; badge.textContent = 'Goal · ' + marker; button.appendChild( badge ); var title = document.createElement( 'strong' ); title.textContent = goal.title || 'Swim Goal'; button.appendChild( title ); return button;
	}
	function planDateButton( key, root ) {
		if ( !root.dataset.siteToday || key < root.dataset.siteToday ) return null;
		var button = document.createElement( 'button' ); button.type = 'button'; button.className = 'swimlog-calendar-plan-date'; button.dataset.calendarPlanDate = key; button.textContent = 'Plan workout'; return button;
	}
	function agendaItemsByDate( data, root ) {
		var byDate = {};
		( data.workouts || [] ).forEach( function ( workout ) {
			var key = String( workout.workout_start || '' ).slice( 0, 10 ), parts = [ workoutLabel(workout.workout_type) ];
			if ( workout.total_distance_m !== null ) parts.push( distanceText( workout.total_distance_m, workout.workout_type, root, workout.pool_length_unit ) );
			var active = Number( workout.moving_time_ms || workout.elapsed_time_ms || 0 ); if ( active > 0 ) parts.push( duration( active ) );
			( byDate[ key ] = byDate[ key ] || [] ).push( item( 'swimlog-calendar-workout', parts, false, workout ) );
		} );
		( data.planned_workouts || [] ).forEach( function ( plan ) {
			var parts = [ plan.title || 'Planned Workout' ];
			if ( plan.planned_distance_m !== null ) parts.push( distanceText( plan.planned_distance_m, plan.workout_type, root, plan.pool_course ) );
			if ( Number( plan.planned_duration_ms || 0 ) > 0 ) parts.push( duration( plan.planned_duration_ms ) );
			( byDate[ plan.planned_date ] = byDate[ plan.planned_date ] || [] ).push( item( 'swimlog-calendar-planned-workout status-' + ( plan.status || 'planned' ), parts, true, null, plan ) );
		} );
		( data.events || [] ).forEach( function ( event ) { ( byDate[ event.event_date ] = byDate[ event.event_date ] || [] ).push( item( 'swimlog-calendar-event', [ event.event_name || 'Swim Event' ], true, null, null, event ) ); } );
		( data.goals || [] ).forEach( function ( goal ) { ( byDate[ goal.date ] = byDate[ goal.date ] || [] ).push( goalItem( goal ) ); } );
		return byDate;
	}
	var dayDialogSequence = 0, openDayDialogs = 0;
	function dayButton( key, label ) {
		var button = document.createElement( 'button' ); button.type = 'button'; button.className = 'swimlog-calendar-date swimlog-calendar-day-toggle'; button.dataset.calendarDay = key; button.textContent = label;
		button.setAttribute( 'aria-haspopup', 'dialog' ); button.setAttribute( 'aria-expanded', 'false' );
		button.setAttribute( 'aria-label', 'Open day details for ' + new Date( key + 'T12:00:00' ).toLocaleDateString( undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' } ) );
		return button;
	}
	function closeDayView( root, restoreFocus ) {
		var state = root._calendarDayView; if ( ! state ) return;
		root._calendarDayView = null;
		if ( state.request ) state.request.abort();
        if ( state.healthRequest ) state.healthRequest.abort();
		if ( state.dialog.open ) state.dialog.close();
		C.closeWorkoutDetail( root, false );
		state.home.insertBefore( state.panel, state.next && state.next.parentNode === state.home ? state.next : null );
		state.dialog.remove(); openDayDialogs = Math.max( 0, openDayDialogs - 1 );
		if ( ! openDayDialogs ) document.body.classList.remove( 'swimlog-calendar-modal-open' );
		state.trigger.setAttribute( 'aria-expanded', 'false' ); state.trigger.removeAttribute( 'aria-controls' );
		var focusTarget = state.trigger;
		if ( ! focusTarget.isConnected || ! focusTarget.getClientRects().length ) {
			focusTarget = Array.prototype.find.call( root.querySelectorAll( '[data-calendar-day]' ), function ( node ) { return node.dataset.calendarDay === state.date && node.getClientRects().length; } ) || root.querySelector( '.swimlog-calendar-title' );
		}
		if ( restoreFocus !== false && focusTarget ) focusTarget.focus( { preventScroll: true } );
		window.scrollTo( { left: state.scrollX, top: state.scrollY, behavior: 'instant' } );
	}
	function renderDayContents( root, state, data ) {
		if ( root._calendarDayView !== state ) return;
		var content = state.content; content.textContent = ''; content.removeAttribute( 'aria-busy' );
		var workouts = ( data.workouts || [] ).filter( function ( row ) { return String( row.workout_start || '' ).slice( 0, 10 ) === state.date; } );
		var plans = ( data.planned_workouts || [] ).filter( function ( row ) { return row.planned_date === state.date; } );
		var events = ( data.events || [] ).filter( function ( row ) { return row.event_date === state.date; } );
		var goals = ( data.goals || [] ).filter( function ( row ) { return row.date === state.date; } );
		var summary = document.createElement( 'p' ); summary.className = 'swimlog-calendar-day-summary';
		var distance = workouts.filter(function(row){return !isLand(row.workout_type);}).reduce( function ( total, row ) { return total + Number( row.total_distance_m || 0 ); }, 0 );
		summary.textContent = workouts.length + (workouts.length === 1 ? ' recorded activity · ' : ' recorded activities · ') + Math.round( distance ).toLocaleString() + ' m recorded (swimming)' + landDistanceText(workouts,root) + ' · ' + plans.length + (plans.length === 1 ? ' planned workout · ' : ' planned workouts · ') + events.length + (events.length === 1 ? ' event · ' : ' events · ') + goals.length + (goals.length === 1 ? ' goal marker' : ' goal markers'); content.appendChild( summary );
		var planButton = planDateButton( state.date, root ); if ( planButton ) content.appendChild( planButton );
		var sections = document.createElement( 'div' ); sections.dataset.calendarDaySections = '1'; content.appendChild( sections );
		var definitions = [ [ 'Recorded activities', workouts, 'workouts' ], [ 'Planned workouts', plans, 'planned_workouts' ], [ 'Events', events, 'events' ], [ 'Goals', goals, 'goals' ] ];
		definitions.forEach( function ( definition ) {
			if ( ! definition[1].length ) return;
			var section = document.createElement( 'section' ); section.className = 'swimlog-calendar-day-section';
			var heading = document.createElement( 'h3' ); heading.textContent = definition[0]; section.appendChild( heading );
			var selected = { workouts: [], planned_workouts: [], events: [], goals: [] }; selected[definition[2]] = definition[1];
			( agendaItemsByDate( selected, root )[state.date] || [] ).forEach( function ( entry ) { entry.draggable = false; section.appendChild( entry ); } );
			sections.appendChild( section );
		} );
		loadHealthDay( root, state, false );
		if ( ! workouts.length && ! plans.length && ! events.length && ! goals.length ) { var empty = document.createElement( 'p' ); empty.textContent = 'No workouts, events, or goal markers for this day.'; sections.appendChild( empty ); }
	}
	function loadDayContents( root, state ) {
		var cached = root._calendarData;
		if ( cached && cached.range && state.date >= cached.range.start && state.date <= cached.range.end ) { renderDayContents( root, state, cached ); return; }
		var url = new URL( root.dataset.restUrl, window.location.origin ); url.searchParams.set( 'start', state.date ); url.searchParams.set( 'end', state.date );
		if ( root.dataset.user ) url.searchParams.set( 'user', root.dataset.user );
		if ( state.content.contains( document.activeElement ) ) state.dialog.querySelector( '[data-calendar-day-close]' ).focus( { preventScroll: true } );
		state.content.textContent = 'Loading day…'; state.content.setAttribute( 'aria-busy', 'true' ); state.request = new AbortController();
		fetch( url.toString(), { credentials: 'same-origin', signal: state.request.signal, headers: { 'X-WP-Nonce': ( window.wpApiSettings && window.wpApiSettings.nonce ) || '' } } )
			.then( function ( response ) { if ( ! response.ok ) throw new Error( 'Unable to load this day.' ); return response.json(); } )
			.then( function ( data ) { renderDayContents( root, state, data ); } )
			.catch( function ( error ) {
				if ( root._calendarDayView !== state || error.name === 'AbortError' ) return;
				state.content.removeAttribute( 'aria-busy' ); state.content.textContent = 'Unable to load this day. Please try again.';
				var retry = document.createElement( 'button' ); retry.type = 'button'; retry.className = 'swimlog-calendar-button'; retry.textContent = 'Retry'; retry.addEventListener( 'click', function () { loadDayContents( root, state ); } ); state.content.appendChild( retry );
			} );
	}
	function showDayView( root, date, trigger ) {
		if ( ! /^\d{4}-\d{2}-\d{2}$/.test( date ) || root.classList.contains( 'is-loading' ) || Date.now() < ( root._dayIgnoreClickUntil || 0 ) ) return;
		closeDayView( root, false ); C.closeWorkoutDetail( root, false );
		var panel = root.querySelector( '[data-calendar-detail]' ), dialog = document.createElement( 'dialog' );
		dialog.className = 'swimlog-calendar-day-dialog'; dialog.id = 'swimlog-calendar-day-dialog-' + ( ++dayDialogSequence );
		dialog.setAttribute( 'aria-modal', 'true' ); dialog.setAttribute( 'aria-labelledby', dialog.id + '-title' );
		var header = document.createElement( 'div' ); header.className = 'swimlog-calendar-day-header';
		var title = document.createElement( 'h2' ); title.id = dialog.id + '-title'; title.textContent = new Date( date + 'T12:00:00' ).toLocaleDateString( undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' } ); header.appendChild( title );
		var close = document.createElement( 'button' ); close.type = 'button'; close.className = 'swimlog-calendar-button swimlog-calendar-day-close'; close.textContent = 'Close'; close.setAttribute( 'aria-label', 'Close day details' ); close.dataset.calendarDayClose = '1'; header.appendChild( close ); dialog.appendChild( header );
		var body = document.createElement( 'div' ); body.className = 'swimlog-calendar-day-body'; dialog.appendChild( body );
		var content = document.createElement( 'div' ); content.dataset.calendarDayContent = '1'; content.setAttribute( 'aria-live', 'polite' ); body.appendChild( content );
		var state = { dialog: dialog, panel: panel, content: content, date: date, trigger: trigger, home: panel.parentNode, next: panel.nextSibling, scrollX: window.scrollX, scrollY: window.scrollY };
		body.appendChild( panel ); root.appendChild( dialog ); root._calendarDayView = state;
		trigger.setAttribute( 'aria-controls', dialog.id ); trigger.setAttribute( 'aria-expanded', 'true' );
		var outsideDown = false;
		function outside( event ) { var rect = dialog.getBoundingClientRect(); return event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom; }
		dialog.addEventListener( 'pointerdown', function ( event ) { outsideDown = event.target === dialog && outside( event ); } );
		dialog.addEventListener( 'click', function ( event ) { if ( outsideDown && event.target === dialog && outside( event ) ) { event.preventDefault(); event.stopPropagation(); closeDayView( root, true ); } } );
		dialog.addEventListener( 'keydown', function ( event ) {
			if ( event.key !== 'Tab' || event.ctrlKey || event.altKey || event.metaKey ) return;
			var focusable = Array.prototype.filter.call( dialog.querySelectorAll( 'a[href], button, input, select, textarea, [tabindex]' ), function ( node ) { return ! node.disabled && node.tabIndex >= 0 && node.getClientRects().length; } );
			var first = focusable[0], last = focusable[focusable.length - 1], active = document.activeElement;
			if ( ! first ) { event.preventDefault(); close.focus(); return; }
			if ( event.shiftKey && ( active === first || ! dialog.contains( active ) ) ) { event.preventDefault(); last.focus(); }
			else if ( ! event.shiftKey && ( active === last || ! dialog.contains( active ) ) ) { event.preventDefault(); first.focus(); }
		} );
		dialog.addEventListener( 'cancel', function ( event ) { event.preventDefault(); closeDayView( root, true ); } );
		dialog.addEventListener( 'close', function () { if ( root._calendarDayView === state ) closeDayView( root, true ); } );
		// Native modal dialogs contain focus and make the background inert, including on touch devices.
		dialog.showModal(); openDayDialogs++; document.body.classList.add( 'swimlog-calendar-modal-open' );
		loadDayContents( root, state ); close.focus( { preventScroll: true } );
	}

	C.pad = pad;
	C.dateKey = dateKey;
	C.monthName = monthName;
	C.firstDayNumber = firstDayNumber;
	C.labelsFor = labelsFor;
	C.duration = duration;
	C.item = item;
	C.goalItem = goalItem;
	C.planDateButton = planDateButton;
	C.agendaItemsByDate = agendaItemsByDate;
	C.dayButton = dayButton;
	C.closeDayView = closeDayView;
	C.renderDayContents = renderDayContents;
	C.loadDayContents = loadDayContents;
	C.showDayView = showDayView;
} )( window.SwimLogCalendar = window.SwimLogCalendar || {} );
