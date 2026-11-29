( function ( C ) {
	'use strict';

	var isLand = C.isLand, workoutLabel = C.workoutLabel, unitPreferences = C.unitPreferences, numberText = C.numberText, distanceText = C.distanceText, landDistanceText = C.landDistanceText;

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
					Object.keys(row.values||{}).forEach(function(key){C.detailRow(list,healthLabels[key]||key,healthValue(row.values[key],root,category,key));});
                    C.detailRow(list,'Source',row.source);C.detailRow(list,'Time (UTC)',row.time_utc);C.detailRow(list,'Source-local time',row.source_local_time);
                    Object.keys(row.window||{}).forEach(function(key){C.detailRow(list,key.replace(/_/g,' '),row.window[key]);});
                    if(row.has_conflict)C.detailRow(list,'Data status','Conflicting readings at this instant; excluded from any future calculated mean until resolved.');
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
                C.detailRow(list,'Sleep period',Math.floor(minutes/60)+'h '+String(minutes%60).padStart(2,'0')+'m');
                C.detailRow(list,'Bedtime (Garmin local)',period.start_local ? period.start_local.replace('T',' ') : 'Unavailable');
                C.detailRow(list,'Wake time (Garmin local)',period.end_local.replace('T',' '));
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


	C.healthValue = healthValue;
	C.healthGroups = healthGroups;
	C.healthSummary = healthSummary;
	C.applyDayOverflow = applyDayOverflow;
	C.healthURL = healthURL;
	C.fetchHealth = fetchHealth;
	C.renderHealthDay = renderHealthDay;
	C.loadHealthDay = loadHealthDay;
	C.paintHealth = paintHealth;
	C.loadHealthRange = loadHealthRange;
} )( window.SwimLogCalendar = window.SwimLogCalendar || {} );
