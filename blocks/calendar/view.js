Warning: truncated output (original token count: 23862)
Total output lines: 798

( function () {
	'use strict';


	function isLand(type){return type==='running'||type==='walking'||type==='cycling';}
	    function workoutLabel(type){return {pool:'Pool Swim',open_water:'Open Water',running:'🏃 Running',walking:'🚶 Walking',cycling:'🚴 Cycling'}[type]||'Recorded activity';}
	function unitPreferences(root){try{return JSON.parse(root.dataset.unitPreferences||'{}');}catch(error){return{};}}
	function numberText(value,decimals){return Number(value).toLocaleString(undefined,{maximumFractionDigits:decimals});}
	function distanceText(meters,type,root,course){
		if(meters===null||meters===undefined||!Number.isFinite(Number(meters)))return'';
		var value=Number(meters),prefs=unitPreferences(root),primary,secondary;
		if(isLand(type)){primary=prefs[type]==='mi'?'mi':'km';var factor=primary==='mi'?1609.344:1000,text=numberText(value/factor,2)+' '+primary;if(prefs.show_secondary){secondary=primary==='mi'?'km':'mi';text+=' ('+numberText(value/(secondary==='mi'?1609.344:1000),2)+' '+secondary+')';}return text;}
		primary=type==='pool'&&course==='yd'?'yd':'m';if(primary==='yd')value/=0.9144;return numberText(value,0)+' '+primary;
	}
	function landDistanceText(workouts,root){
		return ['running','walking','cycling'].map(function(type){var rows=workouts.filter(function(row){return row.workout_type===type;});if(!rows.length)return '';var known=rows.filter(function(row){return row.total_distance_m!==null&&row.total_distance_m!==undefined;});return ' · '+(type==='running'?'Running: ':type==='walking'?'Walking: ':'Cycling: ')+(known.length?distanceText(known.reduce(function(total,row){return total+Number(row.total_distance_m);},0),type,root):'distance unavailable');}).join('');
    }
    var healthCategories = { weight: ['⚖', 'Weight'], body_composition: ['◈', 'Body composition'], blood_pressure: ['♥', 'Blood pressure'], spo2: ['O₂', 'SpO₂'] };
    var healthLabels = { weight: 'Weight', bmi: 'BMI', body_fat: 'Body fat', body_water: 'Body water', bone_mass: 'Bone mass', muscle_mass: 'Muscle mass', systolic: 'Systolic', diastolic: 'Diastolic', pulse: 'Pulse', spo2: 'SpO₂', average: 'Garmin average SpO₂', lowest: 'Garmin minimum SpO₂', latest: 'Latest SpO₂', sleep_average: 'Garmin sleep average SpO₂', next_sleep_average: 'Garmin next-sleep average SpO₂', seven_day_average: 'Garmin seven-day baseline SpO₂' };
	function healthValue(value,root,category,key) {
        if (!value || value.value === null || value.value === undefined || value.value === '' || !Number.isFinite(Number(value.value))) return '';
		var amount=Number(value.value),unit=value.unit,prefs=unitPreferences(root),mass=(category==='weight'&&key==='weight')||(category==='body_composition'&&['weight','bone_mass','muscle_mass'].indexOf(key)!==-1);
		if(mass&&unit==='kg'){var primary=prefs.weight==='lb'?'lb':'kg';amount=amount*(primary==='lb'?2.2046226218:1);var result=numberText(amount,1)+' '+primary;if(prefs.show_secondary){var secondary=primary==='lb'?'kg':'lb';result+=' ('+numberText(Number(value.value)*(secondary==='lb'?2.2046226218:1),1)+' '+secondary+')';}return result;}
		return numberText(amount,3) + (unit === '%' ? '%' : ' ' + unit);
    }
    function healthGroups(day) {
        var groups = {};
        ['reports','readings','aggregates'].forEach(function(role) {
            ((day && day[role]) || []).forEach(function(row) {
                if (!healthCategories[row.category]) return;
                if (!groups[row.category]) groups[row.category] = {reports:[],readings:[],aggregates:[]};
                groups[row.category][role].push(row);
            });
        });
        return groups;
    }
	function healthSummary(category, group, root) {
        if (category === 'spo2') {
            var report = group.reports.find(function(row){return row.values && row.values.average;});
			if (report) return 'Garmin average ' + healthValue(report.values.average,root,category,'average');
        }
        var reading = group.readings[group.readings.length - 1];
        if (reading && reading.values) {
            if (category === 'blood_pressure' && reading.values.systolic && reading.values.diastolic) return reading.values.systolic.value + '/' + reading.values.diastolic.value + ' mmHg';
            var key = Object.keys(reading.values)[0];
			return (healthLabels[key] || key) + ' ' + healthValue(reading.values[key],root,category,key);
        }
        return 'Provider summaries';
    }
    function applyDayOverflow(root) {
        root.querySelectorAll('.swimlog-calendar-grid .swimlog-calendar-day, [data-calendar-agenda] .swimlog-calendar-agenda-day').forEach(function(cell){
            var old = cell.querySelector('[data-calendar-overflow]');
            if (old) old.remove();
            var items = Array.prototype.filter.call(cell.children,function(child){return child.classList.contains('swimlog-calendar-item');});
            items.forEach(function(child){child.hidden=false;child.removeAttribute('data-calendar-overflow-hidden');});
            if (!cell.getClientRects().length) return;
            var budget = cell.classList.contains('swimlog-calendar-agenda-day') ? 200 : 180, used = 0, hidden = 0;
            items.forEach(function(child){
                var height = child.getBoundingClientRect().height + 12;
                if (hidden || used + height > budget) {child.hidden=true;child.dataset.calendarOverflowHidden='1';hidden++;}
                else used += height;
            });
            if (hidden) {
                var more = document.createElement('button'); more.type='button';more.className='swimlog-calendar-more';more.dataset.calendarOverflow='1';more.dataset.calendarDay=cell.dataset.date;more.textContent='…';
                more.setAttribute('aria-label','Show all items for '+cell.dataset.date+' ('+hidden+' more)');more.setAttribute('aria-haspopup','dialog');cell.appendChild(more);
            }
        });
    }
    function healthURL(root,start,end) {
        var url=new URL(root.dataset.restUrl,window.location.origin);url.pathname=url.pathname.replace(/\/$/,'')+'/measurements';url.search='';
        url.searchParams.set('start',start);url.searchParams.set('end',end);if(root.dataset.user)url.searchParams.set('user',root.dataset.user);return url;
    }
    function fetchHealth(root,start,end,signal) {
        return fetch(healthURL(root,start,end).toString(),{credentials:'same-origin',signal:signal,headers:{'X-WP-Nonce':(window.wpApiSettings&&window.wpApiSettings.nonce)||''}})
            .then(function(response){if(!response.ok)throw new Error('health');return response.json();})
            .then(function(data){if(!data || !Array.isArray(data.days) || !data.range || data.range.start!==start || data.range.end!==end)throw new Error('health');return data;});
    }
    function renderHealthDay(root,state) {
        if(root._calendarDayView!==state || root.dataset.healthEnabled!=='1')return;
        var old=state.content.querySelector('[data-calendar-health-details]');
        if(old && old.contains(document.activeElement))state.dialog.querySelector('[data-calendar-day-close]').focus({preventScroll:true});
        if(old)old.remove();
        var section=document.createElement('section');section.dataset.calendarHealthDetails='1';section.className='swimlog-calendar-health-details';
        var title=document.createElement('h3');title.textContent='Private measurements';section.appendChild(title);state.content.appendChild(section);
        var data=state.healthData || root._healthData, covered=data&&data.range&&state.date>=data.range.start&&state.date<=data.range.end;
        if(!covered) {
            var message=document.createElement('p');message.setAttribute('role','status');message.textContent=(state.healthError||root._healthError)?'Unable to load private measurements. Workouts remain available.':'Loading private measurements…';section.appendChild(message);
            if(state.healthError||root._healthError){var retry=document.createElement('button');retry.type='button';retry.className='swimlog-calendar-button';retry.textContent='Retry measurements';retry.addEventListener('click',function(){state.healthError=false;root._healthError=false;loadHealthDay(root,state,true);});section.appendChild(retry);}
            return;
        }
        var day=data.days.find(function(row){return row.date===state.date;}), groups=healthGroups(day);
        if(!Object.keys(groups).length && !(day&&day.sleep_periods&&day.sleep_periods.length)){var empty=document.createElement('p');empty.textContent='No private measurements for this day.';section.appendChild(empty);}
        Object.keys(healthCategories).forEach(function(category){
            var group=groups[category];if(!group)return;
            var heading=document.createElement('h4');heading.textContent=healthCategories[category][1]+' · '+(group.readings.length ? group.readings.length+' imported reading'+(group.readings.length===1?'':'s') : (group.reports.length ? 'Garmin summary' : 'Imported aggregates'));section.appendChild(heading);
            ['reports','readings','aggregates'].forEach(function(role){
                group[role].forEach(function(row){
                    var article=document.createElement('article');article.className='swimlog-calendar-measurement-record';
                    var label=document.createElement('p');label.textContent=role==='reports'?'Garmin-reported summary':(row.role==='calculated_mean'?'Calculated mean of imported readings':(row.role==='sample'?'Recorded measurement':row.role==='hourly_average'?'Hourly average':'Sleep average'));article.appendChild(label);
                    var list=document.createElement('dl');list.className='swimlog-calendar-detail-list';
					Object.keys(row.values||{}).forEach(function(key){detailRow(list,healthLabels[key]||key,healthValue(row.values[key],root,category,key));});
                    detailRow(list,'Source',row.source);detailRow(list,'Time (UTC)',row.time_utc);detailRow(list,'Source-local time',row.source_local_time);
                    Object.keys(row.window||{}).forEach(function(key){detailRow(list,key.replace(/_/g,' '),row.window[key]);});
                    if(row.has_conflict)detailRow(list,'Data status','Conflicting readings at this instant; excluded from any future calculated mean until resolved.');
                    article.appendChild(list);section.appendChild(article);
                });
            });
        });
        var periods=(day&&day.sleep_periods)||[];
        if(periods.length){
            var sleepHeading=document.createElement('h4');sleepHeading.textContent='Sleep period';section.appendChild(sleepHeading);
            var note=document.createElement('p');note.textContent='Elapsed time between Garmin sleep boundaries; may include time awake. Shown on the local wake-up date.';section.appendChild(note);
            periods.forEach(function(period){
                var minutes=Math.floor(Number(period.duration_seconds)/60);
                if(!Number.isFinite(minutes)||minutes<0)return;
                var list=document.createElement('dl');list.className='swimlog-calendar-detail-list';list.dataset.calendarSleepPeriod='1';
                detailRow(list,'Sleep period',Math.floor(minutes/60)+'h '+String(minutes%60).padStart(2,'0')+'m');
                detailRow(list,'Bedtime (Garmin local)',period.start_local ? period.start_local.replace('T',' ') : 'Unavailable');
                detailRow(list,'Wake time (Garmin local)',period.end_local.replace('T',' '));
                section.appendChild(list);
            });
        } else if(groups.spo2&&groups.spo2.reports.length) {
            var unavailable=document.createElement('p');unavailable.textContent='Sleep period unavailable: complete, valid sleep boundaries for this wake-up date were not available.';section.appendChild(unavailable);
        }
        if(data.invalid_records){var warning=document.createElement('p');warning.textContent='Some stored records could not be displayed because their format was invalid.';section.appendChild(warning);}
    }
    function loadHealthDay(root,state,force) {
        if(root.dataset.healthEnabled!=='1')return;
        if(!force && root._healthData && state.date>=root._healthData.range.start && state.date<=root._healthData.range.end){renderHealthDay(root,state);return;}
        renderHealthDay(root,state);
        if(!force && root._healthPromise){root._healthPromise.then(function(){if(root._calendarDayView===state)renderHealthDay(root,state);});return;}
        if(!force && root._healthError)return;
        if(state.healthRequest)state.healthRequest.abort();state.healthRequest=new AbortController();
        fetchHealth(root,state.date,state.date,state.healthRequest.signal).then(function(data){if(root._calendarDayView!==state)return;state.healthData=data;state.healthError=false;renderHealthDay(root,state);})
            .catch(function(error){if(root._calendarDayView!==state||error.name==='AbortError')return;state.healthError=true;renderHealthDay(root,state);});
    }
    function paintHealth(root) {
        root.querySelectorAll('[data-calendar-measurement]').forEach(function(node){node.remove();});
        (root._healthData&&root._healthData.days||[]).forEach(function(day){
            var groups=healthGroups(day);
            root.querySelectorAll('.swimlog-calendar-grid [data-date], [data-calendar-agenda] [data-date]').forEach(function(cell){
                if(cell.dataset.date!==day.date)return;
                Object.keys(healthCategories).forEach(function(category){var group=groups[category];if(!group)return;
                    var button=document.createElement('button');button.type='button';button.className='swimlog-calendar-item swimlog-calendar-measurement';button.dataset.calendarMeasurement=category;button.dataset.calendarDay=day.date;button.setAttribute('aria-haspopup','dialog');
					button.textContent=healthCategories[category][0]+' '+healthCategories[category][1]+' · '+healthSummary(category,group,root);cell.appendChild(button);
                });
            });
        });
        applyDayOverflow(root);
    }
    function loadHealthRange(root) {
        applyDayOverflow(root);
        if(root.dataset.healthEnabled!=='1')return;
        var cells=root.querySelectorAll('.swimlog-calendar-grid .swimlog-calendar-day[data-date]');if(!cells.length)return;
        var start=cells[0].dataset.date,end=cells[cells.length-1].dataset.date;
        if(root._healthRequest)root._healthRequest.abort();root._healthRequest=new AbortController();
        var seq=(root._healthSeq||0)+1;root._healthSeq=seq;root._healthData=null;root._healthError=false;
        var status=root.querySelector('[data-calendar-health-status]');
        if(!status){status=document.createElement('div');status.dataset.calendarHealthStatus='1';status.setAttribute('role','status');root.querySelector('.swimlog-calendar-status').after(status);}
        status.textContent='Loading private measurements…';
        root._healthPromise=fetchHealth(root,start,end,root._healthRequest.signal).then(function(data){if(root._healthSeq!==seq)return;root._healthData=data;status.textContent='';paintHealth(root);if(root._calendarDayView)renderHealthDay(root,root._calendarDayView);})
            .catch(function(error){if(root._healthSeq!==seq||error.name==='AbortError')return;root._healthError=true;status.textContent='Private measurements could not be loaded. Open a day to retry; workouts remain available.';if(root._calendarDayView)renderHealthDay(root,root._calendarDayView);})
            .finally(function(){if(root._healthSeq===seq)root._healthPromise=null;});
    }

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
		var interactive = workout || plannedWorkout || calendarEvent, div = document.createElement( interactive ? 'button' : 'div' ); div.className = 'swimlog-calendar-item ' + className; if ( workout && !isLand( workout.workout_type ) && workout.matched_to_plan ) div.classList.add( 'is-matched-to-plan' );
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
		closeWorkoutDetail( root, false );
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
		var events = ( data.events || [] ).filter( function ( row ) { return ro…11862 tokens truncated…set.siteToday || ''; input.value = plan.planned_date >= input.min ? plan.planned_date : input.min; label.appendChild( input ); form.appendChild( label );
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
			cell.className = 'swimlog-calendar-day swimlog-calendar-week-day'; cell.setAttribute( 'role', 'gridcell' ); cell.dataset.date = key;
			var heading = dayButton( key, date.toLocaleDateString( undefined, { weekday: 'short', month: 'short', day: 'numeric' } ) ); cell.appendChild( heading ); var planButton = planDateButton( key, root ); if ( planButton ) cell.appendChild( planButton );
			( byDate[ key ] || [] ).forEach( function ( child ) { cell.appendChild( child ); } ); grid.appendChild( cell );
		}
		var duplicate = document.createElement( 'button' ); duplicate.type = 'button'; duplicate.className = 'swimlog-calendar-button swimlog-calendar-duplicate-week'; duplicate.dataset.calendarDuplicateWeek = dateKey( start ); duplicate.textContent = 'Duplicate Week'; grid.appendChild( duplicate );
		var summary = ( data.weeks || [] )[0];
		if ( summary ) {
			var totals = document.createElement( 'div' ); totals.className = 'swimlog-calendar-week-summary';
			totals.textContent = summary.workout_count + ' swims · ' + Math.round( summary.distance_m || 0 ).toLocaleString() + ' m swimming' + (summary.running_count?' · Running: '+(summary.running_distance_samples?distanceText(summary.running_distance_m,'running',root):'distance unavailable'):'') + (summary.walking_count?' · Walking: '+(summary.walking_distance_samples?distanceText(summary.walking_distance_m,'walking',root):'distance unavailable'):'') + ' · ' + duration( summary.active_time_ms || 0 ) + ' recorded time · ' + ( summary.planned_workout_count || 0 ) + ' planned · ' + Math.round( summary.planned_distance_m || 0 ).toLocaleString() + ' m planned · ' + ( summary.completed_planned_workout_count || 0 ) + ' matched plans';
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
	document.addEventListener( 'DOMContentLoaded', function () { document.querySelectorAll( '[data-swimlog-calendar="1"]' ).forEach( init ); } );
} )();

