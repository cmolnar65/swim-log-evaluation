( function ( C ) {
	'use strict';

	var isLand = C.isLand, workoutLabel = C.workoutLabel, unitPreferences = C.unitPreferences, numberText = C.numberText, distanceText = C.distanceText, landDistanceText = C.landDistanceText, healthValue = C.healthValue, healthGroups = C.healthGroups, healthSummary = C.healthSummary, applyDayOverflow = C.applyDayOverflow, healthURL = C.healthURL, fetchHealth = C.fetchHealth, renderHealthDay = C.renderHealthDay, loadHealthDay = C.loadHealthDay, paintHealth = C.paintHealth, loadHealthRange = C.loadHealthRange, pad = C.pad, dateKey = C.dateKey, monthName = C.monthName, firstDayNumber = C.firstDayNumber, labelsFor = C.labelsFor, duration = C.duration, item = C.item, goalItem = C.goalItem, planDateButton = C.planDateButton, agendaItemsByDate = C.agendaItemsByDate, dayButton = C.dayButton, closeDayView = C.closeDayView, renderDayContents = C.renderDayContents, loadDayContents = C.loadDayContents, showDayView = C.showDayView, markToday = C.markToday, renderAgenda = C.renderAgenda, renderMonth = C.renderMonth, appendWeekSummary = C.appendWeekSummary, weeklyDistance = C.weeklyDistance, signedPercentText = C.signedPercentText, startOffsetText = C.startOffsetText, detailRow = C.detailRow, strokeName = C.strokeName, showWorkoutDetail = C.showWorkoutDetail, showEventDetail = C.showEventDetail, showGoalDetail = C.showGoalDetail, paceText = C.paceText, goalStatus = C.goalStatus, requestEventResult = C.requestEventResult, showPlannedWorkoutDetail = C.showPlannedWorkoutDetail, planField = C.planField, showPlanEditor = C.showPlanEditor, updatePoolFields = C.updatePoolFields, calendarPlanRequest = C.calendarPlanRequest, showRecurrenceEditor = C.showRecurrenceEditor, showCompletionCandidates = C.showCompletionCandidates, parsePlanResponse = C.parsePlanResponse, mutatePlan = C.mutatePlan, report = C.report, clipboardStatus = C.clipboardStatus, validDestination = C.validDestination, pastePlan = C.pastePlan, showClipboardDate = C.showClipboardDate, showMoveDate = C.showMoveDate, showDateActions = C.showDateActions, planContextMenu = C.planContextMenu, closeWorkoutDetail = C.closeWorkoutDetail;

	function weekStart( focus, firstDay ) {
		var date = new Date( focus.getFullYear(), focus.getMonth(), focus.getDate() ), target = firstDayNumber( firstDay );
		date.setDate( date.getDate() - ( ( date.getDay() - target + 7 ) % 7 ) ); return date;
	}
	function weekTitle( start, end ) {
		var sameYear = start.getFullYear() === end.getFullYear(), sameMonth = sameYear && start.getMonth() === end.getMonth();
		if ( sameMonth ) return start.toLocaleDateString( undefined, { month: 'long', day: 'numeric' } ) + '–' + end.getDate() + ', ' + end.getFullYear();
		return start.toLocaleDateString( undefined, { month: 'short', day: 'numeric', year: sameYear ? undefined : 'numeric' } ) + '–' + end.toLocaleDateString( undefined, { month: 'short', day: 'numeric', year: 'numeric' } );
	}
	function renderWeek( root, data, focus ) {
		closeDayView( root, false ); root._calendarData = data;
		var firstDay = data.range.first_day || root.dataset.firstDay || 'sunday', start = weekStart( focus, firstDay ), end = new Date( start.getFullYear(), start.getMonth(), start.getDate() + 6 );
		root.dataset.firstDay = firstDay; root.dataset.focusDate = dateKey( focus );
		root.querySelector( '.swimlog-calendar-title' ).textContent = weekTitle( start, end );
		var grid = root.querySelector( '.swimlog-calendar-grid' ); grid.textContent = ''; grid.classList.add( 'is-week-view' );
		var byDate = {};
		( data.workouts || [] ).forEach( function ( workout ) {
			var key = String( workout.workout_start || '' ).slice( 0, 10 ), parts = [ workoutLabel(workout.workout_type) ];
			if ( workout.total_distance_m !== null ) parts.push( distanceText( workout.total_distance_m, workout.workout_type, root, workout.pool_length_unit ) );
			var active = Number( workout.moving_time_ms || workout.elapsed_time_ms || 0 ); if ( active > 0 ) parts.push( duration( active ) );
			( byDate[ key ] = byDate[ key ] || [] ).push( item( 'swimlog-calendar-workout', parts, false, workout ) );
		} );
		( data.planned_workouts || [] ).forEach( function ( plan ) { var parts = [ plan.title || 'Planned Workout' ]; if ( plan.planned_distance_m !== null ) parts.push( distanceText( plan.planned_distance_m, plan.workout_type, root, plan.pool_course ) ); ( byDate[ plan.planned_date ] = byDate[ plan.planned_date ] || [] ).push( item( 'swimlog-calendar-planned-workout status-' + ( plan.status || 'planned' ), parts, true, null, plan ) ); } );
		( data.events || [] ).forEach( function ( event ) { ( byDate[ event.event_date ] = byDate[ event.event_date ] || [] ).push( item( 'swimlog-calendar-event', [ event.event_name || 'Swim Event' ], true, null, null, event ) ); } );
		( data.goals || [] ).forEach( function ( goal ) { ( byDate[ goal.date ] = byDate[ goal.date ] || [] ).push( goalItem( goal ) ); } );
		for ( var i = 0; i < 7; i++ ) {
			var date = new Date( start.getFullYear(), start.getMonth(), start.getDate() + i ), key = dateKey( date ), cell = document.createElement( 'div' );
			cell.className = 'swimlog-calendar-day swimlog-calendar-week-day'; cell.setAttribute( 'role', 'gridcell' ); cell.dataset.date = key; markToday( root, cell, key );
			var heading = dayButton( key, date.toLocaleDateString( undefined, { weekday: 'short', month: 'short', day: 'numeric' } ) ); cell.appendChild( heading ); var planButton = planDateButton( key, root ); if ( planButton ) cell.appendChild( planButton );
			( byDate[ key ] || [] ).forEach( function ( child ) { cell.appendChild( child ); } ); grid.appendChild( cell );
		}
		var duplicate = document.createElement( 'button' ); duplicate.type = 'button'; duplicate.className = 'swimlog-calendar-button swimlog-calendar-duplicate-week'; duplicate.dataset.calendarDuplicateWeek = dateKey( start ); duplicate.textContent = 'Duplicate Week'; grid.appendChild( duplicate );
		var summary = ( data.weeks || [] )[0];
		if ( summary ) {
			var totals = document.createElement( 'div' ); totals.className = 'swimlog-calendar-week-summary';
			totals.textContent = summary.workout_count + ' swims · ' + Math.round( summary.distance_m || 0 ).toLocaleString() + ' m swimming' + (summary.running_count?' · Running: '+(summary.running_distance_samples?distanceText(summary.running_distance_m,'running',root):'distance unavailable'):'') + (summary.walking_count?' · Walking: '+(summary.walking_distance_samples?distanceText(summary.walking_distance_m,'walking',root):'distance unavailable'):'') + (summary.cycling_count?' · Cycling: '+(summary.cycling_distance_samples?distanceText(summary.cycling_distance_m,'cycling',root):'distance unavailable'):'') + (summary.hiking_count?' · Hiking: '+(summary.hiking_distance_samples?distanceText(summary.hiking_distance_m,'hiking',root):'distance unavailable'):'') + (summary.indoor_rowing_count?' · Indoor rowing: '+(summary.indoor_rowing_distance_samples?distanceText(summary.indoor_rowing_distance_m,'indoor_rowing',root):'distance unavailable'):'') + ' · ' + duration( summary.active_time_ms || 0 ) + ' recorded time · ' + ( summary.planned_workout_count || 0 ) + ' planned · ' + Math.round( summary.planned_distance_m || 0 ).toLocaleString() + ' m planned · ' + ( summary.completed_planned_workout_count || 0 ) + ' matched plans';
			grid.appendChild( totals );
		}
		renderAgenda( root, data, start, end );
        loadHealthRange(root);
	}
	function showDuplicateWeekEditor( root, sourceStart ) {
		if ( document.activeElement && root.contains( document.activeElement ) ) root._calendarReturnFocus = document.activeElement;
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false;
		var heading = document.createElement( 'h3' ); heading.textContent = 'Duplicate Week'; panel.appendChild( heading );
		var form = document.createElement( 'form' ); form.dataset.calendarDuplicateWeekForm = '1'; form.dataset.sourceStart = sourceStart;
		var source = document.createElement( 'p' ); source.textContent = 'Source week begins ' + sourceStart + '.'; form.appendChild( source );
		var target = planField( form, 'Target week begins', 'target_start', 'date', sourceStart < root.dataset.siteToday ? root.dataset.siteToday : sourceStart ); target.required = true; target.min = root.dataset.siteToday;
		var submit = document.createElement( 'button' ); submit.type = 'submit'; submit.className = 'swimlog-calendar-button'; submit.textContent = 'Duplicate Week'; form.appendChild( submit );
		var close = document.createElement( 'button' ); close.type = 'button'; close.className = 'swimlog-calendar-button'; close.dataset.calendarDetailClose = '1'; close.textContent = 'Cancel'; form.appendChild( close ); panel.appendChild( form ); panel.scrollIntoView( { block: 'nearest' } ); target.focus();
	}
	function setViewButtons( root, viewName ) {
		root.dataset.view = viewName;
		root.querySelectorAll( '[data-calendar-view]' ).forEach( function ( button ) { var active = button.dataset.calendarView === viewName; button.classList.toggle( 'is-active', active ); button.setAttribute( 'aria-pressed', active ? 'true' : 'false' ); } );
	}
	function loadWeek( root, focus ) {
		closeDayView( root, false );
		var firstDay = root.dataset.firstDay || 'sunday', startDate = weekStart( focus, firstDay ), endDate = new Date( startDate.getFullYear(), startDate.getMonth(), startDate.getDate() + 6 );
		var url = new URL( root.dataset.restUrl, window.location.origin ); url.searchParams.set( 'start', dateKey( startDate ) ); url.searchParams.set( 'end', dateKey( endDate ) );
		if ( root.dataset.user ) url.searchParams.set( 'user', root.dataset.user );
		var status = root.querySelector( '.swimlog-calendar-status' ); status.textContent = 'Loading calendar…'; root.classList.add( 'is-loading' ); root.setAttribute( 'aria-busy', 'true' );
		return fetch( url.toString(), { credentials: 'same-origin', headers: { 'X-WP-Nonce': ( window.wpApiSettings && window.wpApiSettings.nonce ) || '' } } )
			.then( function ( response ) { if ( ! response.ok ) throw new Error( 'calendar' ); return response.json(); } )
			.then( function ( data ) { renderWeek( root, data, focus ); status.textContent = ''; } )
			.catch( function () { status.textContent = 'Unable to load calendar.'; } )
			.finally( function () { root.classList.remove( 'is-loading' ); root.setAttribute( 'aria-busy', 'false' ); } );
	}
	function loadMonth( root, focus ) {
		closeDayView( root, false );
		var range = monthGridRange( focus, root.dataset.firstDay || 'sunday' ), start = range.start, end = range.end;
		var url = new URL( root.dataset.restUrl, window.location.origin ); url.searchParams.set( 'start', start ); url.searchParams.set( 'end', end );
		if ( root.dataset.user ) url.searchParams.set( 'user', root.dataset.user );
		var status = root.querySelector( '.swimlog-calendar-status' ); status.textContent = 'Loading calendar…'; root.classList.add( 'is-loading' ); root.setAttribute( 'aria-busy', 'true' );
		return fetch( url.toString(), { credentials: 'same-origin', headers: { 'X-WP-Nonce': ( window.wpApiSettings && window.wpApiSettings.nonce ) || '' } } )
			.then( function ( response ) { if ( ! response.ok ) throw new Error( 'calendar' ); return response.json(); } )
			.then( function ( data ) { renderMonth( root, data, focus ); status.textContent = ''; } )
			.catch( function () { status.textContent = 'Unable to load calendar.'; } )
			.finally( function () { root.classList.remove( 'is-loading' ); root.setAttribute( 'aria-busy', 'false' ); } );
	}
	function monthGridRange( focus, firstDay ) {
		var first = new Date( focus.getFullYear(), focus.getMonth(), 1 ), last = new Date( focus.getFullYear(), focus.getMonth() + 1, 0 );
		var back = ( first.getDay() - firstDayNumber( firstDay ) + 7 ) % 7, forward = ( firstDayNumber( firstDay ) + 6 - last.getDay() + 7 ) % 7;
		return { start: dateKey( new Date( first.getFullYear(), first.getMonth(), 1 - back ) ), end: dateKey( new Date( last.getFullYear(), last.getMonth(), last.getDate() + forward ) ) };
	}
	function init( root ) {
		window.addEventListener('resize',function(){requestAnimationFrame(function(){applyDayOverflow(root);});});
		root.dataset.view = 'month'; root.setAttribute( 'aria-busy', 'false' ); root.dataset.focusDate = dateKey( new Date( Number( root.dataset.year ), Number( root.dataset.month ) - 1, 1 ) );
		loadMonth( root, new Date( Number( root.dataset.year ), Number( root.dataset.month ) - 1, 1 ) );
		root.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' && root._calendarDayView ) { event.preventDefault(); event.stopPropagation(); closeDayView( root, true ); return; }
			if ( event.key === 'Escape' && ! root.querySelector( '[data-calendar-detail]' ).hidden ) { event.preventDefault(); closeWorkoutDetail( root, true ); }
		} );
		root.addEventListener( 'invalid', function ( event ) { var form = event.target.closest( '[data-calendar-plan-form]' ); if ( ! form ) return; var status = root.querySelector( '.swimlog-calendar-status' ); if ( status ) status.textContent = 'Please correct the highlighted field: ' + ( event.target.closest( 'label' ) ? event.target.closest( 'label' ).textContent.trim() : event.target.name ) + '. ' + ( event.target.validationMessage || '' ); }, true );
		root.addEventListener( 'submit', function ( event ) {
			var form = event.target.closest( '[data-calendar-event-result-form]' ); if ( ! form ) return;
			event.preventDefault();
			var feedback = form.querySelector( '[role="status"]' ), submit = form.querySelector( '[type="submit"]' );
			var values = {}; new FormData( form ).forEach( function ( value, key ) { values[key] = value; } );
			submit.disabled = true; feedback.textContent = 'Saving event results…';
			requestEventResult( root, form.dataset.eventId, 'save', values ).then( function () { feedback.textContent = 'Event results saved.'; } )
				.catch( function ( error ) { feedback.textContent = error.message; } )
				.then( function () { if ( form.isConnected ) submit.disabled = false; } );
		} );
		root.addEventListener( 'submit', function ( event ) { var paste = event.target.closest( '[data-calendar-paste-form]' ); if ( !paste ) return; event.preventDefault(); pastePlan( root, paste.querySelector( '[type="date"]' ).value ); } );
		root.addEventListener( 'submit', function ( event ) { var move = event.target.closest( '[data-calendar-move-form]' ); if ( !move ) return; event.preventDefault(); var date = move.querySelector( '[type="date"]' ).value; if ( !validDestination( root, date ) ) { clipboardStatus( root, 'Choose today or a future date.' ); return; } if ( window.confirm( 'Move this planned workout to ' + date + '?' ) ) mutatePlan( root, { plan_action: 'move', id: move.dataset.calendarMoveForm, planned_date: date } ); } );
		root.addEventListener( 'submit', function ( event ) { var form = event.target.closest( '[data-calendar-plan-form]' ); if ( ! form ) return; event.preventDefault(); var data = new FormData( form ), payload = { plan_action: 'save', id: form.dataset.planId || 0 }; data.forEach( function ( value, key ) { payload[key] = value; } ); payload.planned_duration_ms = payload.planned_duration_minutes ? Math.round( Number( payload.planned_duration_minutes ) * 60000 ) : ''; delete payload.planned_duration_minutes; mutatePlan( root, payload ); } );
		root.addEventListener( 'submit', function ( event ) { var form = event.target.closest( '[data-calendar-recurrence-form]' ); if ( ! form ) return; event.preventDefault(); var weekdays = Array.prototype.map.call( form.querySelectorAll( '[name="weekday"]:checked' ), function ( box ) { return box.value; } ); mutatePlan( root, { plan_action: 'recur', id: form.dataset.planId, weekdays: weekdays.join( ',' ), end_date: form.querySelector( '[name="end_date"]' ).value } ); } );
		root.addEventListener( 'submit', function ( event ) { var form = event.target.closest( '[data-calendar-duplicate-week-form]' ); if ( ! form ) return; event.preventDefault(); mutatePlan( root, { plan_action: 'duplicate_week', source_start: form.dataset.sourceStart, target_start: form.querySelector( '[name="target_start"]' ).value } ); } );
		root.addEventListener( 'contextmenu', function ( event ) {
			var planned = event.target.closest( '[data-calendar-planned-workout]' ), day = event.target.closest( '.swimlog-calendar-day[data-date]' );
			if ( planned ) { event.preventDefault(); try { planContextMenu( root, JSON.parse( planned.dataset.calendarPlannedWorkout ) ); } catch ( error ) {} }
			else if ( day && validDestination( root, day.dataset.date ) ) { event.preventDefault(); showDateActions( root, day.dataset.date ); }
		} );
		root.addEventListener( 'dragstart', function ( event ) {
			var planned = event.target.closest( '[data-calendar-planned-workout]' ); if ( !planned || !planned.draggable ) return;
			try { var plan = JSON.parse( planned.dataset.calendarPlannedWorkout ); root._dragPlan = plan; event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData( 'text/plain', String( plan.id ) ); } catch ( error ) {}
		} );
		root.addEventListener( 'dragover', function ( event ) { var day = event.target.closest( '.swimlog-calendar-day[data-date], .swimlog-calendar-agenda-day[data-date]' ); root.querySelectorAll( '.is-drop-target' ).forEach( function ( node ) { if ( node !== day ) node.classList.remove( 'is-drop-target' ); } ); if ( root._dragPlan && day && validDestination( root, day.dataset.date ) ) { event.preventDefault(); event.dataTransfer.dropEffect = 'move'; day.classList.add( 'is-drop-target' ); } } );
		root.addEventListener( 'drop', function ( event ) {
			var day = event.target.closest( '.swimlog-calendar-day[data-date], .swimlog-calendar-agenda-day[data-date]' ), plan = root._dragPlan; root._dragPlan = null; root.querySelectorAll( '.is-drop-target' ).forEach( function ( node ) { node.classList.remove( 'is-drop-target' ); } );
			if ( !plan || !day || !validDestination( root, day.dataset.date ) ) return;
			event.preventDefault(); if ( day.dataset.date === plan.planned_date ) return;
			if ( window.confirm( 'Move ' + plan.title + ' to ' + day.dataset.date + '?' ) ) mutatePlan( root, { plan_action: 'move', id: plan.id, planned_date: day.dataset.date } );
		} );
		root.addEventListener( 'dragend', function () { root._dayIgnoreClickUntil = Date.now() + 250; root._dragPlan = null; root.querySelectorAll( '.is-drop-target' ).forEach( function ( node ) { node.classList.remove( 'is-drop-target' ); } ); } );
		root.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-calendar-day-close]' ) ) { closeDayView( root, true ); return; }
			var dayTrigger = event.target.closest( '[data-calendar-day]' );
			if ( dayTrigger ) { showDayView( root, dayTrigger.dataset.calendarDay, dayTrigger ); return; }
			var dayCell = event.target.closest( '.swimlog-calendar-day[data-date], .swimlog-calendar-agenda-day[data-date]' );
			if ( dayCell && ! event.target.closest( 'button, a, input, select, textarea, label, form, [role="button"]' ) ) { var dateTrigger = dayCell.querySelector( '[data-calendar-day]' ); if ( dateTrigger ) showDayView( root, dayCell.dataset.date, dateTrigger ); return; }
			var go = event.target.closest( '[data-calendar-go]' ); if ( go ) { var input = root.querySelector( '[data-calendar-go-date]' ), status = root.querySelector( '.swimlog-calendar-status' ); if ( ! input || ! input.value ) { status.textContent = 'Choose a date first.'; if ( input ) input.focus(); return; } status.textContent = ''; var selected = new Date( input.value + 'T12:00:00' ); if ( ( root.dataset.view || 'month' ) === 'week' ) loadWeek( root, selected ); else loadMonth( root, new Date( selected.getFullYear(), selected.getMonth(), 1 ) ); return; }
			var duplicateWeek = event.target.closest( '[data-calendar-duplicate-week]' ); if ( duplicateWeek ) { showDuplicateWeekEditor( root, duplicateWeek.dataset.calendarDuplicateWeek ); return; }
			var pasteButton = event.target.closest( '[data-calendar-paste-date]' ); if ( pasteButton ) { pastePlan( root, pasteButton.dataset.calendarPasteDate ); return; }
			var dateButton = event.target.closest( '[data-calendar-plan-date]' ); if ( dateButton ) { if ( !root.dataset.siteToday || dateButton.dataset.calendarPlanDate < root.dataset.siteToday ) return; if ( root._planClipboard ) { showDateActions( root, dateButton.dataset.calendarPlanDate ); return; } showPlanEditor( root, dateButton.dataset.calendarPlanDate, null ); return; }
			var planAction = event.target.closest( '[data-calendar-plan-action]' ); if ( planAction ) { var plan; try { plan = JSON.parse( planAction.dataset.plan || '{}' ); } catch ( error ) { return; } var action = planAction.dataset.calendarPlanAction; if ( action === 'copy' || action === 'cut' ) { root._planClipboard = { mode: action, plan: plan }; clipboardStatus( root, ( action === 'copy' ? 'Copied ' : 'Cut ' ) + plan.title + '. Choose a destination date below.' ); showClipboardDate( root ); return; } if ( action === 'move-date' ) { showMoveDate( root, plan ); return; } if ( action === 'edit' ) { showPlanEditor( root, plan.planned_date, plan ); return; } if ( action === 'repeat' ) { showRecurrenceEditor( root, plan ); return; } if ( action === 'match' ) { showCompletionCandidates( root, plan ); return; } if ( action === 'delete' && ! window.confirm( 'Delete this planned workout?' ) ) return; mutatePlan( root, { plan_action: action, id: plan.id, planned_date: plan.planned_date } ); return; }
			var matchButton = event.target.closest( '[data-calendar-match-workout]' ); if ( matchButton ) { mutatePlan( root, { plan_action: 'associate', id: matchButton.dataset.planId, workout_id: matchButton.dataset.calendarMatchWorkout } ); return; }
			var workoutButton = event.target.closest( '[data-calendar-workout]' ); if ( workoutButton ) { showWorkoutDetail( root, workoutButton ); return; }
			var eventButton = event.target.closest( '[data-calendar-event]' ); if ( eventButton ) { showEventDetail( root, eventButton ); return; }
			var goalButton = event.target.closest( '[data-calendar-goal]' ); if ( goalButton ) { showGoalDetail( root, goalButton ); return; }
			var plannedButton = event.target.closest( '[data-calendar-planned-workout]' ); if ( plannedButton ) { showPlannedWorkoutDetail( root, plannedButton ); return; }
			var closeButton = event.target.closest( '[data-calendar-detail-close]' ); if ( closeButton ) { closeWorkoutDetail( root, true ); return; }
			var viewButton = event.target.closest( '[data-calendar-view]' );
			if ( viewButton ) {
				closeWorkoutDetail( root );
				var viewName = viewButton.dataset.calendarView, focus = new Date( root.dataset.focusDate + 'T12:00:00' );
				setViewButtons( root, viewName );
				if ( viewName === 'week' ) loadWeek( root, focus ); else loadMonth( root, new Date( focus.getFullYear(), focus.getMonth(), 1 ) );
				return;
			}
			var button = event.target.closest( '[data-calendar-action]' ); if ( ! button ) return;
			closeWorkoutDetail( root );
			var currentView = root.dataset.view || 'month', focus = new Date( root.dataset.focusDate + 'T12:00:00' );
			if ( button.dataset.calendarAction === 'today' ) focus = new Date();
			else if ( currentView === 'week' ) focus.setDate( focus.getDate() + ( button.dataset.calendarAction === 'previous' ? -7 : 7 ) );
			else focus.setMonth( focus.getMonth() + ( button.dataset.calendarAction === 'previous' ? -1 : 1 ) );
			if ( currentView === 'week' ) loadWeek( root, focus ); else loadMonth( root, new Date( focus.getFullYear(), focus.getMonth(), 1 ) );
		} );
	}

	C.weekStart = weekStart;
	C.weekTitle = weekTitle;
	C.renderWeek = renderWeek;
	C.showDuplicateWeekEditor = showDuplicateWeekEditor;
	C.setViewButtons = setViewButtons;
	C.loadWeek = loadWeek;
	C.loadMonth = loadMonth;
	C.monthGridRange = monthGridRange;
	C.init = init;
} )( window.SwimLogCalendar = window.SwimLogCalendar || {} );
