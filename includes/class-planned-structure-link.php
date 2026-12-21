<?php
namespace SwimLogEvaluation;
require_once __DIR__ . '/class-workout-visibility.php';
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Owner-scoped plan-to-structure association stored on the private structure post.
 * No planned-workout schema migration or changes to written instructions.
 */
final class Planned_Structure_Link {
    const META_KEY = '_swimlog_planned_workout_id';

    public static function for_plan( $plan_id, $owner_id ) {
        $plan = Planned_Workout::get_for_user( absint( $plan_id ), absint( $owner_id ) );
        if ( ! $plan ) return new \WP_Error( 'swimlog_plan_not_found', 'Planned workout not found.' );
        $posts = get_posts( array(
            'post_type' => Structured_Workout_Store::POST_TYPE,
            'post_status' => 'private',
            'author' => absint( $owner_id ),
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Existing association metadata queried through core, constrained to private structures and one owner; two IDs detect corrupt duplicate links.
            'meta_key' => self::META_KEY,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Exact validated plan ID is required to preserve existing associations; same bounded owner-scoped lookup.
            'meta_value' => (string) absint( $plan_id ),
            'posts_per_page' => 2,
            'fields' => 'ids',
        ) );
        if ( count( $posts ) > 1 ) return new \WP_Error( 'swimlog_plan_multiple_structures', 'Multiple structures are linked to this plan.' );
        if ( ! $posts ) return null;
        return Structured_Workout_Store::get( (int) $posts[0], $owner_id );
    }

    public static function attach( $plan_id, $structure_id, $owner_id ) {
        $authority = Workout_Visibility::owner_error($owner_id); if ($authority) return $authority;
        $plan_id = absint( $plan_id );
        $structure_id = absint( $structure_id );
        $owner_id = absint( $owner_id );
        if ( ! $owner_id || ! user_can( $owner_id, 'swimlog_manage_own_workouts' ) ) {
            return new \WP_Error( 'swimlog_link_permission', 'Permission denied.' );
        }
        $plan = Planned_Workout::get_for_user( $plan_id, $owner_id );
        if ( ! $plan ) {
            return new \WP_Error( 'swimlog_link_plan', 'Planned workout not found.' );
        }
        if ( 'indoor_rowing' === $plan->workout_type ) {
            return new \WP_Error( 'swimlog_link_type', __( 'Swimming prescriptions cannot be linked to indoor rowing plans.', 'chriss-swim-training-progress-evaluation' ) );
        }
        $structure = Structured_Workout_Store::get( $structure_id, $owner_id );
        if ( is_wp_error( $structure ) ) return $structure;
        $existing = self::for_plan( $plan_id, $owner_id );
        if ( is_wp_error( $existing ) ) return $existing;
        if ( $existing ) {
            $locked = Structured_Workout_Store::is_locked( $existing['id'], $owner_id );
            if ( is_wp_error( $locked ) ) return $locked;
            if ( $locked && (int) $existing['id'] !== $structure_id ) return new \WP_Error( 'swimlog_structure_locked', 'A recorded-swim prescription cannot be replaced.' );
        }
        if ( $existing && (int) $existing['id'] !== $structure_id ) {
            return new \WP_Error( 'swimlog_link_existing', 'Unlink the current structure before linking another.' );
        }
        $linked_plan = absint( get_post_meta( $structure_id, self::META_KEY, true ) );
        if ( $linked_plan && $linked_plan !== $plan_id ) {
            return new \WP_Error( 'swimlog_link_used', 'This structure belongs to another planned workout.' );
        }
        if ( ! $linked_plan && ! update_post_meta( $structure_id, self::META_KEY, $plan_id ) ) {
            return new \WP_Error( 'swimlog_link_failed', 'Could not link structured workout.' );
        }
        return true;
    }

    /** Preserve legacy/current recorded history before a plan clears or loses its match. */
    public static function preserve_recorded_lock( $plan_id, $owner_id ) {
        $authority = Workout_Visibility::owner_error($owner_id); if ($authority) return $authority;
        $plan = Planned_Workout::get_for_user( $plan_id, $owner_id );
        if ( ! $plan ) return new \WP_Error( 'swimlog_plan_not_found', 'Planned workout not found.' );
        if ( empty( $plan->completed_workout_id ) ) return true;
        $structure = self::for_plan( $plan_id, $owner_id );
        if ( is_wp_error( $structure ) ) return $structure;
        if ( ! $structure ) return true;
        require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-store.php';
        if ( absint( get_post_meta( $structure['id'], Structured_Workout_Store::META_RECORDED, true ) ) ) return true;
        update_post_meta( $structure['id'], Structured_Workout_Store::META_RECORDED, absint( $plan->completed_workout_id ) );
        if ( ! absint( get_post_meta( $structure['id'], Structured_Workout_Store::META_RECORDED, true ) ) ) {
            return new \WP_Error( 'swimlog_structure_history', 'Could not preserve recorded-swim prescription history. The planned workout was not changed.' );
        }
        return true;
    }

    public static function detach( $plan_id, $owner_id ) {
        $authority = Workout_Visibility::owner_error($owner_id); if ($authority) return $authority;
        $existing = self::for_plan( $plan_id, $owner_id );
        if ( is_wp_error( $existing ) ) return $existing;
        if ( ! $existing ) return true;
        // Preserve the historical workout reference before removing the plan link.
        // The structure remains locked by META_RECORDED when it has recorded history.
        $history = self::preserve_recorded_lock( $plan_id, $owner_id );
        if ( is_wp_error( $history ) ) return $history;
        delete_post_meta( $existing['id'], self::META_KEY, absint( $plan_id ) );
        return true;
    }
}

