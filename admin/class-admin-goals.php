<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Owner-scoped goal creation, listing and progress display. */
final class Admin_Goals {
	private static $text_import_preview = null;
	private static $text_import_error = '';
	private static $text_import_value = '';

	public static function handle_actions() {
		if ( empty( $_POST['swimlog_goal_action'] ) ) return;
		if ( ! current_user_can( 'swimlog_manage_own_workouts' ) ) wp_die( esc_html__( 'You do not have permission to manage goals.', 'chriss-swim-training-progress-evaluation' ) );
		$action = sanitize_key( wp_unslash( $_POST['swimlog_goal_action'] ) );
		$text_actions = array( 'text_preview', 'text_import' );
		check_admin_referer( in_array( $action, $text_actions, true ) ? 'swimlog_goal_text_import' : 'swimlog_goal_action' );
		$user_id = Admin_UI::selected_user_id();
		if ( $user_id !== get_current_user_id() && ! current_user_can( 'swimlog_manage_all_users' ) ) wp_die( esc_html__( 'You cannot manage goals for this swimmer.', 'chriss-swim-training-progress-evaluation' ) );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';
		if ( 'create' === $action ) {
			$input = isset( $_POST['goal'] ) && is_array( $_POST['goal'] ) ? map_deep( wp_unslash( $_POST['goal'] ), 'sanitize_text_field' ) : array();
			if ( 'single_performance' === ( $input['goal_type'] ?? '' ) ) {
				$input['target_pace_ms'] = self::parse_pace( $input['target_pace'] ?? '' );
				$input['start_date'] = wp_date( 'Y-m-d', null, wp_timezone() );
			}
			$result = Swim_Goals::create( $user_id, $input );
			$redirect = Admin_UI::url( array( 'page' => 'swimlog-goals', 'goal_result' => is_wp_error( $result ) ? 'error' : 'created' ), $user_id );
			if ( is_wp_error( $result ) ) $redirect = add_query_arg( 'goal_error', rawurlencode( $result->get_error_message() ), $redirect );
			wp_safe_redirect( $redirect );
			exit;
		}
		if ( 'update' === $action ) {
			$goal_id = isset( $_POST['goal_id'] ) ? absint( wp_unslash( $_POST['goal_id'] ) ) : 0;
			$input = isset( $_POST['goal'] ) && is_array( $_POST['goal'] ) ? map_deep( wp_unslash( $_POST['goal'] ), 'sanitize_text_field' ) : array();
			if ( 'single_performance' === ( $input['goal_type'] ?? '' ) ) {
				$input['target_pace_ms'] = self::parse_pace( $input['target_pace'] ?? '' );
				$input['start_date'] = wp_date( 'Y-m-d', null, wp_timezone() );
			}
			if ( isset( $input['target_duration'] ) ) {
				if ( '' === trim( (string) $input['target_duration'] ) ) unset( $input['target_duration_ms'] );
				else $input['target_duration_ms'] = self::parse_goal_duration( $input['target_duration'] );
			}
			$result = Swim_Goals::update_for_user( $goal_id, $user_id, $input );
			$redirect = Admin_UI::url( array( 'page' => 'swimlog-goals', 'goal_result' => is_wp_error( $result ) ? 'error' : 'updated' ), $user_id );
			if ( is_wp_error( $result ) ) $redirect = add_query_arg( 'goal_error', rawurlencode( $result->get_error_message() ), $redirect );
			wp_safe_redirect( $redirect );
			exit;
		}
		if ( in_array( $action, $text_actions, true ) ) {
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-unit-preferences.php';
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-goal-text-importer.php';
			self::$text_import_value = isset( $_POST['goal_text'] ) && is_string( $_POST['goal_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['goal_text'] ) ) : '';
			$prefs = Unit_Preferences::get( $user_id );
			$parsed = Goal_Text_Importer::parse( self::$text_import_value, $prefs['swim_course'] ?? 'm' );
			if ( is_wp_error( $parsed ) ) { self::$text_import_error = $parsed->get_error_message(); return; }
			self::$text_import_preview = $parsed;
			if ( 'text_preview' === $action ) return;
			if ( false === Database::write( 'query', 'START TRANSACTION' ) ) { self::$text_import_error = __( 'The goals could not be saved. Try again.', 'chriss-swim-training-progress-evaluation' ); return; }
			foreach ( $parsed as $goal_input ) {
				$created = Swim_Goals::create( $user_id, $goal_input );
				if ( is_wp_error( $created ) ) {
					Database::write( 'query', 'ROLLBACK' );
					/* translators: %s: reason the batch could not be saved. */
					self::$text_import_error = sprintf( __( 'No goals were saved. %s', 'chriss-swim-training-progress-evaluation' ), $created->get_error_message() );
					return;
				}
			}
			if ( false === Database::write( 'query', 'COMMIT' ) ) { Database::write( 'query', 'ROLLBACK' ); self::$text_import_error = __( 'The goals could not be saved. Try again.', 'chriss-swim-training-progress-evaluation' ); return; }
			wp_safe_redirect( Admin_UI::url( array( 'page' => 'swimlog-goals', 'goal_result' => 'imported', 'goal_count' => count( $parsed ) ), $user_id ) );
			exit;
		}
		if ( 'delete' === $action ) {
			$goal_id = isset( $_POST['goal_id'] ) ? absint( wp_unslash( $_POST['goal_id'] ) ) : 0;
			$deleted = Swim_Goals::delete_for_user( $goal_id, $user_id );
			wp_safe_redirect( Admin_UI::url( array( 'page' => 'swimlog-goals', 'goal_result' => $deleted ? 'deleted' : 'error' ), $user_id ) );
			exit;
		}
	}

	public static function page() {
		if ( ! current_user_can( 'swimlog_manage_own_workouts' ) ) wp_die( esc_html__( 'You do not have permission to manage goals.', 'chriss-swim-training-progress-evaluation' ) );
		$user_id = Admin_UI::selected_user_id();
		if ( $user_id !== get_current_user_id() && ! current_user_can( 'swimlog_manage_all_users' ) ) wp_die( esc_html__( 'You cannot manage goals for this swimmer.', 'chriss-swim-training-progress-evaluation' ) );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-evaluator.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-unit-preferences.php';
		$goals = Swim_Goals::list_for_user( $user_id );
		$prefs = Unit_Preferences::get( $user_id );
		$default_unit = in_array( $prefs['swim_course'] ?? 'm', array( 'm', 'yd' ), true ) ? $prefs['swim_course'] : 'm';
		$week_start = new \DateTimeImmutable( 'monday this week', wp_timezone() );
		$week_end = $week_start->modify( '+6 days' );
		Admin_UI::swimmer_selector( $user_id, 'swimlog-goals' );
		?>
		<div class="wrap swimlog-admin swimlog-goals">
			<h1><?php esc_html_e( 'Goals', 'chriss-swim-training-progress-evaluation' ); ?></h1><?php Admin_UI::workspace_tabs( 'analytics', 'swimlog-goals' ); ?>
			<?php self::notices(); ?>
			<p><?php esc_html_e( 'Set private swimming goals and track progress from recorded workouts. Pace goals use evaluated performances for the exact distance and course. Distance goals total recorded pool and open-water swimming within the inclusive dates.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<nav class="swimlog-goal-nav" aria-label="<?php esc_attr_e( 'Goals navigation', 'chriss-swim-training-progress-evaluation' ); ?>"><a class="button" href="#swimlog-set-goal"><?php esc_html_e( 'Set Goal', 'chriss-swim-training-progress-evaluation' ); ?></a> <a class="button" href="#swimlog-list-goals"><?php esc_html_e( 'List Goals', 'chriss-swim-training-progress-evaluation' ); ?></a></nav>
			<h2 id="swimlog-set-goal"><?php esc_html_e( 'Set Goal', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<section class="swimlog-settings-section" aria-labelledby="swimlog-goal-text-import-title">
				<h3 id="swimlog-goal-text-import-title"><?php esc_html_e( 'Import goals from text', 'chriss-swim-training-progress-evaluation' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Paste one goal per line. A month heading applies to following lines; explicit “between” dates apply to that goal. Phrases such as “in a single workout” and “in one workout” mark a single-workout goal. Review the parsed type before saving; single-workout goals do not receive partial progress.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<form method="post"><?php wp_nonce_field( 'swimlog_goal_text_import' ); ?><?php Admin_UI::context_fields( $user_id ); ?><label class="screen-reader-text" for="swimlog-goal-text"><?php esc_html_e( 'Goal text', 'chriss-swim-training-progress-evaluation' ); ?></label><textarea class="large-text code" rows="10" id="swimlog-goal-text" name="goal_text" maxlength="20000" required><?php echo esc_textarea( self::$text_import_value ); ?></textarea><p><button type="submit" class="button" name="swimlog_goal_action" value="text_preview"><?php esc_html_e( 'Preview goals', 'chriss-swim-training-progress-evaluation' ); ?></button></p></form>
				<?php if ( is_array( self::$text_import_preview ) ) : ?>
					<h4><?php echo esc_html( sprintf( /* translators: %d: goals found in pasted text. */ __( '%d goals ready to import', 'chriss-swim-training-progress-evaluation' ), count( self::$text_import_preview ) ) ); ?></h4>
					<div class="swimlog-table-wrap" tabindex="0" role="group"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Goal text', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Goal type', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Target', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Date range', 'chriss-swim-training-progress-evaluation' ); ?></th></tr></thead><tbody>
					<?php foreach ( self::$text_import_preview as $preview ) : ?><tr><td><?php echo esc_html( $preview['title'] ); ?></td><td><?php echo esc_html( self::goal_type_label( $preview ) ); ?></td><td><?php echo esc_html( self::preview_target( $preview ) ); ?></td><td><?php echo esc_html( $preview['start_date'] . ' – ' . $preview['end_date'] ); ?></td></tr><?php endforeach; ?>
					</tbody></table></div>
					<form method="post"><?php wp_nonce_field( 'swimlog_goal_text_import' ); ?><?php Admin_UI::context_fields( $user_id ); ?><textarea class="screen-reader-text" name="goal_text"><?php echo esc_textarea( self::$text_import_value ); ?></textarea><button type="submit" class="button button-primary" name="swimlog_goal_action" value="text_import"><?php echo esc_html( sprintf( /* translators: %d: goals to create. */ __( 'Create %d goals', 'chriss-swim-training-progress-evaluation' ), count( self::$text_import_preview ) ) ); ?></button></form>
				<?php endif; ?>
			</section>
			<div class="swimlog-goal-forms">
				<section class="swimlog-settings-section"><h3><?php esc_html_e( 'One-time distance and pace', 'chriss-swim-training-progress-evaluation' ); ?></h3>
					<p class="description"><?php esc_html_e( 'A goal is achieved by one recorded evaluated swim at the selected distance and course, meeting or beating the target pace before the due date. Any stroke can qualify.', 'chriss-swim-training-progress-evaluation' ); ?></p>
					<form method="post"><?php wp_nonce_field( 'swimlog_goal_action' ); ?><?php Admin_UI::context_fields( $user_id ); ?><input type="hidden" name="swimlog_goal_action" value="create"><input type="hidden" name="goal[goal_type]" value="single_performance">
						<table class="form-table" role="presentation"><tbody>
							<tr><th><label for="swimlog-goal-performance-title"><?php esc_html_e( 'Goal name (optional)', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input class="regular-text" id="swimlog-goal-performance-title" name="goal[title]" type="text" maxlength="191"></td></tr>
							<tr><th><label for="swimlog-goal-performance-course"><?php esc_html_e( 'Course', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><?php self::course_select( 'goal[course_unit]', 'swimlog-goal-performance-course', $default_unit ); ?><p class="description"><?php esc_html_e( 'Meters and yards remain separate. A performance in the other course does not qualify.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
							<tr><th><label for="swimlog-goal-performance-distance"><?php esc_html_e( 'Distance', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><select required id="swimlog-goal-performance-distance" name="goal[target_distance_value]"><?php foreach ( Evaluator::DISTANCES as $distance ) : ?><option value="<?php echo esc_attr( $distance ); ?>"><?php echo esc_html( $distance ); ?></option><?php endforeach; ?></select></td></tr>
							<tr><th><label for="swimlog-goal-performance-pace"><?php esc_html_e( 'Target pace per 100', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-performance-pace" name="goal[target_pace]" type="text" inputmode="decimal" pattern="[0-9]{1,3}:[0-5][0-9](\.[0-9]{1,2})?" placeholder="2:00 or 2:00.50"><p class="description"><?php esc_html_e( 'Enter minutes:seconds per 100 meters or yards, according to the selected course.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
							<tr><th><label for="swimlog-goal-performance-due"><?php esc_html_e( 'Do it by', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-performance-due" name="goal[end_date]" type="date" min="<?php echo esc_attr( wp_date( 'Y-m-d', null, wp_timezone() ) ); ?>" value="<?php echo esc_attr( wp_date( 'Y-m-d', null, wp_timezone() ) ); ?>"></td></tr>
						</tbody></table><?php submit_button( __( 'Set Pace Goal', 'chriss-swim-training-progress-evaluation' ) ); ?>
					</form>
				</section>
				<section class="swimlog-settings-section"><h3><?php esc_html_e( 'Swimming distance over a date range', 'chriss-swim-training-progress-evaluation' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Pool and open-water swims both count. Swimming is totaled in canonical meters; the selected meter or yard unit controls goal entry and display. Check Single Workout to require one swim to meet the full target; until one swim qualifies, progress remains at zero and the goal stays not started. Otherwise swims accumulate across the date range.', 'chriss-swim-training-progress-evaluation' ); ?></p>
					<form method="post"><?php wp_nonce_field( 'swimlog_goal_action' ); ?><?php Admin_UI::context_fields( $user_id ); ?><input type="hidden" name="swimlog_goal_action" value="create"><input type="hidden" name="goal[goal_type]" value="period_distance">
						<table class="form-table" role="presentation"><tbody>
							<tr><th><label for="swimlog-goal-distance-title"><?php esc_html_e( 'Goal name (optional)', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input class="regular-text" id="swimlog-goal-distance-title" name="goal[title]" type="text" maxlength="191"></td></tr>
							<tr><th><label for="swimlog-goal-distance-target"><?php esc_html_e( 'Target distance', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-distance-target" name="goal[target_distance]" type="number" min="0.001" max="100000000" step="0.001"> <?php self::course_select( 'goal[course_unit]', 'swimlog-goal-distance-course', $default_unit ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Goal condition', 'chriss-swim-training-progress-evaluation' ); ?></th><td><label for="swimlog-goal-single-workout"><input id="swimlog-goal-single-workout" name="goal[single_workout]" type="checkbox" value="1"> <?php esc_html_e( 'Single Workout', 'chriss-swim-training-progress-evaluation' ); ?></label><p class="description"><?php esc_html_e( 'When checked, one pool or open-water swim must reach the target within the dates. Progress shows the longest single swim until achieved.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
							<tr><th><label for="swimlog-goal-distance-start"><?php esc_html_e( 'First day', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-distance-start" name="goal[start_date]" type="date" value="<?php echo esc_attr( wp_date( 'Y-m-d', null, wp_timezone() ) ); ?>"></td></tr>
							<tr><th><label for="swimlog-goal-distance-end"><?php esc_html_e( 'Last day', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-distance-end" name="goal[end_date]" type="date" value="<?php echo esc_attr( wp_date( 'Y-m-d', null, wp_timezone() ) ); ?>"></td></tr>
						</tbody></table><?php submit_button( __( 'Set Distance Goal', 'chriss-swim-training-progress-evaluation' ) ); ?>
					</form>
				</section>
				<section class="swimlog-settings-section"><h3><?php esc_html_e( 'Recurring monthly distance', 'chriss-swim-training-progress-evaluation' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Each calendar month is evaluated separately. Pool and open-water swim distances count; each achieved month is retained in the goal history.', 'chriss-swim-training-progress-evaluation' ); ?></p>
					<form method="post"><?php wp_nonce_field( 'swimlog_goal_action' ); ?><?php Admin_UI::context_fields( $user_id ); ?><input type="hidden" name="swimlog_goal_action" value="create"><input type="hidden" name="goal[goal_type]" value="monthly_distance">
						<table class="form-table" role="presentation"><tbody>
							<tr><th><label for="swimlog-goal-monthly-title"><?php esc_html_e( 'Goal name (optional)', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input class="regular-text" id="swimlog-goal-monthly-title" name="goal[title]" type="text" maxlength="191"></td></tr>
							<tr><th><label for="swimlog-goal-monthly-target"><?php esc_html_e( 'Target distance per month', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-monthly-target" name="goal[target_distance]" type="number" min="0.001" max="100000000" step="0.001"> <?php self::course_select( 'goal[course_unit]', 'swimlog-goal-monthly-course', $default_unit ); ?></td></tr>
							<tr><th><label for="swimlog-goal-monthly-start"><?php esc_html_e( 'First month', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-monthly-start" name="goal[start_month]" type="month" value="<?php echo esc_attr( wp_date( 'Y-m', null, wp_timezone() ) ); ?>"></td></tr>
							<tr><th><label for="swimlog-goal-monthly-end"><?php esc_html_e( 'Last month', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-monthly-end" name="goal[end_month]" type="month" value="<?php echo esc_attr( wp_date( 'Y-m', null, wp_timezone() ) ); ?>"><p class="description"><?php esc_html_e( 'A recurring goal can cover up to 120 months.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
						</tbody></table><?php submit_button( __( 'Set Monthly Goal', 'chriss-swim-training-progress-evaluation' ) ); ?>
					</form>
				</section>
				<section class="swimlog-settings-section"><h3><?php esc_html_e( 'Weekly swim frequency', 'chriss-swim-training-progress-evaluation' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Count distinct pool and open-water workout records in each Monday-through-Sunday week. Reconciled duplicate copies do not count twice. Each week is evaluated separately.', 'chriss-swim-training-progress-evaluation' ); ?></p>
					<form method="post"><?php wp_nonce_field( 'swimlog_goal_action' ); ?><?php Admin_UI::context_fields( $user_id ); ?><input type="hidden" name="swimlog_goal_action" value="create"><input type="hidden" name="goal[goal_type]" value="weekly_frequency">
						<table class="form-table" role="presentation"><tbody>
							<tr><th><label for="swimlog-goal-frequency-title"><?php esc_html_e( 'Goal name (optional)', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input class="regular-text" id="swimlog-goal-frequency-title" name="goal[title]" type="text" maxlength="191"></td></tr>
							<tr><th><label for="swimlog-goal-frequency-target"><?php esc_html_e( 'Swims per week', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-frequency-target" name="goal[frequency_per_week]" type="number" min="1" max="14" step="1"></td></tr>
							<tr><th><label for="swimlog-goal-frequency-start"><?php esc_html_e( 'First week (Monday)', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-frequency-start" name="goal[start_date]" type="date" value="<?php echo esc_attr( $week_start->format( 'Y-m-d' ) ); ?>"></td></tr>
							<tr><th><label for="swimlog-goal-frequency-end"><?php esc_html_e( 'Last week (Sunday)', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-frequency-end" name="goal[end_date]" type="date" value="<?php echo esc_attr( $week_end->format( 'Y-m-d' ) ); ?>"><p class="description"><?php esc_html_e( 'Choose complete weeks; frequency goals are limited to ten years.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
						</tbody></table><?php submit_button( __( 'Set Frequency Goal', 'chriss-swim-training-progress-evaluation' ) ); ?>
					</form>
				</section>
				<section class="swimlog-settings-section"><h3><?php esc_html_e( 'Personal-best improvement', 'chriss-swim-training-progress-evaluation' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Choose a distance, course, and stroke that already has an evaluated performance. The improvement target is measured against the fastest recorded time when this goal is created. Later qualifying performances are retained as an immutable achievement.', 'chriss-swim-training-progress-evaluation' ); ?></p>
					<form method="post"><?php wp_nonce_field( 'swimlog_goal_action' ); ?><?php Admin_UI::context_fields( $user_id ); ?><input type="hidden" name="swimlog_goal_action" value="create"><input type="hidden" name="goal[goal_type]" value="pb_improvement">
						<table class="form-table" role="presentation"><tbody>
							<tr><th><label for="swimlog-goal-pb-title"><?php esc_html_e( 'Goal name (optional)', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input class="regular-text" id="swimlog-goal-pb-title" name="goal[title]" type="text" maxlength="191"></td></tr>
							<tr><th><label for="swimlog-goal-pb-course"><?php esc_html_e( 'Course', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><?php self::course_select( 'goal[course_unit]', 'swimlog-goal-pb-course', $default_unit ); ?></td></tr>
							<tr><th><label for="swimlog-goal-pb-distance"><?php esc_html_e( 'Distance', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><select required id="swimlog-goal-pb-distance" name="goal[target_distance_value]"><?php foreach ( Evaluator::DISTANCES as $distance ) : ?><option value="<?php echo esc_attr( $distance ); ?>"><?php echo esc_html( $distance ); ?></option><?php endforeach; ?></select></td></tr>
							<tr><th><label for="swimlog-goal-pb-stroke"><?php esc_html_e( 'Stroke', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><select required id="swimlog-goal-pb-stroke" name="goal[stroke]"><?php foreach ( array( 'FR' => __( 'Freestyle', 'chriss-swim-training-progress-evaluation' ), 'BR' => __( 'Breaststroke', 'chriss-swim-training-progress-evaluation' ), 'BACK' => __( 'Backstroke', 'chriss-swim-training-progress-evaluation' ), 'FLY' => __( 'Butterfly', 'chriss-swim-training-progress-evaluation' ), 'MIXED' => __( 'Mixed', 'chriss-swim-training-progress-evaluation' ) ) as $stroke => $label ) : ?><option value="<?php echo esc_attr( $stroke ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
							<tr><th><label for="swimlog-goal-pb-improvement"><?php esc_html_e( 'Improvement target (seconds)', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-pb-improvement" name="goal[target_improvement_seconds]" type="number" min="0.01" max="3600" step="0.01"></td></tr>
							<tr><th><label for="swimlog-goal-pb-due"><?php esc_html_e( 'Do it by', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-goal-pb-due" name="goal[end_date]" type="date" min="<?php echo esc_attr( wp_date( 'Y-m-d', null, wp_timezone() ) ); ?>" value="<?php echo esc_attr( wp_date( 'Y-m-d', null, wp_timezone() ) ); ?>"></td></tr>
						</tbody></table><?php submit_button( __( 'Set PB Goal', 'chriss-swim-training-progress-evaluation' ) ); ?>
					</form>
				</section>
			</div>
			<h2 id="swimlog-list-goals"><?php esc_html_e( 'List Goals', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only goal selection for the edit form.
			$edit_goal_id = isset( $_GET['edit_goal'] ) ? absint( wp_unslash( $_GET['edit_goal'] ) ) : 0;
			$edit_goal = null;
			foreach ( $goals as $candidate ) if ( $edit_goal_id === (int) $candidate['id'] ) { $edit_goal = $candidate; break; }
			if ( $edit_goal ) self::edit_form( $edit_goal, $default_unit, $user_id );
			?>
			<?php if ( ! $goals ) : ?><p><?php esc_html_e( 'No goals have been set.', 'chriss-swim-training-progress-evaluation' ); ?></p><?php else : ?>
				<div class="swimlog-table-wrap" tabindex="0" role="group"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Goal', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Dates', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Target', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Progress', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Status', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Actions', 'chriss-swim-training-progress-evaluation' ); ?></th></tr></thead><tbody>
				<?php foreach ( $goals as $goal ) : ?><tr><td><strong><?php echo esc_html( $goal['title'] ); ?></strong><br><?php echo esc_html( self::goal_type_label( $goal ) ); ?></td><td><?php echo esc_html( self::date_range( $goal ) ); ?></td><td><?php echo esc_html( self::target_label( $goal ) ); ?></td><td><?php self::progress( $goal ); ?></td><td><?php echo esc_html( self::status_label( $goal['status'] ) ); ?><?php if ( 'achieved' === $goal['status'] && ! empty( $goal['completion_date'] ) ) : ?><br><small><?php echo esc_html( sprintf( /* translators: %s: goal completion date. */ __( 'Completed %s', 'chriss-swim-training-progress-evaluation' ), self::completion_date_label( $goal['completion_date'] ) ) ); ?></small><?php endif; ?></td><td><?php if ( 'achieved' !== $goal['status'] && empty( $goal['completion_date'] ) && empty( $goal['achievement_count'] ) ) : ?><a class="button" href="<?php echo esc_url( Admin_UI::url( array( 'page' => 'swimlog-goals', 'edit_goal' => $goal['id'] ), $user_id ) ); ?>#swimlog-list-goals"><?php esc_html_e( 'Edit', 'chriss-swim-training-progress-evaluation' ); ?></a> <?php endif; ?><form method="post"><?php wp_nonce_field( 'swimlog_goal_action' ); ?><?php Admin_UI::context_fields( $user_id ); ?><input type="hidden" name="swimlog_goal_action" value="delete"><input type="hidden" name="goal_id" value="<?php echo esc_attr( $goal['id'] ); ?>"><button class="button-link-delete" type="submit" onclick="return confirm('<?php echo esc_js( __( 'Delete this goal?', 'chriss-swim-training-progress-evaluation' ) ); ?>');"><?php esc_html_e( 'Delete', 'chriss-swim-training-progress-evaluation' ); ?></button></form></td></tr><?php endforeach; ?>
				</tbody></table></div>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function edit_form( $goal, $default_unit, $user_id ) {
		$type = $goal['goal_type'];
		$distance_types = array( Swim_Goals::PERIOD, Swim_Goals::SINGLE_WORKOUT, Swim_Goals::MONTHLY_DISTANCE, Swim_Goals::SINGLE_WORKOUT_PB );
		$duration_types = array( Swim_Goals::PERIOD_DURATION, Swim_Goals::SINGLE_DURATION );
		$has_course = in_array( $type, array( Swim_Goals::SINGLE, Swim_Goals::PERIOD, Swim_Goals::SINGLE_WORKOUT, Swim_Goals::MONTHLY_DISTANCE, Swim_Goals::PB_IMPROVEMENT, Swim_Goals::SINGLE_WORKOUT_PB ), true );
		$unit = in_array( $goal['course_unit'], array( 'm', 'yd' ), true ) ? $goal['course_unit'] : $default_unit;
		$target_distance = null === $goal['target_distance_m'] ? '' : (float) $goal['target_distance_m'] / ( 'yd' === $unit ? Swim_Goals::YARDS_TO_METERS : 1 );
		$target_distance = rtrim( rtrim( number_format( $target_distance, 3, '.', '' ), '0' ), '.' );
		$month_start = substr( (string) $goal['start_date'], 0, 7 );
		$month_end = substr( (string) $goal['end_date'], 0, 7 );
		?>
		<section id="swimlog-edit-goal" class="swimlog-settings-section"><h3><?php esc_html_e( 'Edit goal', 'chriss-swim-training-progress-evaluation' ); ?></h3>
			<?php if ( ! empty( $goal['achievement_count'] ) || 'achieved' === $goal['status'] || ! empty( $goal['completion_date'] ) ) : ?>
				<p><?php esc_html_e( 'This goal has achievement history and cannot be edited.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<?php else : ?>
			<form method="post"><?php wp_nonce_field( 'swimlog_goal_action' ); ?><?php Admin_UI::context_fields( $user_id ); ?>
				<input type="hidden" name="swimlog_goal_action" value="update"><input type="hidden" name="goal_id" value="<?php echo esc_attr( $goal['id'] ); ?>"><input type="hidden" name="goal[goal_type]" value="<?php echo esc_attr( $type ); ?>">
				<table class="form-table" role="presentation"><tbody>
					<tr><th><label for="swimlog-edit-title"><?php esc_html_e( 'Title', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input class="regular-text" id="swimlog-edit-title" name="goal[title]" type="text" maxlength="191" value="<?php echo esc_attr( $goal['title'] ); ?>"></td></tr>
					<?php if ( $has_course ) : ?><tr><th><?php esc_html_e( 'Course', 'chriss-swim-training-progress-evaluation' ); ?></th><td><?php self::course_select( 'goal[course_unit]', 'swimlog-edit-course', $unit ); ?></td></tr><?php endif; ?>
					<?php if ( in_array( $type, $distance_types, true ) ) : ?><tr><th><label for="swimlog-edit-distance"><?php esc_html_e( 'Target distance', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-edit-distance" name="goal[target_distance]" type="number" min="0.001" max="100000000" step="0.001" value="<?php echo esc_attr( $target_distance ); ?>"></td></tr><?php endif; ?>
					<?php if ( Swim_Goals::SINGLE === $type ) : ?><tr><th><label for="swimlog-edit-race-distance"><?php esc_html_e( 'Race distance', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><select required id="swimlog-edit-race-distance" name="goal[target_distance_value]"><?php foreach ( Evaluator::DISTANCES as $distance ) : ?><option value="<?php echo esc_attr( $distance ); ?>" <?php selected( (int) $goal['target_distance_value'], $distance ); ?>><?php echo esc_html( $distance ); ?></option><?php endforeach; ?></select></td></tr><tr><th><label for="swimlog-edit-pace"><?php esc_html_e( 'Target pace / 100', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required id="swimlog-edit-pace" name="goal[target_pace]" type="text" value="<?php echo esc_attr( self::format_pace( $goal['target_pace_ms'] ) ); ?>"></td></tr><?php endif; ?>
					<?php if ( Swim_Goals::PB_IMPROVEMENT === $type ) : ?><tr><th><?php esc_html_e( 'Distance', 'chriss-swim-training-progress-evaluation' ); ?></th><td><select name="goal[target_distance_value]" required><?php foreach ( Evaluator::DISTANCES as $distance ) : ?><option value="<?php echo esc_attr( $distance ); ?>" <?php selected( (int) $goal['target_distance_value'], $distance ); ?>><?php echo esc_html( $distance ); ?></option><?php endforeach; ?></select></td></tr><tr><th><?php esc_html_e( 'Stroke', 'chriss-swim-training-progress-evaluation' ); ?></th><td><select name="goal[stroke]" required><?php foreach ( array( 'FR' => __( 'Freestyle', 'chriss-swim-training-progress-evaluation' ), 'BR' => __( 'Breaststroke', 'chriss-swim-training-progress-evaluation' ), 'BACK' => __( 'Backstroke', 'chriss-swim-training-progress-evaluation' ), 'FLY' => __( 'Butterfly', 'chriss-swim-training-progress-evaluation' ), 'MIXED' => __( 'Mixed', 'chriss-swim-training-progress-evaluation' ) ) as $stroke => $label ) : ?><option value="<?php echo esc_attr( $stroke ); ?>" <?php selected( $goal['stroke'], $stroke ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr><tr><th><label for="swimlog-edit-improvement"><?php esc_html_e( 'Improvement target (seconds)', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input id="swimlog-edit-improvement" name="goal[target_improvement_seconds]" type="number" min="0.01" max="3600" step="0.01" value="<?php echo esc_attr( number_format( (float) $goal['target_improvement_ms'] / 1000, 2, '.', '' ) ); ?>"></td></tr><?php endif; ?>
					<?php if ( in_array( $type, array( Swim_Goals::PERIOD_DURATION, Swim_Goals::SINGLE_DURATION ), true ) || in_array( $type, array( Swim_Goals::SINGLE_WORKOUT, Swim_Goals::SINGLE_WORKOUT_PB ), true ) ) : ?><tr><th><label for="swimlog-edit-duration"><?php esc_html_e( 'Target time', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input <?php echo in_array( $type, $duration_types, true ) ? 'required' : ''; ?> id="swimlog-edit-duration" name="goal[target_duration]" type="text" placeholder="H:MM:SS.hh" value="<?php echo esc_attr( empty( $goal['target_duration_ms'] ) ? '' : self::format_goal_duration_input( $goal['target_duration_ms'] ) ); ?>"></td></tr><?php endif; ?>
					<?php if ( Swim_Goals::WEEKLY_FREQUENCY === $type ) : ?><tr><th><label for="swimlog-edit-frequency"><?php esc_html_e( 'Swims per week', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input id="swimlog-edit-frequency" name="goal[frequency_per_week]" type="number" min="1" max="14" value="<?php echo esc_attr( $goal['frequency_per_week'] ); ?>"></td></tr><?php endif; ?>
					<?php if ( Swim_Goals::PERIOD_COUNT === $type ) : ?><tr><th><label for="swimlog-edit-count"><?php esc_html_e( 'Number of workouts', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input id="swimlog-edit-count" name="goal[target_count]" type="number" min="1" max="10000" value="<?php echo esc_attr( $goal['target_count'] ); ?>"></td></tr><?php endif; ?>
					<?php if ( Swim_Goals::MONTHLY_DISTANCE === $type ) : ?><tr><th><label for="swimlog-edit-start-month"><?php esc_html_e( 'First month', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input id="swimlog-edit-start-month" name="goal[start_month]" type="month" value="<?php echo esc_attr( $month_start ); ?>"></td></tr><tr><th><label for="swimlog-edit-end-month"><?php esc_html_e( 'Last month', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input id="swimlog-edit-end-month" name="goal[end_month]" type="month" value="<?php echo esc_attr( $month_end ); ?>"></td></tr><?php endif; ?>
					<?php if ( Swim_Goals::SINGLE !== $type && Swim_Goals::PB_IMPROVEMENT !== $type && Swim_Goals::MONTHLY_DISTANCE !== $type ) : ?><tr><th><label for="swimlog-edit-start-date"><?php esc_html_e( 'Start date', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input id="swimlog-edit-start-date" name="goal[start_date]" type="date" value="<?php echo esc_attr( $goal['start_date'] ); ?>"></td></tr><?php endif; ?>
					<?php if ( Swim_Goals::MONTHLY_DISTANCE !== $type ) : ?><tr><th><label for="swimlog-edit-end-date"><?php esc_html_e( 'End date / due date', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input id="swimlog-edit-end-date" name="goal[end_date]" type="date" value="<?php echo esc_attr( $goal['end_date'] ); ?>"></td></tr><?php endif; ?>
				</tbody></table>
				<?php submit_button( __( 'Save Goal Changes', 'chriss-swim-training-progress-evaluation' ) ); ?>
			</form><?php endif; ?>
		</section>
		<?php
	}

	private static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice.
		$result = isset( $_GET['goal_result'] ) ? sanitize_key( wp_unslash( $_GET['goal_result'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only validation notice.
		$error = isset( $_GET['goal_error'] ) ? sanitize_text_field( wp_unslash( $_GET['goal_error'] ) ) : '';
		if ( $error ) echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		elseif ( self::$text_import_error ) echo '<div class="notice notice-error"><p>' . esc_html( self::$text_import_error ) . '</p></div>';
		elseif ( in_array( $result, array( 'created', 'updated', 'deleted' ), true ) ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( 'created' === $result ? __( 'Goal saved.', 'chriss-swim-training-progress-evaluation' ) : ( 'updated' === $result ? __( 'Goal updated.', 'chriss-swim-training-progress-evaluation' ) : __( 'Goal deleted.', 'chriss-swim-training-progress-evaluation' ) ) ) . '</p></div>';
		elseif ( 'imported' === $result ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice count.
			$count = isset( $_GET['goal_count'] ) ? absint( wp_unslash( $_GET['goal_count'] ) ) : 0;
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( /* translators: %d: number of goals imported. */ __( '%d goals created.', 'chriss-swim-training-progress-evaluation' ), $count ) ) . '</p></div>';
		}
		elseif ( 'error' === $result ) echo '<div class="notice notice-error"><p>' . esc_html__( 'The goal could not be changed.', 'chriss-swim-training-progress-evaluation' ) . '</p></div>';
	}

	private static function course_select( $name, $id, $selected ) {
		?><select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>"><option value="m" <?php selected( $selected, 'm' ); ?>><?php esc_html_e( 'Meters', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="yd" <?php selected( $selected, 'yd' ); ?>><?php esc_html_e( 'Yards', 'chriss-swim-training-progress-evaluation' ); ?></option></select><?php
	}

	private static function goal_type_label( $goal ) {
		$labels = array(
			Swim_Goals::SINGLE => __( 'One-time performance', 'chriss-swim-training-progress-evaluation' ),
			Swim_Goals::PERIOD => __( 'Date-range distance', 'chriss-swim-training-progress-evaluation' ),
			Swim_Goals::SINGLE_WORKOUT => __( 'Date-range distance · single workout', 'chriss-swim-training-progress-evaluation' ),
			Swim_Goals::MONTHLY_DISTANCE => __( 'Recurring monthly distance', 'chriss-swim-training-progress-evaluation' ),
			Swim_Goals::WEEKLY_FREQUENCY => __( 'Weekly swim frequency', 'chriss-swim-training-progress-evaluation' ),
			Swim_Goals::PB_IMPROVEMENT => __( 'Personal-best improvement', 'chriss-swim-training-progress-evaluation' ),
			Swim_Goals::PERIOD_DURATION => __( 'Date-range swim time', 'chriss-swim-training-progress-evaluation' ),
			Swim_Goals::SINGLE_DURATION => __( 'Single-workout duration', 'chriss-swim-training-progress-evaluation' ),
			Swim_Goals::PERIOD_COUNT => __( 'Date-range swim count', 'chriss-swim-training-progress-evaluation' ),
			Swim_Goals::SINGLE_WORKOUT_PB => __( 'Single-workout personal best', 'chriss-swim-training-progress-evaluation' ),
		);
		return $labels[ $goal['goal_type'] ] ?? __( 'Goal', 'chriss-swim-training-progress-evaluation' );
	}

	private static function date_range( $goal ) {
		if ( in_array( $goal['goal_type'], array( Swim_Goals::SINGLE, Swim_Goals::PB_IMPROVEMENT ), true ) ) return sprintf( /* translators: %s: due date. */ __( 'Due %s', 'chriss-swim-training-progress-evaluation' ), $goal['end_date'] );
		if ( Swim_Goals::MONTHLY_DISTANCE === $goal['goal_type'] ) return substr( $goal['start_date'], 0, 7 ) . ' – ' . substr( $goal['end_date'], 0, 7 );
		return $goal['start_date'] . ' – ' . $goal['end_date'];
	}

	private static function target_label( $goal ) {
		if ( Swim_Goals::SINGLE === $goal['goal_type'] ) return $goal['target_distance_value'] . ' ' . $goal['course_unit'] . ' · ' . self::format_pace( $goal['target_pace_ms'] ) . ' / 100 ' . $goal['course_unit'];
		if ( Swim_Goals::PB_IMPROVEMENT === $goal['goal_type'] ) return $goal['target_distance_value'] . ' ' . $goal['course_unit'] . ' ' . $goal['stroke'] . ' · improve ' . number_format_i18n( $goal['target_improvement_ms'] / 1000, 2 ) . ' s from ' . self::format_duration( $goal['baseline_duration_ms'] );
		if ( Swim_Goals::WEEKLY_FREQUENCY === $goal['goal_type'] ) return sprintf( /* translators: %d: weekly session count. */ __( '%d swims per week', 'chriss-swim-training-progress-evaluation' ), $goal['frequency_per_week'] );
		if ( self::is_duration_goal( $goal['goal_type'] ) ) return self::format_goal_duration( $goal['target_duration_ms'] );
		if ( Swim_Goals::PERIOD_COUNT === $goal['goal_type'] ) return sprintf( /* translators: %d: swim workout count. */ __( '%d swim workouts', 'chriss-swim-training-progress-evaluation' ), $goal['target_count'] );
		$target = (float) $goal['target_distance_m'] / ( 'yd' === $goal['course_unit'] ? Swim_Goals::YARDS_TO_METERS : 1 );
		$formatted = rtrim( rtrim( number_format_i18n( $target, 3 ), '0' ), '.' ) . ' ' . $goal['course_unit'];
		if ( Swim_Goals::SINGLE_WORKOUT_PB === $goal['goal_type'] ) $formatted .= ' · ' . __( 'new PB', 'chriss-swim-training-progress-evaluation' );
		if ( ! empty( $goal['target_duration_ms'] ) ) $formatted .= ' · ' . self::format_goal_duration( $goal['target_duration_ms'] );
		return Swim_Goals::MONTHLY_DISTANCE === $goal['goal_type'] ? $formatted . ' / month' : $formatted;
	}

	private static function progress( $goal ) {
		if ( Swim_Goals::SINGLE === $goal['goal_type'] ) {
			if ( null === $goal['best_pace_ms'] ) esc_html_e( 'No qualifying performance yet.', 'chriss-swim-training-progress-evaluation' );
			else echo esc_html( sprintf( /* translators: 1: current pace, 2: course unit, 3: target pace. */ __( 'Best %1$s / 100 %2$s · target %3$s', 'chriss-swim-training-progress-evaluation' ), self::format_pace( $goal['best_pace_ms'] ), $goal['course_unit'], self::format_pace( $goal['target_pace_ms'] ) ) );
			return;
		}
		if ( Swim_Goals::PB_IMPROVEMENT === $goal['goal_type'] ) {
			$current = null === $goal['current_best_duration_ms'] ? __( 'No post-creation performance yet', 'chriss-swim-training-progress-evaluation' ) : self::format_duration( $goal['current_best_duration_ms'] );
			echo esc_html( sprintf( /* translators: 1: improvement in seconds, 2: current best time, 3: target improvement in seconds. */ __( 'Improvement %1$s s · current best %2$s · target %3$s s', 'chriss-swim-training-progress-evaluation' ), number_format_i18n( $goal['current_improvement_ms'] / 1000, 2 ), $current, number_format_i18n( $goal['target_improvement_ms'] / 1000, 2 ) ) );
			return;
		}
		if ( Swim_Goals::SINGLE_WORKOUT_PB === $goal['goal_type'] ) {
			$current = empty( $goal['current_best_duration_ms'] ) ? __( 'No matching timed swim yet', 'chriss-swim-training-progress-evaluation' ) : self::format_goal_duration( $goal['current_best_duration_ms'] );
			$baseline = empty( $goal['baseline_duration_ms'] ) ? __( 'no previous recorded time', 'chriss-swim-training-progress-evaluation' ) : sprintf( /* translators: %s: prior best time. */ __( 'previous best %s', 'chriss-swim-training-progress-evaluation' ), self::format_goal_duration( $goal['baseline_duration_ms'] ) );
			echo esc_html( sprintf( /* translators: 1: current time, 2: previous best description. */ __( 'Current best %1$s · %2$s', 'chriss-swim-training-progress-evaluation' ), $current, $baseline ) );
			return;
		}
		if ( self::is_duration_goal( $goal['goal_type'] ) ) {
			$progress = self::format_goal_duration( $goal['progress_duration_ms'] ?? 0 );
			$target = self::format_goal_duration( $goal['target_duration_ms'] );
			echo '<progress max="100" value="' . esc_attr( min( 100, (float) $goal['progress_percent'] ) ) . '" aria-label="' . esc_attr__( 'Goal progress', 'chriss-swim-training-progress-evaluation' ) . '"></progress> ' . esc_html( $progress . ' / ' . $target . ' (' . number_format_i18n( (float) $goal['progress_percent'], 1 ) . '%)' );
			if ( Swim_Goals::SINGLE_DURATION === $goal['goal_type'] && ! empty( $goal['result_duration_ms'] ) ) echo '<br>' . esc_html( sprintf( /* translators: %s: elapsed duration of the qualifying workout. */ __( 'Recorded workout time: %s', 'chriss-swim-training-progress-evaluation' ), self::format_goal_duration( $goal['result_duration_ms'] ) ) );
			return;
		}
		if ( Swim_Goals::PERIOD_COUNT === $goal['goal_type'] ) {
			echo '<progress max="100" value="' . esc_attr( min( 100, (float) $goal['progress_percent'] ) ) . '" aria-label="' . esc_attr__( 'Goal progress', 'chriss-swim-training-progress-evaluation' ) . '"></progress> ' . esc_html( sprintf( /* translators: 1: current swim count, 2: target swim count, 3: progress percentage. */ __( '%1$d / %2$d swims (%3$s%%)', 'chriss-swim-training-progress-evaluation' ), (int) $goal['progress_count'], (int) $goal['target_count'], number_format_i18n( (float) $goal['progress_percent'], 1 ) ) );
			return;
		}
		$unit = $goal['course_unit'];
		if ( Swim_Goals::WEEKLY_FREQUENCY === $goal['goal_type'] ) {
			echo '<progress max="100" value="' . esc_attr( min( 100, (float) $goal['progress_percent'] ) ) . '" aria-label="' . esc_attr__( 'Goal progress', 'chriss-swim-training-progress-evaluation' ) . '"></progress> ' . esc_html( sprintf( /* translators: 1: sessions so far this week, 2: target sessions, 3: achieved weeks, 4: total weeks. */ __( 'This week %1$d / %2$d swims · %3$d of %4$d weeks achieved', 'chriss-swim-training-progress-evaluation' ), (int) $goal['current_session_count'], (int) $goal['current_target_sessions'], (int) $goal['achievement_count'], (int) $goal['period_count'] ) );
			self::period_summary( $goal );
			return;
		}
		$current = (float) $goal['progress_meters'] / ( 'yd' === $unit ? Swim_Goals::YARDS_TO_METERS : 1 );
		$target = (float) $goal['target_distance_m'] / ( 'yd' === $unit ? Swim_Goals::YARDS_TO_METERS : 1 );
		echo '<progress max="100" value="' . esc_attr( min( 100, (float) $goal['progress_percent'] ) ) . '" aria-label="' . esc_attr__( 'Goal progress', 'chriss-swim-training-progress-evaluation' ) . '"></progress> ' . esc_html( rtrim( rtrim( number_format_i18n( $current, 1 ), '0' ), '.' ) . ' / ' . rtrim( rtrim( number_format_i18n( $target, 1 ), '0' ), '.' ) . ' ' . $unit . ' (' . number_format_i18n( (float) $goal['progress_percent'], 1 ) . '%)' );
		if ( Swim_Goals::SINGLE_WORKOUT === $goal['goal_type'] && ! empty( $goal['result_duration_ms'] ) ) echo '<br>' . esc_html( sprintf( /* translators: %s: elapsed time of the distance workout. */ __( 'Recorded workout time: %s', 'chriss-swim-training-progress-evaluation' ), self::format_goal_duration( $goal['result_duration_ms'] ) ) );
		if ( Swim_Goals::MONTHLY_DISTANCE === $goal['goal_type'] ) self::period_summary( $goal );
	}

	private static function period_summary( $goal ) {
		if ( empty( $goal['periods'] ) ) return;
		echo '<details><summary>' . esc_html( sprintf( /* translators: 1: achieved periods, 2: all periods. */ __( '%1$d of %2$d periods achieved', 'chriss-swim-training-progress-evaluation' ), (int) $goal['achievement_count'], (int) $goal['period_count'] ) ) . '</summary><ul>';
		foreach ( $goal['periods'] as $period ) {
			$label = $period['label'] . ': ';
			if ( isset( $period['session_count'] ) ) $label .= sprintf( /* translators: 1: completed sessions, 2: target sessions. */ __( '%1$d / %2$d swims', 'chriss-swim-training-progress-evaluation' ), (int) $period['session_count'], (int) $period['target_sessions'] );
			else {
				$unit = $goal['course_unit'];
				$meters = (float) $period['progress_meters'] / ( 'yd' === $unit ? Swim_Goals::YARDS_TO_METERS : 1 );
				$target = (float) $goal['target_distance_m'] / ( 'yd' === $unit ? Swim_Goals::YARDS_TO_METERS : 1 );
				$label .= rtrim( rtrim( number_format_i18n( $meters, 1 ), '0' ), '.' ) . ' / ' . rtrim( rtrim( number_format_i18n( $target, 1 ), '0' ), '.' ) . ' ' . $unit;
			}
			if ( ! empty( $period['completion_date'] ) ) $label .= ' · ' . sprintf( /* translators: %s: achievement date. */ __( 'achieved %s', 'chriss-swim-training-progress-evaluation' ), $period['completion_date'] );
			echo '<li>' . esc_html( $label ) . '</li>';
		}
		echo '</ul></details>';
	}

	private static function format_duration( $milliseconds ) {
		$milliseconds = max( 0, (int) $milliseconds );
		$seconds = (int) floor( $milliseconds / 1000 );
		$hundredths = (int) round( ( $milliseconds % 1000 ) / 10 );
		if ( 100 === $hundredths ) { $seconds++; $hundredths = 0; }
		return sprintf( '%d:%02d.%02d', floor( $seconds / 60 ), $seconds % 60, $hundredths );
	}

	private static function is_duration_goal( $type ) {
		return in_array( $type, array( Swim_Goals::PERIOD_DURATION, Swim_Goals::SINGLE_DURATION ), true );
	}

	private static function format_goal_duration( $milliseconds ) {
		$milliseconds = max( 0, (int) $milliseconds );
		if ( $milliseconds < 3600000 ) return self::format_duration( $milliseconds );
		$total_seconds = (int) floor( $milliseconds / 1000 );
		return sprintf( '%d:%02d:%02d', floor( $total_seconds / 3600 ), floor( ( $total_seconds % 3600 ) / 60 ), $total_seconds % 60 );
	}

	private static function format_goal_duration_input( $milliseconds ) {
		$milliseconds = max( 0, (int) $milliseconds );
		$total_seconds = (int) floor( $milliseconds / 1000 );
		$hundredths = (int) floor( ( $milliseconds % 1000 ) / 10 );
		$time = $total_seconds >= 3600
			? sprintf( '%d:%02d:%02d', floor( $total_seconds / 3600 ), floor( ( $total_seconds % 3600 ) / 60 ), $total_seconds % 60 )
			: sprintf( '%d:%02d', floor( $total_seconds / 60 ), $total_seconds % 60 );
		return sprintf( '%s.%02d', $time, $hundredths );
	}

	private static function preview_target( $goal ) {
		if ( self::is_duration_goal( $goal['goal_type'] ) ) return self::format_goal_duration( $goal['target_duration_ms'] );
		if ( Swim_Goals::PERIOD_COUNT === $goal['goal_type'] ) return sprintf( /* translators: %d: swim workout count. */ __( '%d workouts', 'chriss-swim-training-progress-evaluation' ), $goal['target_count'] );
		$value = rtrim( rtrim( number_format_i18n( (float) $goal['target_distance'], 3 ), '0' ), '.' ) . ' ' . $goal['course_unit'];
		if ( Swim_Goals::SINGLE_WORKOUT_PB === $goal['goal_type'] ) $value .= ' · ' . __( 'new PB', 'chriss-swim-training-progress-evaluation' );
		if ( ! empty( $goal['target_duration_ms'] ) ) $value .= ' · ' . self::format_goal_duration( $goal['target_duration_ms'] );
		return $value;
	}

	private static function completion_date_label( $date ) {
		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $date, wp_timezone() );
		return $parsed ? wp_date( get_option( 'date_format' ), $parsed->getTimestamp(), wp_timezone() ) : (string) $date;
	}

	private static function status_label( $status ) {
		$labels = array( 'upcoming' => __( 'Upcoming', 'chriss-swim-training-progress-evaluation' ), 'not_started' => __( 'Not started', 'chriss-swim-training-progress-evaluation' ), 'in_progress' => __( 'In progress', 'chriss-swim-training-progress-evaluation' ), 'achieved' => __( 'Achieved', 'chriss-swim-training-progress-evaluation' ), 'missed' => __( 'Not achieved by date', 'chriss-swim-training-progress-evaluation' ) );
		return $labels[ $status ] ?? __( 'Unknown', 'chriss-swim-training-progress-evaluation' );
	}

	private static function parse_pace( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( ! preg_match( '/^(\d{1,3}):([0-5]\d)(?:\.(\d{1,2}))?$/', $value, $matches ) ) return 0;
		$hundredths = isset( $matches[3] ) ? (int) str_pad( $matches[3], 2, '0' ) : 0;
		return ( ( (int) $matches[1] * 60 + (int) $matches[2] ) * 1000 ) + $hundredths * 10;
	}

	private static function parse_goal_duration( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( preg_match( '/^(\d{1,3}):([0-5]\d):([0-5]\d)(?:\.(\d{1,2}))?$/', $value, $matches ) ) {
			$hours = (int) $matches[1]; $minutes = (int) $matches[2]; $seconds = (int) $matches[3]; $fraction = $matches[4] ?? '';
		} elseif ( preg_match( '/^(\d{1,5}):([0-5]\d)(?:\.(\d{1,2}))?$/', $value, $matches ) ) {
			$hours = 0; $minutes = (int) $matches[1]; $seconds = (int) $matches[2]; $fraction = $matches[3] ?? '';
		} else return 0;
		$fraction_ms = '' === $fraction ? 0 : (int) str_pad( $fraction, 2, '0' ) * 10;
		return ( ( ( $hours * 60 + $minutes ) * 60 + $seconds ) * 1000 ) + $fraction_ms;
	}

	private static function format_pace( $milliseconds ) {
		$milliseconds = max( 0, (int) $milliseconds );
		$seconds = (int) floor( $milliseconds / 1000 );
		$hundredths = (int) round( ( $milliseconds % 1000 ) / 10 );
		if ( 100 === $hundredths ) { $seconds++; $hundredths = 0; }
		return sprintf( '%d:%02d.%02d', floor( $seconds / 60 ), $seconds % 60, $hundredths );
	}
}

