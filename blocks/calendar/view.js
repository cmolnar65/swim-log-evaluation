( function () {
	'use strict';


	function isLand(type){return ['running','walking','cycling','hiking','indoor_rowing'].indexOf(type)!==-1;}
	    function workoutLabel(type){return {pool:'Pool Swim',open_water:'Open Water',running:'🏃 Running',walking:'🚶 Walking',cycling:'🚴 Cycling',hiking:'🥾 Hiking',indoor_rowing:'🚣 Indoor Rowing'}[type]||'Recorded activity';}
	function unitPreferences(root){try{return JSON.parse(root.dataset.unitPreferences||'{}');}catch(error){return{};}}
	function numberText(value,decimals){return Number(value).toLocaleString(undefined,{maximumFractionDigits:decimals});}
	function distanceText(meters,type,root,course){
		if(meters===null||meters===undefined||!Number.isFinite(Number(meters)))return'';
		var value=Number(meters),prefs=unitPreferences(root),primary,secondary;
		if(isLand(type)){primary=prefs[type]==='mi'?'mi':(prefs[type]==='m'?'m':'km');var factor=primary==='mi'?1609.344:(primary==='m'?1:1000),text=numberText(value/factor,primary==='m'?0:2)+' '+primary;if(prefs.show_secondary){secondary=primary==='mi'?'km':(primary==='m'?'km':'mi');text+=' ('+numberText(value/(secondary==='mi'?1609.344:1000),2)+' '+secondary+')';}return text;}
		primary=type==='pool'&&course==='yd'?'yd':'m';if(primary==='yd')value/=0.9144;return numberText(value,0)+' '+primary;
	}
	function landDistanceText(workouts,root){
		return ['running','walking','cycling','hiking','indoor_rowing'].map(function(type){var rows=workouts.filter(function(row){return row.workout_type===type;});if(!rows.length)return '';var known=rows.filter(function(row){return row.total_distance_m!==null&&row.total_distance_m!==undefined;});return ' · '+(type==='running'?'Running: ':type==='walking'?'Walking: ':type==='cycling'?'Cycling: ':type==='hiking'?'Hiking: ':'Indoor Rowing: ')+(known.length?distanceText(known.reduce(function(total,row){return total+Number(row.total_distance_m);},0),type,root):'distance unavailable');}).join('');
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
		closeDayView( root, false ); closeWorkoutDetail( root, false );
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
		detailRow( list, 'Type', plan.workout_type === 'open_water' ? 'Open Water' : 'Pool Swim' );
		if ( plan.planned_distance_m !== null ) detailRow( list, 'Planned distance', distanceText( plan.planned_distance_m, plan.workout_type, root, plan.pool_course ) );
		if ( Number( plan.planned_duration_ms || 0 ) > 0 ) detailRow( list, 'Planned duration', duration( plan.planned_duration_ms ) );
		if ( plan.workout_type !== 'open_water' ) { if ( plan.pool_length_m !== null ) detailRow( list, 'Pool length', distanceText( plan.pool_length_m, 'pool', root, plan.pool_course ) ); detailRow( list, 'Course', plan.pool_course ); detailRow( list, 'Primary stroke', strokeName( plan.primary_stroke ) ); }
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
		var typeLabel = document.createElement( 'label' ); typeLabel.className = 'swimlog-calendar-plan-field'; typeLabel.appendChild( document.createTextNode( 'Workout type' ) ); var select = document.createElement( 'select' ); select.name = 'workout_type'; [ [ 'pool', 'Pool Swim' ], [ 'open_water', 'Open Water' ] ].forEach( function ( option ) { var node = document.createElement( 'option' ); node.value = option[0]; node.textContent = option[1]; if ( plan && plan.workout_type === option[0] ) node.selected = true; select.appendChild( node ); } ); typeLabel.appendChild( select ); form.appendChild( typeLabel );
		planField( form, 'Planned distance (m)', 'planned_distance_m', 'number', plan ? plan.planned_distance_m : '' ); planField( form, 'Planned duration (minutes)', 'planned_duration_minutes', 'number', plan && plan.planned_duration_ms ? Math.round( plan.planned_duration_ms / 60000 ) : '' );
		planField( form, 'Pool length (m)', 'pool_length_m', 'number', plan ? plan.pool_length_m : '' ); var courseLabel = document.createElement( 'label' ); courseLabel.className = 'swimlog-calendar-plan-field'; courseLabel.appendChild( document.createTextNode( 'Pool course' ) ); var course = document.createElement( 'select' ); course.name = 'pool_course'; [ [ '', 'Select course (optional)' ], [ 'm', 'Meters' ], [ 'yd', 'Yards' ] ].forEach( function ( option ) { var choice = document.createElement( 'option' ); choice.value = option[0]; choice.textContent = option[1]; choice.selected = option[0] === ( plan && plan.pool_course || '' ); course.appendChild( choice ); } ); courseLabel.appendChild( course ); form.appendChild( courseLabel );
		var strokeLabel = document.createElement( 'label' ); strokeLabel.className = 'swimlog-calendar-plan-field'; strokeLabel.appendChild( document.createTextNode( 'Primary stroke' ) ); var stroke = document.createElement( 'select' ); stroke.name = 'primary_stroke'; [ [ '', 'Select stroke (optional)' ], [ 'FR', 'Freestyle' ], [ 'BACK', 'Backstroke' ], [ 'BR', 'Breaststroke' ], [ 'FLY', 'Butterfly' ], [ 'IM', 'Individual medley' ], [ 'MIXED', 'Mixed' ] ].forEach( function ( option ) { var choice = document.createElement( 'option' ); choice.value = option[0]; choice.textContent = option[1]; choice.selected = option[0] === ( plan && plan.primary_stroke || '' ); stroke.appendChild( choice ); } ); strokeLabel.appendChild( stroke ); form.appendChild( strokeLabel );
		function updatePoolFields() { var isPool = select.value === 'pool'; form.querySelector( '[name="pool_length_m"]' ).disabled = ! isPool; course.disabled = ! isPool; } select.addEventListener( 'change', updatePoolFields ); updatePoolFields();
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
			.then( function () { closeWorkoutDetail( root ); var focus = new Date( root.dataset.focusDate + 'T12:00:00' ); if ( ( root.dataset.view || 'month' ) === 'week' ) return loadWeek( root, focus ); return loadMonth( root, new Date( focus.getFullYear(), focus.getMonth(), 1 ) ); } )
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
	document.addEventListener( 'DOMContentLoaded', function () { document.querySelectorAll( '[data-swimlog-calendar="1"]' ).forEach( init ); } );
} )();

