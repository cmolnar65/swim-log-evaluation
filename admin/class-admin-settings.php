<?php
namespace SwimLogEvaluation;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-unit-preferences.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-app-api-tokens.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-heart-rate-zones.php';
/** Swimmer configuration, REST API help, and plugin settings administration. */
final class Admin_Settings {
	public static function privacy() {
		if ( ! current_user_can( 'swimlog_view_own_results' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage swimmer configuration.', 'chriss-swim-training-progress-evaluation' ) );
		}
		$uid = get_current_user_id();
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-health-connect-tokens.php';
		$saved = false;
		$error = '';
		$health_connect_token = '';
		if ( isset( $_POST['swimlog_health_connect_action'] ) ) {
			check_admin_referer( 'swimlog_health_connect_token' );
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-health-connect-tokens.php';
			$action = sanitize_key( wp_unslash( $_POST['swimlog_health_connect_action'] ) );
			if ( 'issue' === $action ) {
				$issued = Health_Connect_Tokens::issue( $uid );
				if ( is_wp_error( $issued ) ) $error = $issued->get_error_message();
				else { $health_connect_token = $issued; nocache_headers(); }
			} elseif ( 'revoke' === $action ) {
				if ( ! Health_Connect_Tokens::revoke( $uid ) ) $error = __( 'The Health Connect token could not be revoked.', 'chriss-swim-training-progress-evaluation' );
			}
		}
		if ( isset( $_POST['swimlog_app_api_action'] ) ) {
			check_admin_referer( 'swimlog_app_api_token' );
			$action = sanitize_key( wp_unslash( $_POST['swimlog_app_api_action'] ) );
			if ( 'revoke' === $action && ! App_API_Tokens::revoke( $uid ) ) $error = __( 'The app API token could not be revoked.', 'chriss-swim-training-progress-evaluation' );
		}
		if ( isset( $_POST['swimlog_privacy_action'] ) && 'save' === sanitize_key( wp_unslash( $_POST['swimlog_privacy_action'] ) ) ) {
			check_admin_referer( 'swimlog_save_privacy' );
			$public = isset( $_POST['public_results'] ) ? '1' : '0';
			$public_routes = isset( $_POST['public_ows_routes'] ) ? '1' : '0';
			$all_routes = isset($_POST['public_routes']) ? '1' : '0';
            $rest_api = isset( $_POST['rest_api_access'] ) ? '1' : '0';
			$birthdate = isset( $_POST['birthdate'] ) ? sanitize_text_field( wp_unslash( $_POST['birthdate'] ) ) : '';
			$training_volume_months = isset( $_POST['training_volume_months'] ) ? absint( wp_unslash( $_POST['training_volume_months'] ) ) : 3;
			$training_volume_months = max( 1, min( 24, $training_volume_months ) );
			$calendar_first_day = isset( $_POST['calendar_first_day'] ) ? sanitize_key( wp_unslash( $_POST['calendar_first_day'] ) ) : 'sunday';
			if ( ! in_array( $calendar_first_day, array( 'saturday', 'sunday', 'monday' ), true ) ) {
				$calendar_first_day = 'sunday';
			}
			$unit_preferences_input = isset( $_POST['unit_preferences'] ) ? map_deep( wp_unslash( $_POST['unit_preferences'] ), 'sanitize_text_field' ) : null;
			$unit_preferences = is_array( $unit_preferences_input ) ? Unit_Preferences::sanitize( $unit_preferences_input ) : Unit_Preferences::get( $uid );
			if ( is_wp_error( $unit_preferences ) ) $error = __( 'Choose valid unit preferences.', 'chriss-swim-training-progress-evaluation' );
			$heart_rate_zone_starts = null;
			if ( isset( $_POST['heart_rate_zone_starts'] ) ) {
				$zone_input = map_deep( wp_unslash( $_POST['heart_rate_zone_starts'] ), 'sanitize_text_field' );
				$heart_rate_zone_starts = Heart_Rate_Zones::sanitize_starts( $zone_input );
				if ( is_wp_error( $heart_rate_zone_starts ) ) $error = $heart_rate_zone_starts->get_error_message();
			}
			if ( '' !== $birthdate ) {
				$parsed_birthdate = \DateTimeImmutable::createFromFormat( '!Y-m-d', $birthdate, wp_timezone() );
				$birthdate_errors = \DateTimeImmutable::getLastErrors();
				$valid_birthdate = $parsed_birthdate && ( false === $birthdate_errors || ( 0 === $birthdate_errors['warning_count'] && 0 === $birthdate_errors['error_count'] ) ) && $parsed_birthdate->format( 'Y-m-d' ) === $birthdate;
				$today = new \DateTimeImmutable( 'today', wp_timezone() );
				if ( ! $valid_birthdate || $parsed_birthdate > $today ) {
					$error = __( 'Enter a valid date of birth that is not in the future.', 'chriss-swim-training-progress-evaluation' );
				}
			}
			if ( '' === $error ) {
				Unit_Preferences::save( $uid, $unit_preferences );
				if ( null !== $heart_rate_zone_starts ) Heart_Rate_Zones::save_starts( $uid, $heart_rate_zone_starts );
				if ( '' === $birthdate ) {
					delete_user_meta( $uid, 'swimlog_birthdate' );
				} else {
					update_user_meta( $uid, 'swimlog_birthdate', $birthdate );
				}
				update_user_meta( $uid, 'swimlog_public_results', $public );
				update_user_meta( $uid, 'swimlog_public_ows_routes', $public_routes );
                update_user_meta($uid,'swimlog_public_routes',$all_routes);
				update_user_meta( $uid, 'swimlog_rest_api_access', $rest_api );
				update_user_meta( $uid, 'swimlog_training_volume_months', $training_volume_months );
				if ( '1' !== $rest_api && App_API_Tokens::is_active( $uid ) ) App_API_Tokens::revoke( $uid );
				update_user_meta( $uid, 'swimlog_calendar_first_day', $calendar_first_day );
				$saved = true;
			}
		}
		$value = get_user_meta( $uid, 'swimlog_public_results', true );
		if ( '' === $value ) {
			$value = '0';
		}
		$birthdate = (string) get_user_meta( $uid, 'swimlog_birthdate', true );
		$public_routes = (string) get_user_meta( $uid, 'swimlog_public_ows_routes', true );
		$all_routes = (string)get_user_meta($uid,'swimlog_public_routes',true);
        $rest_api = (string) get_user_meta( $uid, 'swimlog_rest_api_access', true );
		$training_volume_months = (int) get_user_meta( $uid, 'swimlog_training_volume_months', true );
		$calendar_first_day = sanitize_key( (string) get_user_meta( $uid, 'swimlog_calendar_first_day', true ) );
		$unit_preferences = Unit_Preferences::get( $uid );
		$heart_rate_zone_starts = Heart_Rate_Zones::get_starts( $uid );
		if ( ! in_array( $calendar_first_day, array( 'saturday', 'sunday', 'monday' ), true ) ) {
			$calendar_first_day = 'sunday';
		}
		if ( $training_volume_months < 1 || $training_volume_months > 24 ) {
			$training_volume_months = 3;
		}
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-age-group.php';
		$current_age_group = Age_Group::for_user( $uid );
		?>
		<div class="wrap swimlog-admin">
			<h1><?php esc_html_e( 'Swimmer Configuration', 'chriss-swim-training-progress-evaluation' ); ?></h1><?php Admin_UI::workspace_tabs( 'configuration', 'swimlog-privacy' ); ?>
			<?php if ( $saved ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Swimmer configuration saved.', 'chriss-swim-training-progress-evaluation' ); ?></p></div><?php endif; ?>
			<?php if ( $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
			<form method="post">
				<?php wp_nonce_field( 'swimlog_save_privacy' ); ?>
				<input type="hidden" name="swimlog_privacy_action" value="save">
				<h2><?php esc_html_e( 'Swimmer Information', 'chriss-swim-training-progress-evaluation' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="swimlog-birthdate"><?php esc_html_e( 'Date of Birth', 'chriss-swim-training-progress-evaluation' ); ?></label></th>
						<td><input id="swimlog-birthdate" type="date" name="birthdate" value="<?php echo esc_attr( $birthdate ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"><p class="description"><?php esc_html_e( 'Private. Used only to calculate your swimming age group. Your date of birth is not displayed by public swim output.', 'chriss-swim-training-progress-evaluation' ); ?></p><?php if ( $current_age_group ) : ?><p><strong><?php esc_html_e( 'Current Age Group:', 'chriss-swim-training-progress-evaluation' ); ?></strong> <?php echo esc_html( $current_age_group['label'] ); ?></p><?php endif; ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="swimlog-calendar-first-day"><?php esc_html_e( 'First Day of Calendar Week', 'chriss-swim-training-progress-evaluation' ); ?></label></th>
						<td><select id="swimlog-calendar-first-day" name="calendar_first_day"><option value="saturday" <?php selected( $calendar_first_day, 'saturday' ); ?>><?php esc_html_e( 'Saturday', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="sunday" <?php selected( $calendar_first_day, 'sunday' ); ?>><?php esc_html_e( 'Sunday', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="monday" <?php selected( $calendar_first_day, 'monday' ); ?>><?php esc_html_e( 'Monday', 'chriss-swim-training-progress-evaluation' ); ?></option></select><p class="description"><?php esc_html_e( 'Controls which day begins each week in SwimLog calendars and week-based calendar summaries. The default is Sunday.', 'chriss-swim-training-progress-evaluation' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="swimlog-training-volume-months"><?php esc_html_e( 'Training Volume Period', 'chriss-swim-training-progress-evaluation' ); ?></label></th>
						<td><input id="swimlog-training-volume-months" type="number" name="training_volume_months" min="1" max="24" step="1" value="<?php echo esc_attr( $training_volume_months ); ?>"> <?php esc_html_e( 'months', 'chriss-swim-training-progress-evaluation' ); ?><p class="description"><?php esc_html_e( 'Pool Training Volume by Stroke uses this rolling period. Choose from 1 to 24 months; the default is 3 months.', 'chriss-swim-training-progress-evaluation' ); ?></p></td>
					</tr>
				</table>
				<h2><?php esc_html_e( 'Heart-Rate Zones', 'chriss-swim-training-progress-evaluation' ); ?></h2>
				<p><?php esc_html_e( 'Enter the starting BPM for each zone. Values must increase from Zone 1 to Zone 5. Readings below Zone 1 are shown separately; Zone 5 has no upper limit. These settings are private to your swimmer profile.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<table class="form-table" role="presentation"><tbody>
					<?php
					$zone_names = array( __( 'Zone 1 — Warm Up', 'chriss-swim-training-progress-evaluation' ), __( 'Zone 2 — Easy', 'chriss-swim-training-progress-evaluation' ), __( 'Zone 3 — Aerobic', 'chriss-swim-training-progress-evaluation' ), __( 'Zone 4 — Threshold', 'chriss-swim-training-progress-evaluation' ), __( 'Zone 5 — Maximum', 'chriss-swim-training-progress-evaluation' ) );
					for ( $zone_index = 0; $zone_index < 5; $zone_index++ ) :
					?>
					<tr><th scope="row"><label for="swimlog-heart-rate-zone-<?php echo esc_attr( $zone_index + 1 ); ?>"><?php echo esc_html( $zone_names[$zone_index] ); ?></label></th><td><input id="swimlog-heart-rate-zone-<?php echo esc_attr( $zone_index + 1 ); ?>" type="number" name="heart_rate_zone_starts[]" min="30" max="240" step="1" value="<?php echo esc_attr( $heart_rate_zone_starts[$zone_index] ?? '' ); ?>"> <?php esc_html_e( 'BPM starting at', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
					<?php endfor; ?>
				</tbody></table>
				<h2><?php esc_html_e( 'Units and Display', 'chriss-swim-training-progress-evaluation' ); ?></h2>
				<p><?php esc_html_e( 'These per-swimmer preferences affect display only. Stored land distances remain in meters and stored body weight remains in kilograms. Swimming records stay in their recorded meter or yard course; the selection below sets the default course only.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="swimlog-unit-swim-course"><?php esc_html_e( 'Default swimming course', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><select id="swimlog-unit-swim-course" name="unit_preferences[swim_course]"><option value="m" <?php selected( $unit_preferences['swim_course'], 'm' ); ?>><?php esc_html_e( 'Meters', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="yd" <?php selected( $unit_preferences['swim_course'], 'yd' ); ?>><?php esc_html_e( 'Yards', 'chriss-swim-training-progress-evaluation' ); ?></option></select><p class="description"><?php esc_html_e( 'Meter events remain separate from yard events. This preference does not convert personal-best distances.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
					<?php foreach ( array( 'running' => __( 'Running distance', 'chriss-swim-training-progress-evaluation' ), 'walking' => __( 'Walking distance', 'chriss-swim-training-progress-evaluation' ), 'cycling' => __( 'Cycling distance', 'chriss-swim-training-progress-evaluation' ), 'hiking' => __( 'Hiking distance', 'chriss-swim-training-progress-evaluation' ), 'indoor_rowing' => __( 'Indoor rowing distance', 'chriss-swim-training-progress-evaluation' ) ) as $unit_key => $unit_label ) : ?>
					<tr><th scope="row"><label for="swimlog-unit-<?php echo esc_attr( $unit_key ); ?>"><?php echo esc_html( $unit_label ); ?></label></th><td><select id="swimlog-unit-<?php echo esc_attr( $unit_key ); ?>" name="unit_preferences[<?php echo esc_attr( $unit_key ); ?>]"><?php if ( 'indoor_rowing' === $unit_key ) : ?><option value="m" <?php selected( $unit_preferences[ $unit_key ], 'm' ); ?>><?php esc_html_e( 'Meters', 'chriss-swim-training-progress-evaluation' ); ?></option><?php endif; ?><option value="km" <?php selected( $unit_preferences[ $unit_key ], 'km' ); ?>><?php esc_html_e( 'Kilometers', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="mi" <?php selected( $unit_preferences[ $unit_key ], 'mi' ); ?>><?php esc_html_e( 'Miles', 'chriss-swim-training-progress-evaluation' ); ?></option></select></td></tr>
					<?php endforeach; ?>
					<tr><th scope="row"><label for="swimlog-unit-weight"><?php esc_html_e( 'Body weight', 'chriss-swim-training-progress-evaluation' ); ?></label></th><td><select id="swimlog-unit-weight" name="unit_preferences[weight]"><option value="kg" <?php selected( $unit_preferences['weight'], 'kg' ); ?>><?php esc_html_e( 'Kilograms', 'chriss-swim-training-progress-evaluation' ); ?></option><option value="lb" <?php selected( $unit_preferences['weight'], 'lb' ); ?>><?php esc_html_e( 'Pounds', 'chriss-swim-training-progress-evaluation' ); ?></option></select></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Secondary units', 'chriss-swim-training-progress-evaluation' ); ?></th><td><label><input type="checkbox" name="unit_preferences[show_secondary]" value="1" <?php checked( $unit_preferences['show_secondary'] ); ?>> <?php esc_html_e( 'Show the other unit in parentheses where applicable.', 'chriss-swim-training-progress-evaluation' ); ?></label><p class="description"><?php esc_html_e( 'Swimming course distances always remain in their recorded meter or yard course.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
				</table>
				<hr>
				<h2><?php esc_html_e( 'Privacy', 'chriss-swim-training-progress-evaluation' ); ?></h2>
				<p><?php esc_html_e( 'Public Results is a master permission. Only workouts you also mark public may appear in public blocks, shortcodes or the public API. Sharing never permits anyone else to manage a workout.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Public Results', 'chriss-swim-training-progress-evaluation' ); ?></th><td><label><input type="checkbox" name="public_results" value="1" <?php checked( $value, '1' ); ?>> <?php esc_html_e( 'Allow my individually approved workouts to be publicly viewed.', 'chriss-swim-training-progress-evaluation' ); ?></label><p class="description"><?php esc_html_e( 'Default is OFF. Turning this on does not publish private history. Public embeds never show private previews, even to their owner or an administrator; use your private workout pages instead.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Public Swimming Routes', 'chriss-swim-training-progress-evaluation' ); ?></th><td><label><input type="checkbox" name="public_ows_routes" value="1" <?php checked( $public_routes, '1' ); ?>> <?php esc_html_e( 'Keep my existing swimming-only route permission. Each workout must also have route sharing approved.', 'chriss-swim-training-progress-evaluation' ); ?></label><p class="description"><strong><?php esc_html_e( 'Default is OFF.', 'chriss-swim-training-progress-evaluation' ); ?></strong> <?php esc_html_e( 'GPS routes can reveal where you swim, including start and finish locations. This setting is separate from Public Results and must be enabled explicitly.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Public Routes — All Supported Sports','chriss-swim-training-progress-evaluation'); ?></th><td><label><input type="checkbox" name="public_routes" value="1" <?php checked($all_routes,'1'); ?>> <?php esc_html_e('Allow routes from individually approved public swimming, running and walking workouts.','chriss-swim-training-progress-evaluation'); ?></label><p class="description"><?php esc_html_e('Off by default. Existing swimming consent never enables land routes. GPS can reveal start and finish locations. A route also needs Public Results, a public workout and its separate Share route publicly flag.','chriss-swim-training-progress-evaluation'); ?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'REST API Access', 'chriss-swim-training-progress-evaluation' ); ?></th><td><label><input type="checkbox" name="rest_api_access" value="1" <?php checked( $rest_api, '1' ); ?>> <?php esc_html_e( 'Allow authenticated, owner-only access through the swimlog/v1 REST API. The Android app also requires separate browser authorization. Health measurements and precise GPS route access are separate optional choices during app authorization.', 'chriss-swim-training-progress-evaluation' ); ?></label> <a href="<?php echo esc_url( admin_url( 'admin.php?page=swimlog-api-help' ) ); ?>"><?php esc_html_e( 'API Help / Documentation', 'chriss-swim-training-progress-evaluation' ); ?></a><p class="description"><strong><?php esc_html_e( 'Default is OFF.', 'chriss-swim-training-progress-evaluation' ); ?></strong> <?php esc_html_e( 'This permission is separate from Public Results and Public Swimming Routes. API requests are limited to the authenticated swimmer. Preserved source files remain private; precise GPS route access requires separate app consent.', 'chriss-swim-training-progress-evaluation' ); ?></p></td></tr>
				</table>
				<?php submit_button( __( 'Save Swimmer Configuration', 'chriss-swim-training-progress-evaluation' ) ); ?>
			</form>
				<?php if ( current_user_can( 'swimlog_manage_own_workouts' ) ) : ?>
				<hr>
				<h2><?php esc_html_e( 'Health Connect App Sync', 'chriss-swim-training-progress-evaluation' ); ?></h2>
				<p><?php esc_html_e( 'The Android app uses one Swim Log account token. Health Connect upload is optional and is granted later through the same secure browser sign-in, only when you enable Health Connect sync in the app. Existing legacy Health Connect tokens remain supported; manual token generation and revocation remain available below for older clients. Imported records remain private.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<?php if ( $health_connect_token ) : ?><div class="notice notice-warning"><p><strong><?php esc_html_e( 'Copy this token now. It will not be shown again.', 'chriss-swim-training-progress-evaluation' ); ?></strong></p><p><code><?php echo esc_html( $health_connect_token ); ?></code></p></div><?php endif; ?>
				<?php if ( Health_Connect_Tokens::is_active( $uid ) ) : ?>
					<p><?php esc_html_e( 'A legacy Health Connect token is active. Replacing it revokes the previous legacy token immediately. New app connections use the Android App API token above and can add Health Connect upload access without replacing that account token.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<?php else : ?><p><?php esc_html_e( 'No legacy Health Connect token is active.', 'chriss-swim-training-progress-evaluation' ); ?></p><?php endif; ?>
				<form method="post"><?php wp_nonce_field( 'swimlog_health_connect_token' ); ?><input type="hidden" name="swimlog_health_connect_action" value="issue"><button class="button button-secondary" type="submit"><?php esc_html_e( 'Generate / replace app token', 'chriss-swim-training-progress-evaluation' ); ?></button></form>
				<?php if ( Health_Connect_Tokens::is_active( $uid ) ) : ?><form method="post" style="margin-top:8px"><?php wp_nonce_field( 'swimlog_health_connect_token' ); ?><input type="hidden" name="swimlog_health_connect_action" value="revoke"><button class="button" type="submit"><?php esc_html_e( 'Revoke app token', 'chriss-swim-training-progress-evaluation' ); ?></button></form><?php endif; ?>
				<?php endif; ?>
				<?php if ( current_user_can( 'swimlog_manage_own_workouts' ) ) : ?>
				<hr>
				<h2><?php esc_html_e( 'Android App API Access', 'chriss-swim-training-progress-evaluation' ); ?></h2>
				<p><?php esc_html_e( 'The Android app uses one owner-bound API token through a browser consent flow. It can read your private workout and analytics data and update only your units, first day of week, and training-volume period. Health Connect upload is not included by default; the app can request it later through incremental consent without replacing this account token. Private health-measurement reads and precise GPS routes remain separate optional permissions.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<?php if ( '1' !== $rest_api ) : ?><p class="description"><?php esc_html_e( 'Enable REST API Access above before authorizing the Android app API.', 'chriss-swim-training-progress-evaluation' ); ?></p><?php endif; ?>
				<?php if ( App_API_Tokens::is_active( $uid ) ) : ?>
					<p><?php esc_html_e( 'An Android app API token is active. Initial account reauthorization replaces it. Health Connect upload can be revoked separately from the app without disconnecting this account. You can revoke the entire token here at any time.', 'chriss-swim-training-progress-evaluation' ); ?></p>
					<form method="post" style="margin-top:8px"><?php wp_nonce_field( 'swimlog_app_api_token' ); ?><input type="hidden" name="swimlog_app_api_action" value="revoke"><button class="button" type="submit"><?php esc_html_e( 'Revoke Android app API access', 'chriss-swim-training-progress-evaluation' ); ?></button></form>
				<?php else : ?><p><?php esc_html_e( 'No Android app API token is active.', 'chriss-swim-training-progress-evaluation' ); ?></p><?php endif; ?>
				<?php endif; ?>
		</div>
		<?php
	}

	public static function api_help() {
		if ( ! current_user_can( 'swimlog_view_own_results' ) ) wp_die( esc_html__( 'You do not have permission to view the REST API documentation.', 'chriss-swim-training-progress-evaluation' ) );
		$base = rest_url( 'swimlog/v1' );
		?>
		<div class="wrap swimlog-admin">
			<h1><?php esc_html_e( 'SwimLog REST API Documentation', 'chriss-swim-training-progress-evaluation' ); ?></h1>
			<p><?php esc_html_e( 'The swimlog/v1 API provides owner-scoped reads and app-only write scopes for preferences, workouts, goals, planned workouts, structured workouts, events, and race results. REST API Access must first be enabled on Swimmer Configuration; Android uses one browser-authorized account token and can request optional Health Connect upload access later.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=swimlog-privacy' ) ); ?>">&larr; <?php esc_html_e( 'Return to Swimmer Configuration', 'chriss-swim-training-progress-evaluation' ); ?></a></p>
			<h2><?php esc_html_e( 'Authentication and permission', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<p><?php esc_html_e( 'Requests must authenticate as a WordPress user or a separately authorized app API token. REST API Access and the swimmer’s own-results capability are required. The API derives the swimmer from that authenticated identity; a request cannot select another swimmer.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<p><?php esc_html_e( 'For external read clients, use a WordPress-supported authentication method such as an Application Password over HTTPS. The Android app uses a PKCE authorization-code flow and revocable owner-bound token; `health_connect:write` is optional and can be granted or revoked without replacing the account token. App access applies only to that swimmer’s records; private measurement reads, GPS routes, and WordPress administration require separate access controls. Do not place credentials in a public URL.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<h2><?php esc_html_e( 'Routes', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<div class="swimlog-table-wrap" tabindex="0" role="group"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Method', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Endpoint', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Purpose', 'chriss-swim-training-progress-evaluation' ); ?></th></tr></thead><tbody>
			<tr><td><code>POST</code></td><td><code><?php echo esc_html( $base . '/app-api/token' ); ?></code></td><td><?php esc_html_e( 'Exchange an app API authorization code issued after browser consent and PKCE verification.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET</code></td><td><code><?php echo esc_html( $base . '/me' ); ?></code></td><td><?php esc_html_e( 'Return the authenticated swimmer’s account identity, capabilities, timezone, and editable preferences.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>PATCH</code></td><td><code><?php echo esc_html( $base . '/me/preferences' ); ?></code></td><td><?php esc_html_e( 'Update only units, calendar first day, and training-volume period with an app API token.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>DELETE</code></td><td><code><?php echo esc_html( $base . '/me/health-connect-access' ); ?></code></td><td><?php esc_html_e( 'Revoke only optional Health Connect upload access while keeping the app account token and other scopes active.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET</code></td><td><code><?php echo esc_html( $base . '/workouts' ); ?></code></td><td><?php esc_html_e( 'List the authenticated swimmer’s workouts.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET</code></td><td><code><?php echo esc_html( $base . '/workouts/{id}' ); ?></code></td><td><?php esc_html_e( 'Return one owned workout with normalized laps, lengths, stroke counts, and performances.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET</code></td><td><code><?php echo esc_html( $base . '/personal-bests' ); ?></code></td><td><?php esc_html_e( 'Return current personal bests for meters or yards.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET</code></td><td><code><?php echo esc_html( $base . '/progression' ); ?></code></td><td><?php esc_html_e( 'Return personal-best progression for an exact distance/course and optional stroke.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET</code></td><td><code><?php echo esc_html( $base . '/events' ); ?></code></td><td><?php esc_html_e( 'Return upcoming events with descriptive Race Readiness 2.0 evidence.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET</code></td><td><code><?php echo esc_html( $base . '/analytics/pool' ); ?></code></td><td><?php esc_html_e( 'Return pool performance and efficiency analytics.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET</code></td><td><code><?php echo esc_html( $base . '/analytics/training-trends' ); ?></code></td><td><?php esc_html_e( 'Return longitudinal training-volume trends.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>POST</code></td><td><code><?php echo esc_html( $base . '/health-connect/import-batch' ); ?></code></td><td><?php esc_html_e( 'Owner-token authenticated Health Connect receiver for selected private measurements and workout summaries; see REST-API.md for its bounded versioned contract.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>POST / PATCH / DELETE</code></td><td><code><?php echo esc_html( $base . '/workouts' ); ?></code></td><td><?php esc_html_e( 'Create manual workouts and manage only the authenticated swimmer’s workouts with the workouts:write scope.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET</code></td><td><code><?php echo esc_html( $base . '/locations' ); ?></code></td><td><?php esc_html_e( 'List your location names and pool measurements; coordinates and private notes are omitted.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET / POST</code></td><td><code><?php echo esc_html( $base . '/goals' ); ?></code></td><td><?php esc_html_e( 'List goals and create a goal for the authenticated swimmer.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET / PATCH / DELETE</code></td><td><code><?php echo esc_html( $base . '/goals/{id}' ); ?></code></td><td><?php esc_html_e( 'Read, edit, or delete an owner goal. Goals with achievement history cannot be edited or deleted.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET</code></td><td><code><?php echo esc_html( $base . '/goals/{id}/achievements' ); ?></code></td><td><?php esc_html_e( 'Read immutable achievement and recurring-period milestone history for your goal.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET / POST / PATCH / DELETE</code></td><td><code><?php echo esc_html( $base . '/planned-workouts' ); ?></code></td><td><?php esc_html_e( 'Manage owner-scoped plans, recurrence, completion links, and structured workout prescriptions.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			<tr><td><code>GET / POST / PATCH / DELETE</code></td><td><code><?php echo esc_html( $base . '/event-records' ); ?></code></td><td><?php esc_html_e( 'Manage owned event records and race results.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr>
			</tbody></table></div>
			<h2><?php esc_html_e( 'Workout list parameters', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<div class="swimlog-table-wrap" tabindex="0" role="group"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Parameter', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Meaning', 'chriss-swim-training-progress-evaluation' ); ?></th></tr></thead><tbody><tr><td><code>page</code></td><td><?php esc_html_e( 'Page number; minimum 1.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr><tr><td><code>per_page</code></td><td><?php esc_html_e( 'Results per page; default 20, maximum 100.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr><tr><td><code>workout_type</code></td><td><code>pool</code> / <code>open_water</code></td></tr><tr><td><code>date_from</code></td><td><?php esc_html_e( 'Beginning of the requested date range.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr><tr><td><code>date_to</code></td><td><?php esc_html_e( 'End of the requested date range.', 'chriss-swim-training-progress-evaluation' ); ?></td></tr></tbody></table></div>
			<h2><?php esc_html_e( 'Returned data', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<p><?php esc_html_e( 'Workout summaries include workout/source type, timestamps, saved location name, distance and timing values, pool information when applicable, primary stroke, heart-rate/cadence summaries, and recording-device manufacturer/model. Pool workout details include normalized lap/length offsets, source indexes when recorded, per-length stroke counts, and derived performances. Additional read-only routes expose current personal bests, progression history, upcoming events with descriptive Race Readiness 2.0 evidence, Pool Analytics, and Training Trends. Open-water workout detail continues to expose only non-geographic analytics/splits.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<h2><?php esc_html_e( 'Privacy exclusions', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<p><?php esc_html_e( 'The API does not expose preserved source files or paths, import records, workout notes, open-water latitude/longitude, or GPS trackpoints. Enabling Public Swimming Routes does not change the REST API: geographic route data remains excluded.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<h2><?php esc_html_e( 'Examples', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<p><code>GET <?php echo esc_html( $base . '/workouts?per_page=10&workout_type=pool' ); ?></code></p><p><code>GET <?php echo esc_html( $base . '/workouts/123' ); ?></code></p><p><code>GET <?php echo esc_html( $base . '/personal-bests?course=m' ); ?></code></p><p><code>GET <?php echo esc_html( $base . '/progression?distance=100&course=m&stroke=BR' ); ?></code></p><p><code>GET <?php echo esc_html( $base . '/events?limit=5' ); ?></code></p><p><code>GET <?php echo esc_html( $base . '/analytics/pool?course=m&stroke=BR&months=6' ); ?></code></p><p><code>GET <?php echo esc_html( $base . '/analytics/training-trends?months=6' ); ?></code></p>
			<h2><?php esc_html_e( 'Errors', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<p><?php esc_html_e( 'Unauthenticated requests, users without the required own-results capability, and swimmers who have not enabled REST API Access are denied by WordPress REST permissions. Requesting a workout that does not belong to the authenticated swimmer returns Workout not found (404).', 'chriss-swim-training-progress-evaluation' ); ?></p>
		</div><?php
	}


	public static function settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage swim training settings.', 'chriss-swim-training-progress-evaluation' ) );
		}
		$saved=false;$settings_error=null;$rebuild=null;$rebuild_error=null;
		if(isset($_POST['swimlog_rebuild_action'])&&'rebuild'===sanitize_key(wp_unslash($_POST['swimlog_rebuild_action']))){
			check_admin_referer('swimlog_rebuild_performances');
			require_once SWIMLOG_EVALUATION_DIR.'includes/class-database.php';require_once SWIMLOG_EVALUATION_DIR.'includes/class-evaluator.php';
			$rebuild=Evaluator::rebuild_all_users();if(is_wp_error($rebuild)){$rebuild_error=$rebuild->get_error_message();$rebuild=null;}
		}
		if(isset($_POST['swimlog_settings_action'])&&'save'===sanitize_key(wp_unslash($_POST['swimlog_settings_action']))){
			check_admin_referer('swimlog_save_settings');
			$course=sanitize_key(wp_unslash($_POST['default_course_unit']??'m'));if(!in_array($course,array('m','yd'),true))$course='m';
			$count=max(1,min(50,absint(wp_unslash($_POST['default_event_count']??5))));
			$types = array();
			if ( isset( $_POST['allowed_upload_types'] ) && is_array( $_POST['allowed_upload_types'] ) ) {
				$submitted_types = array_map( 'sanitize_key', wp_unslash( $_POST['allowed_upload_types'] ) );
				$types = array_values( array_intersect( $submitted_types, array( 'fit', 'csv', 'gpx', 'tcx' ) ) );
			}
			if(!$types)$types=array('fit','csv','gpx','tcx');
			$storage_dir=isset($_POST['private_storage_dir'])?sanitize_text_field(wp_unslash($_POST['private_storage_dir'])):'';
			if(defined('SWIMLOG_PRIVATE_STORAGE_DIR')){
				$storage_dir=trim((string)SWIMLOG_PRIVATE_STORAGE_DIR);
			}else{
				require_once SWIMLOG_EVALUATION_DIR.'includes/class-importer.php';
				if($storage_dir!==''){
					$storage_check=Importer::validate_storage_directory($storage_dir,true);
					if(is_wp_error($storage_check))$settings_error=$storage_check->get_error_message();else $storage_dir=$storage_check;
				}
			}
			if(!$settings_error){
				update_option('swimlog_default_course_unit',$course);update_option('swimlog_default_event_count',$count);update_option('swimlog_allowed_upload_types',array_values(array_unique($types)));
				if(!defined('SWIMLOG_PRIVATE_STORAGE_DIR'))update_option('swimlog_private_storage_dir',$storage_dir);
				// Preserve history; destructive uninstall is deliberately not exposed here.
				update_option('swimlog_data_preservation','1');update_option('swimlog_public_results_default','0');$saved=true;
			}
		}
		$course=get_option('swimlog_default_course_unit','m');$count=(int)get_option('swimlog_default_event_count',5);$types=(array)get_option('swimlog_allowed_upload_types',array('fit','csv','gpx','tcx'));
		$storage_locked=defined('SWIMLOG_PRIVATE_STORAGE_DIR');$storage_dir=$storage_locked?trim((string)SWIMLOG_PRIVATE_STORAGE_DIR):trim((string)get_option('swimlog_private_storage_dir',''));
		?><div class="wrap swimlog-admin"><h1><?php esc_html_e('Swim Training Settings','chriss-swim-training-progress-evaluation'); ?></h1><?php Admin_UI::workspace_tabs( 'configuration', 'swimlog-settings' ); ?><?php if($saved):?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('Settings saved.','chriss-swim-training-progress-evaluation'); ?></p></div><?php endif;?><?php if($settings_error):?><div class="notice notice-error"><p><?php echo esc_html($settings_error); ?></p></div><?php endif;?>
		<form method="post"><?php wp_nonce_field('swimlog_save_settings'); ?><input type="hidden" name="swimlog_settings_action" value="save"><h2><?php esc_html_e('Defaults','chriss-swim-training-progress-evaluation'); ?></h2><table class="form-table" role="presentation">
		<tr><th><label for="swimlog-default-course"><?php esc_html_e('Default course','chriss-swim-training-progress-evaluation'); ?></label></th><td><select id="swimlog-default-course" name="default_course_unit"><option value="m" <?php selected($course,'m'); ?>><?php esc_html_e('Meters','chriss-swim-training-progress-evaluation'); ?></option><option value="yd" <?php selected($course,'yd'); ?>><?php esc_html_e('Yards','chriss-swim-training-progress-evaluation'); ?></option></select></td></tr>
		<tr><th><label for="swimlog-event-count"><?php esc_html_e('Upcoming event count','chriss-swim-training-progress-evaluation'); ?></label></th><td><input id="swimlog-event-count" type="number" min="1" max="50" name="default_event_count" value="<?php echo esc_attr($count); ?>"></td></tr></table>
		<h2><?php esc_html_e('Upload Controls','chriss-swim-training-progress-evaluation'); ?></h2><table class="form-table" role="presentation"><tr><th><?php esc_html_e('Allowed workout files','chriss-swim-training-progress-evaluation'); ?></th><td><label><input type="checkbox" name="allowed_upload_types[]" value="fit" <?php checked(in_array('fit',$types,true)); ?>> FIT</label><br><label><input type="checkbox" name="allowed_upload_types[]" value="csv" <?php checked(in_array('csv',$types,true)); ?>> CSV</label><br><label><input type="checkbox" name="allowed_upload_types[]" value="gpx" <?php checked(in_array('gpx',$types,true)); ?>> GPX</label><br><label><input type="checkbox" name="allowed_upload_types[]" value="tcx" <?php checked(in_array('tcx',$types,true)); ?>> TCX</label><p class="description"><?php esc_html_e('At least one type must remain enabled. File content is still validated during import.','chriss-swim-training-progress-evaluation'); ?></p></td></tr>
		<tr><th><label for="swimlog-private-storage"><?php esc_html_e('Private Workout Storage Directory','chriss-swim-training-progress-evaluation'); ?></label></th><td><input id="swimlog-private-storage" class="regular-text code" type="text" name="private_storage_dir" value="<?php echo esc_attr($storage_dir); ?>" <?php disabled($storage_locked); ?>><p class="description"><?php esc_html_e('Absolute server filesystem path outside the public web root. WordPress must be able to create or write to this directory. Original FIT, FIT.GZ, ZIP, CSV, GPX, and TCX uploads are preserved here unchanged.','chriss-swim-training-progress-evaluation'); ?></p><?php if($storage_locked):?><p class="description"><strong><?php esc_html_e('This path is locked by SWIMLOG_PRIVATE_STORAGE_DIR in server configuration.','chriss-swim-training-progress-evaluation'); ?></strong></p><?php elseif($storage_dir===''):?><p class="description"><?php esc_html_e('If left blank, the plugin will try to derive a private directory one level above the web document root.','chriss-swim-training-progress-evaluation'); ?></p><?php endif;?></td></tr></table>
		<h2><?php esc_html_e('Privacy and Data Preservation','chriss-swim-training-progress-evaluation'); ?></h2><table class="form-table" role="presentation"><tr><th><?php esc_html_e('Public Results default','chriss-swim-training-progress-evaluation'); ?></th><td><strong><?php esc_html_e('OFF','chriss-swim-training-progress-evaluation'); ?></strong><p class="description"><?php esc_html_e('New swimmers remain private until they explicitly enable Public Results on Swimmer Configuration.','chriss-swim-training-progress-evaluation'); ?></p></td></tr><tr><th><?php esc_html_e('Historical data','chriss-swim-training-progress-evaluation'); ?></th><td><strong><?php esc_html_e('Preserve data','chriss-swim-training-progress-evaluation'); ?></strong><p class="description"><?php esc_html_e('Deactivation, normal updates, and derived-performance rebuilds do not delete workout history, original source files, normalized laps or lengths, locations, or events. Data preservation remains enabled.','chriss-swim-training-progress-evaluation'); ?></p></td></tr></table>
		<?php submit_button(__('Save Settings','chriss-swim-training-progress-evaluation')); ?></form>
		<hr><section class="swimlog-performance-maintenance" aria-labelledby="swimlog-performance-maintenance-title"><h2 id="swimlog-performance-maintenance-title"><?php esc_html_e('Performance Maintenance','chriss-swim-training-progress-evaluation'); ?></h2>
		<p><?php esc_html_e('Recalculate performance results and personal-best flags from the stored workout history for every swimmer. Use this when calculated results need refreshing. Recorded workouts and original source files remain unchanged.','chriss-swim-training-progress-evaluation'); ?></p>
		<div class="notice notice-info inline"><p><strong><?php esc_html_e('Historical data is protected.','chriss-swim-training-progress-evaluation'); ?></strong> <?php esc_html_e('This operation replaces only derived performance records. It does not delete or modify original FIT/CSV/GPX/TCX source files, imports, workouts, laps, lengths, locations, events, or swimmer privacy settings.','chriss-swim-training-progress-evaluation'); ?></p></div>
		<?php if($rebuild_error):?><div class="notice notice-error inline"><p><?php echo esc_html($rebuild_error); ?></p></div><?php endif;?>
		<?php if($rebuild):?><div class="notice notice-success inline"><p><?php /* translators: 1: swimmers rebuilt, 2: workouts processed, 3: derived performances generated, 4: previous derived rows replaced. */ echo esc_html(sprintf(__('Rebuild complete: %1$d swimmers, %2$d workouts processed, and %3$d derived performances generated. %4$d previous derived performance rows were replaced.','chriss-swim-training-progress-evaluation'),$rebuild['users'],$rebuild['workouts'],$rebuild['performances'],$rebuild['deleted'])); ?></p></div><?php endif;?>
		<form method="post"><?php wp_nonce_field('swimlog_rebuild_performances'); ?><input type="hidden" name="swimlog_rebuild_action" value="rebuild"><?php submit_button(__('Rebuild Derived Performances','chriss-swim-training-progress-evaluation'),'secondary','submit',false,array('onclick'=>"return confirm('".esc_js(__('Rebuild all derived performances and personal-best flags? Historical workout and source data will not be changed.','chriss-swim-training-progress-evaluation'))."');")); ?></form></section>
		</div><?php
	}
}



