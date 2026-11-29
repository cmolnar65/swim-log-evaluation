( function ( C ) {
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

	C.isLand = isLand;
	C.workoutLabel = workoutLabel;
	C.unitPreferences = unitPreferences;
	C.numberText = numberText;
	C.distanceText = distanceText;
	C.landDistanceText = landDistanceText;
} )( window.SwimLogCalendar = window.SwimLogCalendar || {} );
