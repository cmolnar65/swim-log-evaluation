( function ( C ) {
	'use strict';

	var isLand = C.isLand, workoutLabel = C.workoutLabel, unitPreferences = C.unitPreferences, numberText = C.numberText, distanceText = C.distanceText, landDistanceText = C.landDistanceText, healthValue = C.healthValue, healthGroups = C.healthGroups, healthSummary = C.healthSummary, applyDayOverflow = C.applyDayOverflow, healthURL = C.healthURL, fetchHealth = C.fetchHealth, renderHealthDay = C.renderHealthDay, loadHealthDay = C.loadHealthDay, paintHealth = C.paintHealth, loadHealthRange = C.loadHealthRange, pad = C.pad, dateKey = C.dateKey, monthName = C.monthName, firstDayNumber = C.firstDayNumber, labelsFor = C.labelsFor, duration = C.duration, item = C.item, goalItem = C.goalItem, planDateButton = C.planDateButton, agendaItemsByDate = C.agendaItemsByDate, dayButton = C.dayButton, closeDayView = C.closeDayView, renderDayContents = C.renderDayContents, loadDayContents = C.loadDayContents, showDayView = C.showDayView, markToday = C.markToday, renderAgenda = C.renderAgenda, renderMonth = C.renderMonth, appendWeekSummary = C.appendWeekSummary, weeklyDistance = C.weeklyDistance, signedPercentText = C.signedPercentText, startOffsetText = C.startOffsetText, detailRow = C.detailRow;

	function strokeName( value ) {
		var names = { FR: 'Freestyle', BR: 'Breaststroke', BACK: 'Backstroke', FLY: 'Butterfly', MIXED: 'Mixed' };
		return names[ value ] || value || '';
	}
	function showWorkoutDetail( root, button ) {
		var workout; try { workout = JSON.parse( button.dataset.calendarWorkout || '{}' ); } catch ( error ) { return; }
		root.querySelectorAll( '[data-calendar-workout][aria-expanded="true"],[data-calendar-planned-workout][aria-expanded="true"],[data-calendar-event][aria-expanded="true"],[data-calendar-goal][aria-expanded="true"]' ).forEach( function ( item ) { item.setAttribute( 'aria-expanded', 'false' ); } );
		button.setAttribute( 'aria-expanded', 'true' );
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false; panel.id = button.getAttribute( 'aria-controls' ) || ''; root.dataset.detailTrigger = workout.id || '';
		var heading = document.createElement( 'h3' ); heading.className = 'swimlog-calendar-detail-title'; heading.textContent = isLand(workout.workout_type)?workoutLabel(workout.workout_type)+' Activity':(workout.workout_type === 'open_water' ? 'Open Water Workout' : 'Pool Swim Workout'); panel.appendChild( heading );
		var list = document.createElement( 'dl' ); list.className = 'swimlog-calendar-detail-list';
		if ( workout.workout_start ) { var when = new Date( String( workout.workout_start ).replace( ' ', 'T' ) ); detailRow( list, 'Date', isNaN( when.getTime() ) ? String( workout.workout_start ) : when.toLocaleString() ); }
		detailRow( list, 'Location', workout.location );
		if ( workout.total_distance_m !== null ) detailRow( list, 'Distance', distanceText( workout.total_distance_m, workout.workout_type, root, workout.pool_length_unit ) );
		var active = Number( workout.moving_time_ms || workout.elapsed_time_ms || 0 ); if ( active > 0 ) detailRow( list, workout.moving_time_ms ? (isLand(workout.workout_type)?'Recorded moving time':'Active time') : 'Elapsed time', duration( active ) );
		if ( workout.moving_time_ms && workout.elapsed_time_ms && Number( workout.elapsed_time_ms ) !== Number( workout.moving_time_ms ) ) detailRow( list, 'Elapsed time', duration( workout.elapsed_time_ms ) );
        if(isLand(workout.workout_type)&&workout.moving_time_ms===0)detailRow(list,'Recorded moving time',duration(0));
		if ( workout.workout_type === 'pool' ) {
			if ( workout.original_pool_length !== null && workout.original_pool_length !== undefined && workout.pool_length_unit ) detailRow( list, 'Pool length', workout.original_pool_length + ' ' + workout.pool_length_unit );
			else if ( workout.pool_length_m !== null && workout.pool_length_m !== undefined ) detailRow( list, 'Pool length', distanceText( workout.pool_length_m, 'pool', root, workout.pool_length_unit ) );
			detailRow( list, 'Primary stroke', strokeName( workout.primary_stroke ) );
		}
        if(isLand(workout.workout_type))detailRow(list,'Environment',workout.activity_environment||'Unknown');
		panel.appendChild( list );
		if ( workout.id && root.dataset.workoutDetailUrl ) {
			var link = document.createElement( 'a' ); link.className = 'swimlog-calendar-button'; link.href = root.dataset.workoutDetailUrl + encodeURIComponent( workout.id ); link.target = '_blank'; link.rel = 'noopener noreferrer'; link.textContent = 'View Workout'; panel.appendChild( link );
		}
		var close = document.createElement( 'button' ); close.type = 'button'; close.className = 'swimlog-calendar-button swimlog-calendar-detail-close'; close.dataset.calendarDetailClose = '1'; close.textContent = 'Close'; panel.appendChild( close );
		panel.scrollIntoView( { block: 'nearest' } ); close.focus();
	}
	function showEventDetail( root, button ) {
		var calendarEvent; try { calendarEvent = JSON.parse( button.dataset.calendarEvent || '{}' ); } catch ( error ) { return; }
		root.querySelectorAll( '[data-calendar-workout][aria-expanded="true"],[data-calendar-planned-workout][aria-expanded="true"],[data-calendar-event][aria-expanded="true"],[data-calendar-goal][aria-expanded="true"]' ).forEach( function ( node ) { node.setAttribute( 'aria-expanded', 'false' ); } );
		button.setAttribute( 'aria-expanded', 'true' );
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false; panel.id = button.getAttribute( 'aria-controls' ) || '';
		var heading = document.createElement( 'h3' ); heading.className = 'swimlog-calendar-detail-title'; heading.textContent = calendarEvent.event_name || 'Swim Event'; panel.appendChild( heading );
		var list = document.createElement( 'dl' ); list.className = 'swimlog-calendar-detail-list';
		detailRow( list, 'Date', calendarEvent.event_date ); detailRow( list, 'Time', calendarEvent.event_time ); detailRow( list, 'Location', calendarEvent.location );
		if ( calendarEvent.distance_value !== null && calendarEvent.distance_value !== undefined ) detailRow( list, 'Race distance', calendarEvent.distance_value + ' ' + ( calendarEvent.course_unit || '' ) );
		detailRow( list, 'Stroke', strokeName( calendarEvent.stroke ) ); panel.appendChild( list );
		var settings = window.swimlogCalendarSettings || {};
		var form = document.createElement( 'form' ); form.dataset.calendarEventResultForm = '1'; form.dataset.eventId = calendarEvent.id;
		var time = planField( form, 'Final time (MM:SS.ss)', 'result_time', 'text', '' );
		var place = planField( form, 'Placement', 'placement', 'number', '' ); place.step = '1'; place.min = '1';
		var notes = planField( form, 'Event notes', 'notes', 'textarea', '' );
		var submit = document.createElement( 'button' ); submit.type = 'submit'; submit.className = 'swimlog-calendar-button'; submit.textContent = 'Save Event Results'; form.appendChild( submit );
		var feedback = document.createElement( 'p' ); feedback.setAttribute( 'role', 'status' ); form.appendChild( feedback ); panel.appendChild( form );
		if ( ! settings.ajaxUrl || ! settings.eventNonce ) { feedback.textContent = 'Event result editing is unavailable.'; submit.disabled = true; }
		else {
			feedback.textContent = 'Loading saved event results…';
			requestEventResult( root, calendarEvent.id, 'read', {} ).then( function ( data ) {
				if ( ! form.isConnected ) return;
				time.value = data.result_time || ''; place.value = data.placement === null ? '' : data.placement; notes.value = data.notes || ''; feedback.textContent = '';
			} ).catch( function ( error ) { if ( form.isConnected ) { feedback.textContent = error.message; submit.disabled = true; } } );
		}
		var close = document.createElement( 'button' ); close.type = 'button'; close.className = 'swimlog-calendar-button swimlog-calendar-detail-close'; close.dataset.calendarDetailClose = '1'; close.textContent = 'Close'; panel.appendChild( close );
		panel.scrollIntoView( { block: 'nearest' } ); close.focus();
	}
	function showGoalDetail( root, button ) {
		var goal; try { goal = JSON.parse( button.dataset.calendarGoal || '{}' ); } catch ( error ) { return; }
		root.querySelectorAll( '[data-calendar-workout][aria-expanded="true"],[data-calendar-planned-workout][aria-expanded="true"],[data-calendar-event][aria-expanded="true"],[data-calendar-goal][aria-expanded="true"]' ).forEach( function ( node ) { node.setAttribute( 'aria-expanded', 'false' ); } );
		button.setAttribute( 'aria-expanded', 'true' );
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false; panel.id = button.getAttribute( 'aria-controls' ) || '';
		var heading = document.createElement( 'h3' ); heading.className = 'swimlog-calendar-detail-title'; heading.textContent = goal.title || 'Swim Goal'; panel.appendChild( heading );
		var list = document.createElement( 'dl' ); list.className = 'swimlog-calendar-detail-list';
		detailRow( list, 'Goal date', goal.date ); detailRow( list, 'Goal period', goal.start_date === goal.end_date ? goal.start_date : goal.start_date + ' through ' + goal.end_date );
		if ( goal.goal_type === 'single_performance' ) {
			detailRow( list, 'Target', goal.target_distance_value + ' ' + goal.course_unit + ' at ' + paceText( goal.target_pace_ms ) + ' per 100 ' + goal.course_unit );
			detailRow( list, 'Best recorded pace', goal.best_pace_ms === null ? 'No qualifying performance yet' : paceText( goal.best_pace_ms ) + ' per 100 ' + goal.course_unit );
		} else {
			detailRow( list, 'Target distance', distanceText( goal.target_distance_m, 'pool', root, goal.course_unit ) );
			detailRow( list, goal.single_workout ? 'Longest single workout in period' : 'Swimming recorded in period', distanceText( goal.progress_meters, 'pool', root, goal.course_unit ) );
			detailRow( list, 'Progress', Number( goal.progress_percent || 0 ).toLocaleString( undefined, { maximumFractionDigits: 1 } ) + '%' );
		}
		detailRow( list, 'Status', goalStatus( goal.status ) );
		if ( goal.status === 'achieved' && goal.completion_date ) detailRow( list, 'Completed', goal.completion_date ); panel.appendChild( list );
		if ( root.dataset.goalsUrl ) { var link = document.createElement( 'a' ); link.className = 'swimlog-calendar-button'; link.href = root.dataset.goalsUrl; link.textContent = 'View Goals'; panel.appendChild( link ); }
		var close = document.createElement( 'button' ); close.type = 'button'; close.className = 'swimlog-calendar-button swimlog-calendar-detail-close'; close.dataset.calendarDetailClose = '1'; close.textContent = 'Close'; panel.appendChild( close ); panel.scrollIntoView( { block: 'nearest' } ); close.focus();
	}
	function paceText( milliseconds ) { var total = Math.max( 0, Number( milliseconds || 0 ) ), seconds = Math.floor( total / 1000 ), hundredths = Math.round( ( total % 1000 ) / 10 ); if ( hundredths === 100 ) { seconds++; hundredths = 0; } return Math.floor( seconds / 60 ) + ':' + String( seconds % 60 ).padStart( 2, '0' ) + '.' + String( hundredths ).padStart( 2, '0' ); }
	function goalStatus( value ) { return { upcoming: 'Upcoming', in_progress: 'In progress', achieved: 'Achieved', missed: 'Not achieved by date' }[value] || 'Unknown'; }
	function requestEventResult( root, id, operation, values ) {
		var settings = window.swimlogCalendarSettings || {};
		if ( ! settings.ajaxUrl || ! settings.eventNonce ) return Promise.reject( new Error( 'Event result editing is unavailable.' ) );
		var body = new URLSearchParams();
		body.append( 'action', 'swimlog_calendar_event_result' ); body.append( 'nonce', settings.eventNonce );
		body.append( 'user', root.dataset.user || '' ); body.append( 'id', id ); body.append( 'operation', operation );
		Object.keys( values ).forEach( function ( key ) { body.append( key, values[key] ); } );
		return fetch( settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() } )
			.then( function ( response ) { return response.json().then( function ( payload ) { if ( ! response.ok || ! payload.success ) throw new Error( payload.data && payload.data.message || 'Event result request failed.' ); return payload.data; } ); } );
	}
	function showPlannedWorkoutDetail( root, button ) {
		var plan; try { plan = JSON.parse( button.dataset.calendarPlannedWorkout || '{}' ); } catch ( error ) { return; }
		root.querySelectorAll( '[data-calendar-workout][aria-expanded="true"],[data-calendar-planned-workout][aria-expanded="true"],[data-calendar-event][aria-expanded="true"],[data-calendar-goal][aria-expanded="true"]' ).forEach( function ( item ) { item.setAttribute( 'aria-expanded', 'false' ); } );
		button.setAttribute( 'aria-expanded', 'true' );
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false; panel.id = button.getAttribute( 'aria-controls' ) || '';
		var heading = document.createElement( 'h3' ); heading.className = 'swimlog-calendar-detail-title'; heading.textContent = plan.title || 'Planned Workout'; panel.appendChild( heading );
		var list = document.createElement( 'dl' ); list.className = 'swimlog-calendar-detail-list';
		detailRow( list, 'Date', plan.planned_date ); detailRow( list, 'Start time', plan.planned_start_time ? String( plan.planned_start_time ).slice( 0, 5 ) : '' );
		detailRow( list, 'Type', plan.workout_type === 'indoor_rowing' ? 'Indoor Rowing' : ( plan.workout_type === 'open_water' ? 'Open Water' : 'Pool Swim' ) );
		if ( plan.planned_distance_m !== null ) detailRow( list, 'Planned distance', distanceText( plan.planned_distance_m, plan.workout_type, root, plan.pool_course ) );
		if ( Number( plan.planned_duration_ms || 0 ) > 0 ) detailRow( list, 'Planned duration', duration( plan.planned_duration_ms ) );
		if ( plan.workout_type === 'pool' ) { if ( plan.pool_length_m !== null ) detailRow( list, 'Pool length', distanceText( plan.pool_length_m, 'pool', root, plan.pool_course ) ); detailRow( list, 'Course', plan.pool_course ); detailRow( list, 'Primary stroke', strokeName( plan.primary_stroke ) ); }
		detailRow( list, 'Status', plan.status ? plan.status.charAt( 0 ).toUpperCase() + plan.status.slice( 1 ) : 'Planned' ); panel.appendChild( list );
		if ( plan.comparison ) { var comparisonHeading = document.createElement( 'h4' ); comparisonHeading.textContent = 'Planned vs Actual'; panel.appendChild( comparisonHeading ); var comparison = document.createElement( 'dl' ); comparison.className = 'swimlog-calendar-comparison';
			if ( plan.comparison.planned_distance_m !== null && plan.comparison.actual_distance_m !== null ) { var distanceComparison = distanceText( plan.comparison.planned_distance_m, plan.workout_type, root, plan.pool_course ) + ' planned · ' + distanceText( plan.comparison.actual_distance_m, plan.workout_type, root, plan.pool_course ) + ' actual · ' + ( plan.comparison.distance_difference_m >= 0 ? '+' : '' ) + distanceText( plan.comparison.distance_difference_m, plan.workout_type, root, plan.pool_course ); if ( plan.comparison.distance_difference_percent !== null ) distanceComparison += ' (' + signedPercentText( plan.comparison.distance_difference_percent ) + ')'; detailRow( comparison, 'Distance', distanceComparison ); }
			if ( plan.comparison.planned_duration_ms !== null && plan.comparison.actual_duration_ms !== null ) { var durationComparison = duration( plan.comparison.planned_duration_ms ) + ' planned · ' + duration( plan.comparison.actual_duration_ms ) + ' actual · ' + ( plan.comparison.duration_difference_ms >= 0 ? '+' : '−' ) + duration( Math.abs( plan.comparison.duration_difference_ms ) ); if ( plan.comparison.duration_difference_percent !== null ) durationComparison += ' (' + signedPercentText( plan.comparison.duration_difference_percent ) + ')'; durationComparison += plan.comparison.actual_duration_basis === 'moving_time' ? ' (moving time)' : ' (elapsed time)'; detailRow( comparison, 'Duration', durationComparison ); }
			if ( plan.comparison.scheduled_start_difference_seconds !== null ) detailRow( comparison, 'Start time difference', startOffsetText( plan.comparison.scheduled_start_difference_seconds ) + ' from planned start' );
			if ( plan.workout_type === 'pool' ) { if ( plan.comparison.pool_length_difference_m !== null ) detailRow( comparison, 'Pool length', distanceText( plan.comparison.planned_pool_length_m, 'pool', root, plan.pool_course ) + ' planned · ' + distanceText( plan.comparison.actual_pool_length_m, 'pool', root, plan.comparison.actual_pool_course ) + ' actual'); if ( plan.comparison.planned_pool_course || plan.comparison.actual_pool_course ) detailRow( comparison, 'Course', ( plan.comparison.planned_pool_course || 'Unknown' ) + ' planned · ' + ( plan.comparison.actual_pool_course || 'Unknown' ) + ' actual' ); if ( plan.comparison.planned_primary_stroke || plan.comparison.actual_primary_stroke ) detailRow( comparison, 'Primary stroke', ( plan.comparison.planned_primary_stroke ? strokeName( plan.comparison.planned_primary_stroke ) : 'Unknown' ) + ' planned · ' + ( plan.comparison.actual_primary_stroke ? strokeName( plan.comparison.actual_primary_stroke ) : 'Unknown' ) + ' actual' ); }
			panel.appendChild( comparison ); }
		if ( plan.workout_instructions ) { var label = document.createElement( 'h4' ); label.textContent = 'Workout Instructions'; panel.appendChild( label ); var instructions = document.createElement( 'pre' ); instructions.className = 'swimlog-calendar-plan-instructions'; instructions.textContent = plan.workout_instructions; panel.appendChild( instructions ); }
		var actions = document.createElement( 'div' ); actions.className = 'swimlog-calendar-plan-actions'; if ( plan.status === 'completed' && plan.completed_workout_id ) { var unlink = document.createElement( 'button' ); unlink.type = 'button'; unlink.className = 'swimlog-calendar-button'; unlink.dataset.calendarPlanAction = 'unlink'; unlink.dataset.plan = JSON.stringify( plan ); unlink.textContent = 'Remove Workout Match'; actions.appendChild( unlink ); } else if ( plan.status === 'planned' ) { var match = document.createElement( 'button' ); match.type = 'button'; match.className = 'swimlog-calendar-button'; match.dataset.calendarPlanAction = 'match'; match.dataset.plan = JSON.stringify( plan ); match.textContent = 'Match Recorded Workout'; actions.appendChild( match ); } [ [ 'edit', 'Edit' ], [ 'move-date', 'Move to Date' ], [ 'copy', 'Copy Workout' ], [ 'cut', 'Cut Workout' ], [ 'duplicate', 'Duplicate' ], [ 'repeat', 'Repeat' ], [ 'skip', 'Mark Skipped' ], [ 'cancel', 'Cancel Plan' ], [ 'delete', 'Delete' ] ].forEach( function ( pair ) { if ( ( pair[0] === 'skip' || pair[0] === 'cancel' || pair[0] === 'cut' || pair[0] === 'move-date' ) && ( plan.status !== 'planned' || ( pair[0] !== 'skip' && pair[0] !== 'cancel' && plan.completed_workout_id ) ) ) return; var action = document.createElement( 'button' ); action.type = 'button'; action.className = 'swimlog-calendar-button'; action.dataset.calendarPlanAction = pair[0]; action.dataset.plan = JSON.stringify( plan ); action.textContent = pair[1]; actions.appendChild( action ); } ); if ( plan.status === 'skipped' || plan.status === 'cancelled' ) { var restore = document.createElement( 'button' ); restore.type = 'button'; restore.className = 'swimlog-calendar-button'; restore.dataset.calendarPlanAction = 'restore'; restore.dataset.plan = JSON.stringify( plan ); restore.textContent = 'Restore'; actions.appendChild( restore ); } panel.appendChild( actions );
		var close = document.createElement( 'button' ); close.type = 'button'; close.className = 'swimlog-calendar-button swimlog-calendar-detail-close'; close.dataset.calendarDetailClose = '1'; close.textContent = 'Close'; panel.appendChild( close ); panel.scrollIntoView( { block: 'nearest' } ); close.focus();
	}
	function planField( form, label, name, type, value ) {
		var wrap = document.createElement( 'label' ); wrap.className = 'swimlog-calendar-plan-field'; wrap.appendChild( document.createTextNode( label ) );
		var input = type === 'textarea' ? document.createElement( 'textarea' ) : document.createElement( 'input' ); input.name = name; if ( type !== 'textarea' ) input.type = type; if ( type === 'number' ) { input.step = 'any'; input.min = '0'; } input.value = value === null || value === undefined ? '' : value; wrap.appendChild( input ); form.appendChild( wrap ); return input;
	}
	function showPlanEditor( root, date, plan ) {
		if ( document.activeElement && root.contains( document.activeElement ) ) root._calendarReturnFocus = document.activeElement;
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false; panel.id = 'swimlog-calendar-plan-editor';
		var heading = document.createElement( 'h3' ); heading.textContent = plan ? 'Edit Planned Workout' : 'Plan Workout'; panel.appendChild( heading );
		var form = document.createElement( 'form' ); form.dataset.calendarPlanForm = '1'; form.dataset.planId = plan ? plan.id : '';
		var planDate = planField( form, 'Date', 'planned_date', 'date', plan ? plan.planned_date : date ); if ( ! plan || plan.planned_date >= root.dataset.siteToday ) planDate.min = root.dataset.siteToday; planField( form, 'Start time (optional)', 'planned_start_time', 'time', plan && plan.planned_start_time ? String( plan.planned_start_time ).slice( 0, 5 ) : '' );
		planField( form, 'Title', 'title', 'text', plan ? plan.title : '' ).required = true;
		var typeLabel = document.createElement( 'label' ); typeLabel.className = 'swimlog-calendar-plan-field'; typeLabel.appendChild( document.createTextNode( 'Workout type' ) ); var select = document.createElement( 'select' ); select.name = 'workout_type'; [ [ 'pool', 'Pool Swim' ], [ 'open_water', 'Open Water' ], [ 'indoor_rowing', 'Indoor Rowing' ] ].forEach( function ( option ) { var node = document.createElement( 'option' ); node.value = option[0]; node.textContent = option[1]; if ( plan && plan.workout_type === option[0] ) node.selected = true; select.appendChild( node ); } ); typeLabel.appendChild( select ); form.appendChild( typeLabel );
		planField( form, 'Planned distance (m)', 'planned_distance_m', 'number', plan ? plan.planned_distance_m : '' ); planField( form, 'Planned duration (minutes)', 'planned_duration_minutes', 'number', plan && plan.planned_duration_ms ? plan.planned_duration_ms / 60000 : '' );
		planField( form, 'Pool length (m)', 'pool_length_m', 'number', plan ? plan.pool_length_m : '' ); var courseLabel = document.createElement( 'label' ); courseLabel.className = 'swimlog-calendar-plan-field'; courseLabel.appendChild( document.createTextNode( 'Pool course' ) ); var course = document.createElement( 'select' ); course.name = 'pool_course'; [ [ '', 'Select course (optional)' ], [ 'm', 'Meters' ], [ 'yd', 'Yards' ] ].forEach( function ( option ) { var choice = document.createElement( 'option' ); choice.value = option[0]; choice.textContent = option[1]; choice.selected = option[0] === ( plan && plan.pool_course || '' ); course.appendChild( choice ); } ); courseLabel.appendChild( course ); form.appendChild( courseLabel );
		var strokeLabel = document.createElement( 'label' ); strokeLabel.className = 'swimlog-calendar-plan-field'; strokeLabel.appendChild( document.createTextNode( 'Primary stroke' ) ); var stroke = document.createElement( 'select' ); stroke.name = 'primary_stroke'; [ [ '', 'Select stroke (optional)' ], [ 'FR', 'Freestyle' ], [ 'BACK', 'Backstroke' ], [ 'BR', 'Breaststroke' ], [ 'FLY', 'Butterfly' ], [ 'IM', 'Individual medley' ], [ 'MIXED', 'Mixed' ] ].forEach( function ( option ) { var choice = document.createElement( 'option' ); choice.value = option[0]; choice.textContent = option[1]; choice.selected = option[0] === ( plan && plan.primary_stroke || '' ); stroke.appendChild( choice ); } ); strokeLabel.appendChild( stroke ); form.appendChild( strokeLabel );
		function updatePoolFields() { var isPool = select.value === 'pool'; form.querySelector( '[name="pool_length_m"]' ).disabled = ! isPool; course.disabled = ! isPool; stroke.disabled = select.value === 'indoor_rowing'; } select.addEventListener( 'change', updatePoolFields ); updatePoolFields();
		var instructions = planField( form, 'Workout Plan / Workout Instructions', 'workout_instructions', 'textarea', plan ? plan.workout_instructions : '' ); instructions.rows = 10;
		var feedback = document.createElement( 'p' ); feedback.className = 'swimlog-calendar-plan-feedback'; feedback.setAttribute( 'role', 'status' ); feedback.setAttribute( 'aria-live', 'polite' ); form.appendChild( feedback );
		var save = document.createElement( 'button' ); save.type = 'submit'; save.className = 'swimlog-calendar-button'; save.textContent = plan ? 'Update Planned Workout' : 'Add Planned Workout'; form.appendChild( save ); var close = document.createElement( 'button' ); close.type = 'button'; close.className = 'swimlog-calendar-button'; close.dataset.calendarDetailClose = '1'; close.textContent = 'Cancel'; form.appendChild( close ); panel.appendChild( form ); panel.scrollIntoView( { block: 'nearest' } ); form.querySelector( '[name="title"]' ).focus();
	}
	function calendarPlanRequest( root, payload ) {
		var settings = window.swimlogCalendarSettings || {}; if ( ! settings.ajaxUrl || ! settings.planNonce ) return Promise.reject( new Error( 'Unable to manage planned workout.' ) );
		payload.user = root.dataset.user || ''; payload.action = 'swimlog_calendar_plan'; var body = new URLSearchParams(); Object.keys( payload ).forEach( function ( key ) { body.append( key, payload[key] === null || payload[key] === undefined ? '' : payload[key] ); } ); body.append( 'nonce', settings.planNonce );
		return fetch( settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() } ).then( function ( response ) { return response.json().then( function ( data ) { if ( ! response.ok || ! data.success ) throw new Error( data.data && data.data.message ? data.data.message : 'Unable to manage planned workout.' ); return data.data || {}; } ); } );
	}
	function showRecurrenceEditor( root, plan ) {
		if ( document.activeElement && root.contains( document.activeElement ) ) root._calendarReturnFocus = document.activeElement;
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false;
		var heading = document.createElement( 'h3' ); heading.textContent = 'Repeat Planned Workout'; panel.appendChild( heading );
		var form = document.createElement( 'form' ); form.dataset.calendarRecurrenceForm = '1'; form.dataset.planId = plan.id;
		var days = document.createElement( 'fieldset' ), legend = document.createElement( 'legend' ); legend.textContent = 'Repeat on'; days.appendChild( legend );
		[ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ].forEach( function ( label, index ) { var wrap = document.createElement( 'label' ), box = document.createElement( 'input' ); box.type = 'checkbox'; box.name = 'weekday'; box.value = index; if ( new Date( plan.planned_date + 'T12:00:00' ).getDay() === index ) box.checked = true; wrap.appendChild( box ); wrap.appendChild( document.createTextNode( ' ' + label ) ); days.appendChild( wrap ); } ); form.appendChild( days );
		var end = planField( form, 'Repeat through', 'end_date', 'date', plan.planned_date ); end.required = true;
		var submit = document.createElement( 'button' ); submit.type = 'submit'; submit.className = 'swimlog-calendar-button'; submit.textContent = 'Create Recurring Workouts'; form.appendChild( submit );
		var close = document.createElement( 'button' ); close.type = 'button'; close.className = 'swimlog-calendar-button'; close.dataset.calendarDetailClose = '1'; close.textContent = 'Cancel'; form.appendChild( close ); panel.appendChild( form ); panel.scrollIntoView( { block: 'nearest' } ); days.querySelector( 'input' ).focus();
	}
	function showCompletionCandidates( root, plan ) {
		if ( document.activeElement && root.contains( document.activeElement ) ) root._calendarReturnFocus = document.activeElement;
		var dayState = root._calendarDayView, detailGeneration = root._calendarDetailGeneration || 0;
		var panel = root.querySelector( '[data-calendar-detail]' ), status = root.querySelector( '.swimlog-calendar-status' ); status.textContent = 'Finding recorded workouts…'; root.setAttribute( 'aria-busy', 'true' );
		calendarPlanRequest( root, { plan_action: 'candidates', id: plan.id } ).then( function ( data ) {
			if ( root._calendarDayView !== dayState || ( root._calendarDetailGeneration || 0 ) !== detailGeneration ) return;
			panel.textContent = ''; var heading = document.createElement( 'h3' ); heading.textContent = 'Match Recorded Workout'; panel.appendChild( heading );
			var intro = document.createElement( 'p' ); intro.textContent = 'Choose the recorded workout that completed this plan. No match is made until you confirm it.'; panel.appendChild( intro );
			var candidates = data.candidates || []; if ( ! candidates.length ) { var none = document.createElement( 'p' ); none.textContent = 'No same-day recorded workouts of the same type were found.'; panel.appendChild( none ); }
			candidates.forEach( function ( candidate ) { var row = document.createElement( 'div' ); row.className = 'swimlog-calendar-match-candidate'; var label = document.createElement( 'span' ); var parts = [ String( candidate.workout_start || '' ).replace( ' ', ' · ' ) ]; if ( candidate.total_distance_m !== null ) parts.push( distanceText( candidate.total_distance_m, candidate.workout_type || candidate.candidate_type || plan.workout_type, root, candidate.pool_length_unit || candidate.candidate_course ) ); if ( candidate.active_time_ms ) parts.push( duration( candidate.active_time_ms ) ); label.textContent = parts.join( ' · ' ); row.appendChild( label ); var choose = document.createElement( 'button' ); choose.type = 'button'; choose.className = 'swimlog-calendar-button'; choose.dataset.calendarMatchWorkout = candidate.id; choose.dataset.planId = plan.id; choose.textContent = 'Confirm Match'; row.appendChild( choose ); panel.appendChild( row ); } );
			var close = document.createElement( 'button' ); close.type = 'button'; close.className = 'swimlog-calendar-button'; close.dataset.calendarDetailClose = '1'; close.textContent = 'Back'; panel.appendChild( close ); status.textContent = '';
		} ).catch( function ( error ) { status.textContent = error.message; } ).finally( function () { root.setAttribute( 'aria-busy', 'false' ); } );
	}
	function parsePlanResponse( response ) {
		return response.text().then( function ( raw ) {
			var data;
			try { data = JSON.parse( raw ); } catch ( error ) {
				throw new Error( 'WordPress returned a non-JSON response (HTTP ' + response.status + '). Check the PHP error log for the calendar AJAX request.' );
			}
			if ( !response.ok || !data.success ) throw new Error( data.data && data.data.message ? data.data.message : 'Unable to save planned workout (HTTP ' + response.status + ').' );
			return data;
		} );
	}
	function mutatePlan( root, payload ) {
		var settings = window.swimlogCalendarSettings || {}, status = root.querySelector( '.swimlog-calendar-status' ), feedback = root.querySelector( '[data-calendar-plan-form] .swimlog-calendar-plan-feedback' );
		function report( message ) { status.textContent = message; if ( feedback ) feedback.textContent = message; }
		if ( ! settings.ajaxUrl || ! settings.planNonce ) { report( 'Unable to save planned workout.' ); return Promise.resolve(); }
		if ( payload.plan_action === 'save' && !Number( payload.id || 0 ) && ( !root.dataset.siteToday || payload.planned_date < root.dataset.siteToday ) ) { report( 'New planned workouts must be scheduled for today or a future date.' ); return Promise.resolve(); }
		payload.user = root.dataset.user || ''; payload.plan_action = payload.plan_action || payload.actionName || payload.action; delete payload.actionName;
		// WordPress AJAX reserves "action" for dispatch; lifecycle action travels as plan_action.
		payload.action = 'swimlog_calendar_plan';
		var body = new URLSearchParams(); Object.keys( payload ).forEach( function ( key ) { body.append( key, payload[key] === null || payload[key] === undefined ? '' : payload[key] ); } ); body.append( 'nonce', settings.planNonce );
		report( 'Saving planned workout…' ); root.setAttribute( 'aria-busy', 'true' );
		return fetch( settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() } )
			.then( parsePlanResponse )
			.then( function () { closeWorkoutDetail( root ); var focus = new Date( root.dataset.focusDate + 'T12:00:00' ); if ( ( root.dataset.view || 'month' ) === 'week' ) return C.loadWeek( root, focus ); return C.loadMonth( root, new Date( focus.getFullYear(), focus.getMonth(), 1 ) ); } )
			.then( function () { return true; } ).catch( function ( error ) { report( error.message || 'Unable to save planned workout.' ); return false; } ).finally( function () { root.setAttribute( 'aria-busy', 'false' ); } );
	}
	function clipboardStatus( root, message ) { var status = root.querySelector( '.swimlog-calendar-status' ); if ( status ) status.textContent = message; }
	function validDestination( root, date ) { return /^\d{4}-\d{2}-\d{2}$/.test( date ) && !!root.dataset.siteToday && date >= root.dataset.siteToday; }
	function pastePlan( root, date ) {
		var clip = root._planClipboard;
		if ( !clip ) { clipboardStatus( root, 'Copy or cut a planned workout first.' ); return; }
		if ( !validDestination( root, date ) ) { clipboardStatus( root, 'Choose today or a future date.' ); return; }
		if ( clip.mode === 'cut' && !window.confirm( 'Move ' + clip.plan.title + ' to ' + date + '?' ) ) return;
		var payload = { plan_action: clip.mode === 'cut' ? 'move' : 'duplicate', id: clip.plan.id, planned_date: date };
		mutatePlan( root, payload ).then( function ( success ) { if ( success && clip.mode === 'cut' ) root._planClipboard = null; } );
	}
	function showClipboardDate( root ) {
		var clip = root._planClipboard;
		if ( !clip ) return;
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false;
		var heading = document.createElement( 'h3' ); heading.textContent = ( clip.mode === 'cut' ? 'Move ' : 'Copy ' ) + clip.plan.title; panel.appendChild( heading );
		var form = document.createElement( 'form' ); form.dataset.calendarPasteForm = '1';
		var label = document.createElement( 'label' ); label.textContent = 'Destination date ';
		var input = document.createElement( 'input' ); input.type = 'date'; input.required = true; input.min = root.dataset.siteToday || '';
		input.value = clip.plan.planned_date >= input.min ? clip.plan.planned_date : input.min;
		label.appendChild( input ); form.appendChild( label );
		var submit = document.createElement( 'button' ); submit.type = 'submit'; submit.className = 'swimlog-calendar-button'; submit.textContent = clip.mode === 'cut' ? 'Save Move' : 'Paste Copy'; form.appendChild( submit );
		panel.appendChild( form ); input.focus();
	}
	function showMoveDate( root, plan ) {
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false;
		var heading = document.createElement( 'h3' ); heading.textContent = 'Move ' + plan.title; panel.appendChild( heading );
		var form = document.createElement( 'form' ); form.dataset.calendarMoveForm = plan.id;
		var label = document.createElement( 'label' ); label.textContent = 'Destination date '; var input = document.createElement( 'input' ); input.type = 'date'; input.required = true; input.min = root.dataset.siteToday || ''; input.value = plan.planned_date >= input.min ? plan.planned_date : input.min; label.appendChild( input ); form.appendChild( label );
		var submit = document.createElement( 'button' ); submit.type = 'submit'; submit.className = 'swimlog-calendar-button'; submit.textContent = 'Save Move'; form.appendChild( submit ); panel.appendChild( form ); input.focus();
	}
	function showDateActions( root, date ) {
		if ( !validDestination( root, date ) ) return;
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false;
		var heading = document.createElement( 'h3' ); heading.textContent = date; panel.appendChild( heading );
		var paste = document.createElement( 'button' ); paste.type = 'button'; paste.className = 'swimlog-calendar-button'; paste.dataset.calendarPasteDate = date; paste.textContent = 'Paste Workout Here'; paste.disabled = !root._planClipboard; panel.appendChild( paste );
		var create = document.createElement( 'button' ); create.type = 'button'; create.className = 'swimlog-calendar-button'; create.dataset.calendarPlanDate = date; create.textContent = 'Plan Workout'; panel.appendChild( create );
	}
	function planContextMenu( root, plan ) {
		var panel = root.querySelector( '[data-calendar-detail]' ); panel.textContent = ''; panel.hidden = false;
		var title = document.createElement( 'h3' ); title.textContent = plan.title; panel.appendChild( title );
		[ [ 'copy', 'Copy Workout' ], [ 'cut', 'Cut Workout' ], [ 'move-date', 'Move to Date' ] ].forEach( function ( pair ) {
			if ( pair[0] !== 'copy' && ( plan.status !== 'planned' || plan.completed_workout_id ) ) return;
			var button = document.createElement( 'button' ); button.type = 'button'; button.className = 'swimlog-calendar-button'; button.dataset.calendarPlanAction = pair[0]; button.dataset.plan = JSON.stringify( plan ); button.textContent = pair[1]; panel.appendChild( button );
		} );
	}
	function closeWorkoutDetail( root, restoreFocus ) {
		root._calendarDetailGeneration = ( root._calendarDetailGeneration || 0 ) + 1;
		var trigger = root.querySelector( '[data-calendar-workout][aria-expanded="true"],[data-calendar-planned-workout][aria-expanded="true"],[data-calendar-event][aria-expanded="true"],[data-calendar-goal][aria-expanded="true"]' ), returnFocus = trigger || root._calendarReturnFocus;
		var panel = root.querySelector( '[data-calendar-detail]' ); if ( panel ) { panel.hidden = true; panel.textContent = ''; panel.removeAttribute( 'id' ); }
		root.querySelectorAll( '[data-calendar-workout][aria-expanded="true"],[data-calendar-planned-workout][aria-expanded="true"],[data-calendar-event][aria-expanded="true"],[data-calendar-goal][aria-expanded="true"]' ).forEach( function ( item ) { item.setAttribute( 'aria-expanded', 'false' ); } );
		if ( restoreFocus && returnFocus && document.contains( returnFocus ) ) returnFocus.focus(); root._calendarReturnFocus = null;
	}

	C.strokeName = strokeName;
	C.showWorkoutDetail = showWorkoutDetail;
	C.showEventDetail = showEventDetail;
	C.showGoalDetail = showGoalDetail;
	C.paceText = paceText;
	C.goalStatus = goalStatus;
	C.requestEventResult = requestEventResult;
	C.showPlannedWorkoutDetail = showPlannedWorkoutDetail;
	C.planField = planField;
	C.showPlanEditor = showPlanEditor;
	C.calendarPlanRequest = calendarPlanRequest;
	C.showRecurrenceEditor = showRecurrenceEditor;
	C.showCompletionCandidates = showCompletionCandidates;
	C.parsePlanResponse = parsePlanResponse;
	C.mutatePlan = mutatePlan;
	C.clipboardStatus = clipboardStatus;
	C.validDestination = validDestination;
	C.pastePlan = pastePlan;
	C.showClipboardDate = showClipboardDate;
	C.showMoveDate = showMoveDate;
	C.showDateActions = showDateActions;
	C.planContextMenu = planContextMenu;
	C.closeWorkoutDetail = closeWorkoutDetail;
} )( window.SwimLogCalendar = window.SwimLogCalendar || {} );
