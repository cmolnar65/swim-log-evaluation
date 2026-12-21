<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-admin-ui.php';

/** Planned-workout administration UI and actions. */
final class Admin_Planned_Workouts {
	private static $action_error = null;
    private static $submitted_form = null;
	private static $regeneration_preview = null;

	public static function handle_actions() {
		if ( ! is_admin() || ! current_user_can( 'swimlog_manage_own_workouts' ) ) return;
		if ( empty( $_GET['page'] ) || 'swimlog-planned-workouts' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) return;
		if ( empty( $_POST['swimlog_planned_workout_action'] ) ) return;

		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-database.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';

		$user_id = get_current_user_id();
		$action = sanitize_key( wp_unslash( $_POST['swimlog_planned_workout_action'] ) );
		$id = isset( $_POST['planned_workout_id'] ) ? absint( wp_unslash( $_POST['planned_workout_id'] ) ) : 0;

		if ( 'link_structure' === $action || 'unlink_structure' === $action ) {
			check_admin_referer( 'swimlog_link_structure_' . $id );
			$result = 'unlink_structure' === $action
				? Planned_Structure_Link::detach( $id, $user_id )
				: Planned_Structure_Link::attach( $id, isset( $_POST['structure_id'] ) ? absint( wp_unslash( $_POST['structure_id'] ) ) : 0, $user_id );
			if ( is_wp_error( $result ) ) { self::$action_error = $result->get_error_message(); return; }
			wp_safe_redirect( add_query_arg( array( 'page' => 'swimlog-planned-workouts', 'edit' => $id, 'structure_linked' => 1 ), admin_url( 'admin.php' ) ) );
			exit;
		}


        if ( 'unlink_recorded_workout' === $action ) {
            check_admin_referer( 'swimlog_unlink_recorded_workout_' . $id );
            $result = Planned_Workout::clear_completed_workout( $id, $user_id );
            if ( is_wp_error( $result ) ) { self::$action_error = $result->get_error_message(); return; }
            wp_safe_redirect( add_query_arg( array( 'page' => 'swimlog-planned-workouts', 'edit' => $id, 'association_unlinked' => 1 ), admin_url( 'admin.php' ) ) );
            exit;
        }

		if ( 'apply_regeneration' === $action ) {
			check_admin_referer( 'swimlog_regenerate_structure_' . $id );
			$plan = Planned_Workout::get_for_user( $id, $user_id );
			$linked = $plan ? Planned_Structure_Link::for_plan( $id, $user_id ) : null;
			if ( ! $plan || is_wp_error( $linked ) || ! $linked ) { self::$action_error = __( 'Linked workout unavailable.', 'chriss-swim-training-progress-evaluation' ); return; }
			$expected = isset( $_POST['structure_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['structure_hash'] ) ) : '';
			$instructions_hash = isset( $_POST['instructions_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['instructions_hash'] ) ) : '';
			if ( ! hash_equals( hash( 'sha256', wp_json_encode( $linked['document'] ) ), $expected ) || ! hash_equals( hash( 'sha256', $plan->workout_instructions ), $instructions_hash ) ) {
				self::$action_error = __( 'The planned instructions or structured workout changed. Preview again before approving.', 'chriss-swim-training-progress-evaluation' ); return;
			}
			$locked = Structured_Workout_Store::is_locked( $linked['id'], $user_id );
			if ( is_wp_error( $locked ) || $locked ) { self::$action_error = __( 'Recorded-swim prescriptions are locked. Duplicate the workout to make changes.', 'chriss-swim-training-progress-evaluation' ); return; }
			$parsed = self::parse_for_plan( $plan );
			if ( is_wp_error( $parsed ) ) { self::$action_error = $parsed->get_error_message(); return; }
			$result = Structured_Workout_Store::save( $user_id, $linked['title'], $parsed['document'], $linked['id'] );
			if ( is_wp_error( $result ) ) { self::$action_error = $result->get_error_message(); return; }
			wp_safe_redirect( add_query_arg( array( 'page' => 'swimlog-planned-workouts', 'edit' => $id, 'regenerated' => 1 ), admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( 'preview_regeneration' === $action ) {
			check_admin_referer( 'swimlog_regenerate_structure_' . $id );
			$plan = Planned_Workout::get_for_user( $id, $user_id );
			$linked = $plan ? Planned_Structure_Link::for_plan( $id, $user_id ) : null;
			if ( ! $plan || is_wp_error( $linked ) || ! $linked ) { self::$action_error = __( 'Linked workout unavailable.', 'chriss-swim-training-progress-evaluation' ); return; }
			$parsed = self::parse_for_plan( $plan );
			if ( is_wp_error( $parsed ) ) { self::$action_error = $parsed->get_error_message(); return; }
			self::$regeneration_preview = array( 'plan' => $plan, 'linked' => $linked, 'parsed' => $parsed );
			return;
		}

		if ( 'save' === $action ) {
			check_admin_referer( 'swimlog_save_planned_workout' );
			$prior = $id ? Planned_Workout::get_for_user( $id, $user_id ) : null;
			$submitted = map_deep( wp_unslash( $_POST ), 'sanitize_textarea_field' );
            self::$submitted_form = array_filter( $submitted, 'is_scalar' );
            $normalized = self::normalize_form( $submitted );
            if ( is_wp_error( $normalized ) ) { self::$action_error = $normalized->get_error_message(); return; }
            $submitted = $normalized;
			$instructions_changed = $prior && isset( $submitted['workout_instructions'] ) && sanitize_textarea_field( $submitted['workout_instructions'] ) !== $prior->workout_instructions;
			$result = Planned_Workout::save( $user_id, $submitted, $id );
			if ( is_wp_error( $result ) ) {
				self::$action_error = $result->get_error_message();
				return;
			}
			$linked = $instructions_changed ? Planned_Structure_Link::for_plan( $id, $user_id ) : null;
			$needs_review = $linked && ! is_wp_error( $linked );
			wp_safe_redirect( add_query_arg( array( 'page' => 'swimlog-planned-workouts', 'saved' => 1, 'edit' => $id ? $id : $result, 'structure_review' => $needs_review ? 1 : 0 ), admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( 'cancel' === $action || 'skip' === $action ) {
			check_admin_referer( 'swimlog_status_planned_workout_' . $id );
			$status = 'cancel' === $action ? 'cancelled' : 'skipped';
			$result = Planned_Workout::set_status( $id, $user_id, $status );
			if ( is_wp_error( $result ) ) {
				self::$action_error = $result->get_error_message();
				return;
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'swimlog-planned-workouts', 'status_changed' => 1 ), admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( 'restore' === $action ) {
			check_admin_referer( 'swimlog_status_planned_workout_' . $id );
			$result = Planned_Workout::set_status( $id, $user_id, 'planned' );
			if ( is_wp_error( $result ) ) {
				self::$action_error = $result->get_error_message();
				return;
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'swimlog-planned-workouts', 'status_changed' => 1 ), admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( 'delete' === $action ) {
			check_admin_referer( 'swimlog_delete_planned_workout_' . $id );
			$result = Planned_Workout::delete( $id, $user_id );
			if ( is_wp_error( $result ) || ! $result ) {
				self::$action_error = is_wp_error( $result ) ? $result->get_error_message() : __( 'The planned workout could not be deleted.', 'chriss-swim-training-progress-evaluation' );
				return;
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'swimlog-planned-workouts', 'deleted' => 1 ), admin_url( 'admin.php' ) ) );
			exit;
		}
	}

    /** Convert human entry only at this admin boundary; canonical service/API fields remain compatible. */
    public static function normalize_form( $data ) {
        if ( array_key_exists( 'planned_duration', $data ) ) {
            $duration = Admin_UI::duration_ms( $data['planned_duration'] );
            if ( is_wp_error( $duration ) ) return $duration;
            $data['planned_duration_ms'] = $duration;
        }
        foreach ( array( 'planned_distance' => 'planned_distance_m', 'pool_length_native' => 'pool_length_m' ) as $input => $canonical ) {
            if ( ! array_key_exists( $input, $data ) ) continue;
            $unit = 'planned_distance' === $input ? ( $data['planned_distance_unit'] ?? '' ) : ( $data['pool_course'] ?? '' );
            $value = $data[$input];
            if ( ! is_scalar( $value ) ) return new \WP_Error( 'swimlog_plan_units', __( 'Enter a valid positive distance and choose meters or yards.', 'chriss-swim-training-progress-evaluation' ) );
            if ( '' === trim( (string) $value ) ) { $data[$canonical] = null; continue; }
            if ( ! in_array( $unit, array( 'm', 'yd' ), true ) || ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value <= 0 ) {
                return new \WP_Error( 'swimlog_plan_units', __( 'Enter a valid positive distance and choose meters or yards.', 'chriss-swim-training-progress-evaluation' ) );
            }
            $data[$canonical] = (float) $value * ( 'yd' === $unit ? 0.9144 : 1 );
        }
        return $data;
    }

	private static function parse_for_plan( $plan ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-parser.php';
		$unit = 'yd' === $plan->pool_course ? 'yd' : ( 'm' === $plan->pool_course ? 'm' : '' );
		return Structured_Workout_Parser::parse( $plan->workout_instructions, $unit );
	}

	public static function page() {
		if ( ! current_user_can( 'swimlog_manage_own_workouts' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage planned workouts.', 'chriss-swim-training-progress-evaluation' ) );
		}
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-database.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';

		$user_id = get_current_user_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only owner-scoped edit selector.
		$edit_id = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0;
		$editing = $edit_id ? Planned_Workout::get_for_user( $edit_id, $user_id ) : null;
        $defaults = array( 'title' => '', 'planned_date' => '', 'planned_start_time' => '', 'workout_type' => 'pool', 'primary_stroke' => '', 'pool_course' => '', 'planned_distance_m' => '', 'planned_duration_ms' => '', 'pool_length_m' => '', 'workout_instructions' => '', 'notes' => '' );
        $form = Admin_UI::form_record( $editing, self::$submitted_form, $defaults );
        $distance_unit = self::$submitted_form['planned_distance_unit'] ?? ( 'yd' === $form->pool_course ? 'yd' : 'm' );
        if ( ! in_array( $distance_unit, array( 'm', 'yd' ), true ) ) $distance_unit = 'm';
        $distance_value = self::$submitted_form['planned_distance'] ?? Admin_UI::native_distance( $form->planned_distance_m, $distance_unit );
        $duration_value = self::$submitted_form['planned_duration'] ?? Admin_UI::duration_text( $form->planned_duration_ms );
        $pool_value = self::$submitted_form['pool_length_native'] ?? Admin_UI::native_distance( $form->pool_length_m, $form->pool_course );
		$plans = Planned_Workout::all_for_user( $user_id );
		$error = self::$action_error;
        $show_editor = $editing || self::$submitted_form || $error || self::$regeneration_preview || Admin_UI::requested('new');
		$strokes = array( '' => __( 'Not specified', 'chriss-swim-training-progress-evaluation' ), 'FR' => __( 'Freestyle', 'chriss-swim-training-progress-evaluation' ), 'BR' => __( 'Breaststroke', 'chriss-swim-training-progress-evaluation' ), 'BACK' => __( 'Backstroke', 'chriss-swim-training-progress-evaluation' ), 'FLY' => __( 'Butterfly', 'chriss-swim-training-progress-evaluation' ), 'MIXED' => __( 'Mixed', 'chriss-swim-training-progress-evaluation' ), 'IM' => __( 'Individual Medley', 'chriss-swim-training-progress-evaluation' ) );
		?>
		<div class="wrap swimlog-admin">
			<?php Admin_UI::page_header(__('Planned Workouts','chriss-swim-training-progress-evaluation'),__('Planned = when you intend to swim. Structured = reusable sets. Recorded = what you did. Plans remain separate until you explicitly match a recorded workout.','chriss-swim-training-progress-evaluation'),__('Add Planned Workout','chriss-swim-training-progress-evaluation'),admin_url('admin.php?page=swimlog-planned-workouts&new=1#swimlog-page-editor')); ?><?php Admin_UI::workspace_tabs( 'training-plans', 'swimlog-planned-workouts' ); ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice flags. ?>
			<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Planned workout saved.', 'chriss-swim-training-progress-evaluation' ); ?></p></div><?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice flags. ?>
			<?php if ( isset( $_GET['deleted'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Planned workout deleted.', 'chriss-swim-training-progress-evaluation' ); ?></p></div><?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice flags. ?>
			<?php if ( isset( $_GET['status_changed'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Planned-workout status updated.', 'chriss-swim-training-progress-evaluation' ); ?></p></div><?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only confirmation notice. ?>
			<?php if ( isset( $_GET['regenerated'] ) ) : ?><div class="notice notice-success"><p><?php esc_html_e( 'Structured workout regenerated with your explicit approval.', 'chriss-swim-training-progress-evaluation' ); ?></p></div><?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only review flag. ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only unlink confirmation flag. ?>
            <?php if ( isset( $_GET['association_unlinked'] ) ) : ?><div class="notice notice-success"><p><?php esc_html_e( 'The planned workout was unlinked from the recorded workout. Both workout records were kept.', 'chriss-swim-training-progress-evaluation' ); ?></p></div><?php endif; ?>
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only review flag. ?>
            <?php if ( isset( $_GET['structure_review'] ) && '1' === $_GET['structure_review'] ) : ?><div class="notice notice-warning"><p><?php esc_html_e( 'Written instructions changed. The linked structured workout was NOT modified. Review and explicitly approve regeneration below if you want to update it.', 'chriss-swim-training-progress-evaluation' ); ?></p></div><?php endif; ?>
			<?php if ( $error ) : ?><div class="notice notice-error" role="alert" tabindex="-1" data-swimlog-form-error><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>

<?php if ( ! $show_editor ) self::plan_list($plans); ?>
            <?php if ( $show_editor ) : ?><section id="swimlog-page-editor" class="swimlog-page-editor"><p><a href="<?php echo esc_url(admin_url('admin.php?page=swimlog-planned-workouts')); ?>"><?php esc_html_e('Back to list','chriss-swim-training-progress-evaluation'); ?></a></p>
			<?php if ( self::$regeneration_preview ) :
				$preview = self::$regeneration_preview;
				$old = Structured_Workout::summarize( $preview['linked']['document'] );
				$new = $preview['parsed'];
			?>
			<div class="notice notice-warning"><p><strong><?php esc_html_e( 'Approval required: regenerate linked structured workout', 'chriss-swim-training-progress-evaluation' ); ?></strong></p>
			<p><?php esc_html_e( 'This will replace the linked structured definition, including any manual edits. The written instructions remain unchanged.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<p><?php echo esc_html( 'Current: ' . ( is_wp_error( $old ) ? 'Invalid' : $old['totals']['distance'] . ' ' . $old['unit'] . ', ' . $old['totals']['expanded_steps'] . ' steps' ) ); ?></p>
			<p><?php echo esc_html( 'Proposed: ' . $new['totals']['distance'] . ' ' . $new['unit'] . ', ' . $new['totals']['expanded_steps'] . ' steps' ); ?></p>
			<details><summary><?php esc_html_e( 'Review complete proposed workout', 'chriss-swim-training-progress-evaluation' ); ?></summary><pre class="swimlog-prescription-preview"><?php echo esc_html( Admin_UI::prescription_text( $preview['linked']['title'], $new['document'] ) ); ?></pre></details>
			<form method="post">
			<?php wp_nonce_field( 'swimlog_regenerate_structure_' . $preview['plan']->id ); ?>
			<input type="hidden" name="swimlog_planned_workout_action" value="apply_regeneration">
			<input type="hidden" name="planned_workout_id" value="<?php echo esc_attr( $preview['plan']->id ); ?>">
			<input type="hidden" name="structure_hash" value="<?php echo esc_attr( hash( 'sha256', wp_json_encode( $preview['linked']['document'] ) ) ); ?>">
			<input type="hidden" name="instructions_hash" value="<?php echo esc_attr( hash( 'sha256', $preview['plan']->workout_instructions ) ); ?>">
			<?php submit_button( __( 'Approve and replace linked structure', 'chriss-swim-training-progress-evaluation' ), 'primary', 'submit', false ); ?>
			<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'swimlog-planned-workouts', 'edit' => $preview['plan']->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Keep existing structure', 'chriss-swim-training-progress-evaluation' ); ?></a>
			</form></div>
			<?php endif; ?>

			<h2><?php echo $editing ? esc_html__( 'Edit Planned Workout', 'chriss-swim-training-progress-evaluation' ) : esc_html__( 'Add Planned Workout', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<form method="post">
				<?php wp_nonce_field( 'swimlog_save_planned_workout' ); ?>
				<input type="hidden" name="swimlog_planned_workout_action" value="save">
				<input type="hidden" name="planned_workout_id" value="<?php echo esc_attr( $editing ? $editing->id : 0 ); ?>">
				<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="swimlog-plan-title"><?php esc_html_e( 'Title', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required maxlength="191" class="regular-text" id="swimlog-plan-title" name="title" value="<?php echo esc_attr( $form->title ); ?>"></td></tr>
				<tr><th scope="row"><label for="swimlog-plan-date"><?php esc_html_e( 'Date', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input required type="date" id="swimlog-plan-date" name="planned_date" value="<?php echo esc_attr( $form->planned_date ); ?>"> <label for="swimlog-plan-time"><?php esc_html_e( 'Start time', 'chriss-swim-training-progress-evaluation' ); ?></label> <input type="time" id="swimlog-plan-time" name="planned_start_time" value="<?php echo esc_attr( substr( (string) $form->planned_start_time, 0, 5 ) ); ?>"></td></tr>
				<tr><th scope="row"><label for="swimlog-plan-type"><?php esc_html_e( 'Workout type', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><select id="swimlog-plan-type" name="workout_type"><option value="pool" <?php selected( $form->workout_type, 'pool' ); ?>><?php esc_html_e( 'Pool Swim', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="open_water" <?php selected( $form->workout_type, 'open_water' ); ?>><?php esc_html_e( 'Open Water', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="indoor_rowing" <?php selected( $form->workout_type, 'indoor_rowing' ); ?>><?php esc_html_e( 'Indoor Rowing', 'chriss-swim-training-progress-evaluation' ); ?></option></select></td></tr>
                <tr><th scope="row"><label for="swimlog-plan-distance"><?php esc_html_e( 'Planned distance', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input type="number" min="0.001" step="any" id="swimlog-plan-distance" name="planned_distance" value="<?php echo esc_attr( $distance_value ); ?>"> <label class="screen-reader-text" for="swimlog-plan-distance-unit"><?php esc_html_e( 'Planned distance unit', 'chriss-swim-training-progress-evaluation' ); ?></label><select id="swimlog-plan-distance-unit" name="planned_distance_unit"><option value="m" <?php selected( $distance_unit, 'm' ); ?>><?php esc_html_e( 'Meters', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="yd" <?php selected( $distance_unit, 'yd' ); ?>><?php esc_html_e( 'Yards', 'chriss-swim-training-progress-evaluation' ); ?></option></select></td></tr>
                <tr><th scope="row"><label for="swimlog-plan-duration"><?php esc_html_e( 'Planned duration', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><input type="text" id="swimlog-plan-duration" name="planned_duration" value="<?php echo esc_attr( $duration_value ); ?>" aria-describedby="swimlog-plan-duration-help"><p class="description" id="swimlog-plan-duration-help"><?php esc_html_e( 'Optional. Use M:SS or H:MM:SS, for example 45:00 or 1:15:00. Fractional seconds are accepted, such as 1:23.456.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Pool', 'chriss-swim-training-progress-evaluation' ); ?></th><td><label for="swimlog-plan-pool-length"><?php esc_html_e( 'Pool length', 'chriss-swim-training-progress-evaluation' ); ?></label> <input type="number" min="0.001" step="any" id="swimlog-plan-pool-length" name="pool_length_native" value="<?php echo esc_attr( $pool_value ); ?>"> <label for="swimlog-plan-course"><?php esc_html_e( 'Pool units', 'chriss-swim-training-progress-evaluation' ); ?></label> <select id="swimlog-plan-course" name="pool_course"><option value=""><?php esc_html_e( 'Not specified', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="m" <?php selected( $form->pool_course, 'm' ); ?>><?php esc_html_e( 'Meters', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="yd" <?php selected( $form->pool_course, 'yd' ); ?>><?php esc_html_e( 'Yards', 'chriss-swim-training-progress-evaluation' ); ?></option></select></td></tr>
				<tr><th scope="row"><label for="swimlog-plan-stroke"><?php esc_html_e( 'Primary stroke', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><select id="swimlog-plan-stroke" name="primary_stroke"><?php foreach ( $strokes as $code => $label ) : ?><option value="<?php echo esc_attr( $code ); ?>" <?php selected( $form->primary_stroke, $code ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
				<?php
                $linked_structure = null;
                $recorded_workout = $editing && ! empty( $editing->completed_workout_id ) ? Workout::get_for_user( $editing->completed_workout_id, $user_id ) : null;
                if ( $editing && 'indoor_rowing' !== $editing->workout_type ) :
					$linked_structure = Planned_Structure_Link::for_plan( $editing->id, $user_id );
					$available_structures = Structured_Workout_Store::all( $user_id );
				?>
				<tr><th scope="row"><?php esc_html_e( 'Structured workout', 'chriss-swim-training-progress-evaluation' ); ?></th><td>
				<?php if ( is_wp_error( $linked_structure ) ) : ?>
					<p><?php echo esc_html( $linked_structure->get_error_message() ); ?></p>
				<?php elseif ( $linked_structure ) : ?>
					<strong><?php echo esc_html( $linked_structure['title'] ); ?></strong>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'swimlog-structured-workouts', 'edit' => $linked_structure['id'] ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit structure', 'chriss-swim-training-progress-evaluation' ); ?></a>
				<?php else : ?>
					<p><?php esc_html_e( 'No structured workout linked.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Save the planned workout first. Linking does not replace or regenerate written instructions.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				</td></tr>
				<?php endif; ?>
				<tr><th scope="row"><label for="swimlog-plan-instructions"><?php esc_html_e( 'Workout Plan / Workout Instructions', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><textarea class="large-text code" rows="12" maxlength="<?php echo esc_attr( Planned_Workout::INSTRUCTIONS_MAX_BYTES ); ?>" id="swimlog-plan-instructions" name="workout_instructions"><?php echo esc_textarea( $form->workout_instructions ); ?></textarea><p class="description"><?php esc_html_e( 'Enter the workout as you want to perform it. Line breaks are preserved. For indoor rowing, clear pool length, pool units and primary stroke. Timed sections accept M:SS steps, SPM, RPE and rounds. Leave duration blank to calculate it.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
				<tr><th scope="row"><label for="swimlog-plan-notes"><?php esc_html_e( 'Private notes', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><textarea class="large-text" rows="4" maxlength="<?php echo esc_attr( Planned_Workout::NOTES_MAX_BYTES ); ?>" id="swimlog-plan-notes" name="notes"><?php echo esc_textarea( $form->notes ); ?></textarea><p class="description"><?php esc_html_e( 'Optional notes such as focus, cues, or context that are separate from the workout prescription.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
				</table>
				<?php submit_button( $editing ? __( 'Update Planned Workout', 'chriss-swim-training-progress-evaluation' ) : __( 'Add Planned Workout', 'chriss-swim-training-progress-evaluation' ) ); ?>
				<?php if ( $editing ) : ?><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=swimlog-planned-workouts' ) ); ?>"><?php esc_html_e( 'Cancel Edit', 'chriss-swim-training-progress-evaluation' ); ?></a><?php endif; ?>
			</form>
			<?php if ( $editing && ! is_wp_error( $linked_structure ) && $linked_structure ) : ?>
			<form method="post">
				<?php wp_nonce_field( 'swimlog_regenerate_structure_' . $editing->id ); ?>
				<input type="hidden" name="swimlog_planned_workout_action" value="preview_regeneration">
				<input type="hidden" name="planned_workout_id" value="<?php echo esc_attr( $editing->id ); ?>">
				<?php submit_button( __( 'Preview regeneration from saved instructions', 'chriss-swim-training-progress-evaluation' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php endif; ?>
			<?php if ( $editing && 'indoor_rowing' !== $editing->workout_type && ! is_wp_error( $linked_structure ) ) : ?>
			<form method="post">
				<?php wp_nonce_field( 'swimlog_link_structure_' . $editing->id ); ?>
				<input type="hidden" name="planned_workout_id" value="<?php echo esc_attr( $editing->id ); ?>">
				<?php if ( $linked_structure ) : ?>
					<input type="hidden" name="swimlog_planned_workout_action" value="unlink_structure">
					<?php submit_button( __( 'Unlink structured workout', 'chriss-swim-training-progress-evaluation' ), 'secondary', 'submit', false ); ?>
				<?php else : ?>
					<input type="hidden" name="swimlog_planned_workout_action" value="link_structure">
					<label for="swimlog-link-structure"><?php esc_html_e( 'Link saved structure', 'chriss-swim-training-progress-evaluation' ); ?></label>
					<select id="swimlog-link-structure" name="structure_id" required>
						<option value=""><?php esc_html_e( 'Select a workout', 'chriss-swim-training-progress-evaluation' ); ?></option>
						<?php foreach ( $available_structures as $structure ) : ?>
						<option value="<?php echo esc_attr( $structure->ID ); ?>"><?php echo esc_html( $structure->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( __( 'Link structured workout', 'chriss-swim-training-progress-evaluation' ), 'secondary', 'submit', false ); ?>
				<?php endif; ?>
			</form>
			<?php endif; ?>

</section><?php endif; ?>

                <?php if ( $editing && ! empty( $editing->completed_workout_id ) ) : ?>
                <section aria-labelledby="swimlog-plan-recorded-association">
                    <h3 id="swimlog-plan-recorded-association"><?php esc_html_e( 'Recorded workout match', 'chriss-swim-training-progress-evaluation' ); ?></h3>
                    <?php if ( $recorded_workout ) : ?>
                    <p><?php echo esc_html( sprintf( /* translators: %d: recorded workout ID. */ __( 'Matched to recorded workout #%d.', 'chriss-swim-training-progress-evaluation' ), (int) $recorded_workout->id ) ); ?>
                        <a href="<?php echo esc_url( Admin_UI::url( array( 'page' => 'swimlog-workouts', 'workout_id' => (int) $recorded_workout->id ), $user_id ) ); ?>"><?php esc_html_e( 'View recorded workout', 'chriss-swim-training-progress-evaluation' ); ?></a>
                    </p>
                    <?php else : ?>
                    <p><?php esc_html_e( 'This planned workout has a recorded workout match.', 'chriss-swim-training-progress-evaluation' ); ?></p>
                    <?php endif; ?>
                    <form method="post">
                        <?php wp_nonce_field( 'swimlog_unlink_recorded_workout_' . $editing->id ); ?>
                        <input type="hidden" name="swimlog_planned_workout_action" value="unlink_recorded_workout">
                        <input type="hidden" name="planned_workout_id" value="<?php echo esc_attr( $editing->id ); ?>">
                        <?php submit_button( __( 'Unlink recorded workout', 'chriss-swim-training-progress-evaluation' ), 'secondary', 'submit', false ); ?>
                    </form>
                    <p class="description"><?php esc_html_e( 'This removes the match and returns the planned workout to Planned. Both workout records are kept.', 'chriss-swim-training-progress-evaluation' ); ?></p>
                </section>
                <?php endif; ?>
            <?php if ( $show_editor ) self::plan_list($plans); ?>
		</div><?php
	}
    private static function plan_list($plans) { ?>
    <section id="swimlog-page-library" class="swimlog-library">
			<h2><?php esc_html_e( 'Your Planned Workouts', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<?php if ( empty( $plans ) ) : ?><p><?php esc_html_e( 'No planned workouts have been added yet. Choose Add Planned Workout to schedule a swim; recorded history stays separate.', 'chriss-swim-training-progress-evaluation' ); ?></p><?php else : ?>
			<div class="swimlog-table-wrap" tabindex="0" role="group"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Date', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Workout', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Type', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Planned', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Status', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Actions', 'chriss-swim-training-progress-evaluation' ); ?></th></tr></thead><tbody>
			<?php foreach ( $plans as $plan ) : ?><tr><td><?php echo esc_html( $plan->planned_start_time ? Admin_UI::datetime_text($plan->planned_date.' '.$plan->planned_start_time) : Admin_UI::date_text($plan->planned_date) ); ?></td><td><strong><?php echo esc_html( $plan->title ); ?></strong><?php if ( $plan->workout_instructions ) : ?><details><summary><?php esc_html_e( 'Workout instructions', 'chriss-swim-training-progress-evaluation' ); ?></summary><pre style="white-space:pre-wrap"><?php echo esc_html( $plan->workout_instructions ); ?></pre></details><?php endif; ?></td><td><?php echo esc_html( 'indoor_rowing' === $plan->workout_type ? __( 'Indoor Rowing', 'chriss-swim-training-progress-evaluation' ) : ( 'open_water' === $plan->workout_type ? __( 'Open Water', 'chriss-swim-training-progress-evaluation' ) : __( 'Pool', 'chriss-swim-training-progress-evaluation' ) ) ); ?></td><td><?php echo null !== $plan->planned_distance_m ? esc_html( Admin_UI::native_distance( $plan->planned_distance_m, 'yd' === $plan->pool_course ? 'yd' : 'm' ) . ( 'yd' === $plan->pool_course ? ' yd' : ' m' ) ) : '&mdash;'; ?><?php if ( null !== $plan->planned_duration_ms ) echo '<br>' . esc_html( Admin_UI::duration_text( $plan->planned_duration_ms ) ); ?></td><td><?php echo esc_html( ucfirst( $plan->status ) ); ?></td><td><a class="button button-small" href="<?php echo esc_url( add_query_arg( array( 'page' => 'swimlog-planned-workouts', 'edit' => $plan->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'chriss-swim-training-progress-evaluation' ); ?></a>
<details class="swimlog-more-actions"><summary><?php esc_html_e('More actions','chriss-swim-training-progress-evaluation'); ?></summary>
			<?php if ( 'planned' === $plan->status ) : ?> <form method="post" style="display:inline"><?php wp_nonce_field( 'swimlog_status_planned_workout_' . $plan->id ); ?><input type="hidden" name="swimlog_planned_workout_action" value="skip"><input type="hidden" name="planned_workout_id" value="<?php echo esc_attr( $plan->id ); ?>"><button type="submit" class="button button-small"><?php esc_html_e( 'Mark Skipped', 'chriss-swim-training-progress-evaluation' ); ?></button></form> <form method="post" style="display:inline"><?php wp_nonce_field( 'swimlog_status_planned_workout_' . $plan->id ); ?><input type="hidden" name="swimlog_planned_workout_action" value="cancel"><input type="hidden" name="planned_workout_id" value="<?php echo esc_attr( $plan->id ); ?>"><button type="submit" class="button button-small"><?php esc_html_e( 'Cancel Plan', 'chriss-swim-training-progress-evaluation' ); ?></button></form><?php elseif ( 'skipped' === $plan->status || 'cancelled' === $plan->status ) : ?> <form method="post" style="display:inline"><?php wp_nonce_field( 'swimlog_status_planned_workout_' . $plan->id ); ?><input type="hidden" name="swimlog_planned_workout_action" value="restore"><input type="hidden" name="planned_workout_id" value="<?php echo esc_attr( $plan->id ); ?>"><button type="submit" class="button button-small"><?php esc_html_e( 'Restore', 'chriss-swim-training-progress-evaluation' ); ?></button></form><?php endif; ?>
			 <form method="post" style="display:inline"><?php wp_nonce_field( 'swimlog_delete_planned_workout_' . $plan->id ); ?><input type="hidden" name="swimlog_planned_workout_action" value="delete"><input type="hidden" name="planned_workout_id" value="<?php echo esc_attr( $plan->id ); ?>"><button type="submit" class="button button-small" onclick="return confirm('<?php echo esc_js( __( 'Delete this planned workout?', 'chriss-swim-training-progress-evaluation' ) ); ?>');"><?php esc_html_e( 'Delete', 'chriss-swim-training-progress-evaluation' ); ?></button></form></details></td></tr><?php endforeach; ?>
			</tbody></table></div><?php endif; ?>
    </section>
    <?php }

}



