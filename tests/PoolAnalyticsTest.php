<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Pool_Analytics;

final class PoolAnalyticsTest extends TestCase {
	private function row( $overrides = array() ) {
		return (object) array_merge(
			array(
				'workout_id' => 1,
				'workout_start' => '2026-10-01 06:00:00',
				'pool_length_unit' => 'm',
				'original_pool_length' => 25,
				'pool_length_m' => 25,
				'sequence_no' => 1,
				'distance_m' => 25,
				'elapsed_time_ms' => 20000,
				'stroke' => 'BR',
				'stroke_count' => 10,
				'length_type' => 'active',
			),
			$overrides
		);
	}

	public function test_analytics_keep_pool_lengths_courses_and_strokes_separate() {
		$rows = array(
			$this->row(),
			$this->row( array( 'workout_id' => 2, 'workout_start' => '2026-10-02 06:00:00', 'elapsed_time_ms' => 21000, 'stroke_count' => 11 ) ),
			$this->row( array( 'workout_id' => 3, 'original_pool_length' => 50, 'pool_length_m' => 50, 'distance_m' => 50, 'elapsed_time_ms' => 40000, 'stroke_count' => 20 ) ),
			$this->row( array( 'workout_id' => 4, 'pool_length_unit' => 'yd', 'original_pool_length' => 25, 'pool_length_m' => 22.86, 'distance_m' => 22.86, 'elapsed_time_ms' => 19000, 'stroke' => 'FR', 'stroke_count' => 9 ) ),
		);
		$groups = Pool_Analytics::aggregate_rows( $rows );
		$this->assertCount( 3, $groups );

		$meter25 = null;
		foreach ( $groups as $group ) {
			if ( 'm' === $group['course_unit'] && 25.0 === $group['pool_length'] && 'BR' === $group['stroke'] ) $meter25 = $group;
		}
		$this->assertNotNull( $meter25 );
		$this->assertSame( 2, $meter25['workout_count'] );
		$this->assertSame( 2, $meter25['active_lengths'] );
		$this->assertSame( 82000, $meter25['avg_pace_100_ms'] );
		$this->assertSame( 80000, $meter25['best_pace_100_ms'] );
		$this->assertEqualsWithDelta( 10.5, $meter25['avg_stroke_count'], 0.001 );
		$this->assertEqualsWithDelta( 10.5, $meter25['normalized_strokes_per_25'], 0.001 );
		$this->assertEqualsWithDelta( 31.0, $meter25['avg_swolf'], 0.001 );
		$this->assertEqualsWithDelta( 100.0, $meter25['stroke_count_coverage_percent'], 0.001 );
		$this->assertEqualsWithDelta( 2.439, $meter25['pace_consistency_cv'], 0.01 );
	}

	public function test_missing_stroke_counts_remain_missing_and_are_not_invented() {
		$groups = Pool_Analytics::aggregate_rows(
			array(
				$this->row( array( 'stroke_count' => null ) ),
				$this->row( array( 'sequence_no' => 2, 'elapsed_time_ms' => 22000, 'stroke_count' => null ) ),
			)
		);
		$this->assertCount( 1, $groups );
		$group = $groups[0];
		$this->assertSame( 2, $group['timed_lengths'] );
		$this->assertSame( 0, $group['stroke_count_lengths'] );
		$this->assertNull( $group['avg_stroke_count'] );
		$this->assertNull( $group['normalized_strokes_per_25'] );
		$this->assertNull( $group['avg_swolf'] );
		$this->assertEqualsWithDelta( 0.0, $group['stroke_count_coverage_percent'], 0.001 );
	}

	public function test_rest_lengths_are_excluded_and_untimed_active_distance_is_preserved() {
		$groups = Pool_Analytics::aggregate_rows(
			array(
				$this->row( array( 'length_type' => 'rest', 'distance_m' => 0, 'elapsed_time_ms' => 30000, 'stroke_count' => null ) ),
				$this->row( array( 'sequence_no' => 2, 'elapsed_time_ms' => null, 'stroke_count' => null ) ),
				$this->row( array( 'sequence_no' => 3, 'elapsed_time_ms' => 20000, 'stroke_count' => null ) ),
			)
		);
		$this->assertCount( 1, $groups );
		$group = $groups[0];
		$this->assertSame( 2, $group['active_lengths'] );
		$this->assertSame( 50.0, $group['distance_native'] );
		$this->assertSame( 1, $group['timed_lengths'] );
		$this->assertSame( 80000, $group['avg_pace_100_ms'] );
		$this->assertNull( $group['pace_consistency_cv'] );
	}

	public function test_monthly_trends_use_the_same_metric_rules_as_summary() {
		$groups = Pool_Analytics::aggregate_rows(
			array(
				$this->row( array( 'workout_start' => '2026-09-15 06:00:00' ) ),
				$this->row( array( 'workout_start' => '2026-10-15 06:00:00', 'workout_id' => 2, 'elapsed_time_ms' => 22500, 'stroke_count' => 12 ) ),
			)
		);
		$this->assertCount( 1, $groups );
		$this->assertCount( 2, $groups[0]['months'] );
		$this->assertSame( '2026-09', $groups[0]['months'][0]['month'] );
		$this->assertSame( '2026-10', $groups[0]['months'][1]['month'] );
		$this->assertSame( 90000, $groups[0]['months'][1]['avg_pace_100_ms'] );
		$this->assertEqualsWithDelta( 34.5, $groups[0]['months'][1]['avg_swolf'], 0.001 );
	}

	public function test_repeat_analysis_uses_only_comparable_timed_repetitions_and_measured_stroke_counts() {
		$rows = array(
			$this->row( array( 'workout_id' => 1, 'sequence_no' => 1, 'workout_start' => '2026-10-05 06:00:00', 'elapsed_time_ms' => 20000, 'stroke_count' => 10 ) ),
			$this->row( array( 'workout_id' => 1, 'sequence_no' => 2, 'workout_start' => '2026-10-05 06:00:00', 'elapsed_time_ms' => 22000, 'stroke_count' => 11 ) ),
			$this->row( array( 'workout_id' => 2, 'sequence_no' => 1, 'workout_start' => '2026-10-06 06:00:00', 'elapsed_time_ms' => 30000, 'stroke_count' => 13 ) ),
			$this->row( array( 'workout_id' => 2, 'sequence_no' => 2, 'workout_start' => '2026-10-06 06:00:00', 'elapsed_time_ms' => null, 'stroke_count' => null ) ),
			$this->row( array( 'workout_id' => 3, 'sequence_no' => 1, 'workout_start' => '2026-10-07 06:00:00', 'pool_length_unit' => 'yd', 'original_pool_length' => 25, 'pool_length_m' => 22.86, 'distance_m' => 22.86, 'elapsed_time_ms' => 19000, 'stroke' => 'FR' ) ),
			$this->row( array( 'workout_id' => 3, 'sequence_no' => 2, 'workout_start' => '2026-10-07 06:00:00', 'pool_length_unit' => 'yd', 'original_pool_length' => 25, 'pool_length_m' => 22.86, 'distance_m' => 22.86, 'elapsed_time_ms' => 20000, 'stroke' => 'FR' ) ),
			$this->row( array( 'workout_id' => 4, 'stroke' => 'MIXED' ) ),
			$this->row( array( 'workout_id' => 5, 'stroke' => 'UNKNOWN' ) ),
			$this->row( array( 'workout_id' => 6, 'original_pool_length' => 0, 'pool_length_m' => 0 ) ),
		);
		$analysis = Pool_Analytics::aggregate_repetition_rows( $rows, array( 'start' => '2026-10-01 00:00:00', 'end' => '2026-10-31 23:59:59' ) );
		$this->assertCount( 2, $analysis['rows'], 'Meter and yard course groups remain separate.' );
		$meters = $analysis['rows'][0];
		$this->assertSame( 'm', $meters['course_unit'] );
		$this->assertSame( 1, $meters['repeat_workout_count'], 'A workout with one timed length is excluded from pace repetition metrics.' );
		$this->assertSame( 2, $meters['timed_repetition_count'] );
		$this->assertSame( 84000, $meters['avg_pace_100_ms'] );
		$this->assertEqualsWithDelta( 4.7619, $meters['avg_workout_pace_cv'], 0.001 );
		$this->assertSame( 3, $meters['stroke_count_samples'], 'Only recorded stroke counts from otherwise comparable lengths contribute.' );
		$this->assertEqualsWithDelta( 11.3333, $meters['avg_stroke_count'], 0.001 );
		$this->assertSame( 1, $analysis['excluded']['single_timed_repeat_workout'] );
		$this->assertSame( 1, $analysis['excluded']['untimed_repetition'] );
		$this->assertSame( 1, $analysis['excluded']['mixed_stroke'] );
		$this->assertSame( 1, $analysis['excluded']['unknown_stroke'] );
		$this->assertSame( 1, $analysis['excluded']['missing_pool_length'] );
	}

	public function test_monthly_repeat_pace_and_stroke_changes_use_only_adjacent_complete_months() {
		$rows = array();
		foreach ( array( '2026-09' => array( 20000, 12 ), '2026-10' => array( 19000, 11 ) ) as $month => $values ) {
			$rows[] = $this->row( array( 'workout_id' => 1, 'sequence_no' => 1, 'workout_start' => $month . '-05 06:00:00', 'stroke' => 'FR', 'elapsed_time_ms' => $values[0], 'stroke_count' => $values[1] ) );
			$rows[] = $this->row( array( 'workout_id' => 1, 'sequence_no' => 2, 'workout_start' => $month . '-05 06:00:00', 'stroke' => 'FR', 'elapsed_time_ms' => $values[0], 'stroke_count' => $values[1] ) );
		}
		$window = array( 'start' => '2026-09-01 00:00:00', 'end' => '2026-10-31 23:59:59' );
		$analysis = Pool_Analytics::aggregate_repetition_rows( $rows, $window );
		$this->assertCount( 2, $analysis['rows'] );
		$october = $analysis['rows'][1];
		$this->assertSame( '2026-10', $october['month'] );
		$this->assertSame( '2026-09', $october['previous_month'] );
		$this->assertSame( -4000, $october['pace_change_ms'] );
		$this->assertSame( -5.0, $october['pace_change_percent'] );
		$this->assertSame( -1.0, $october['stroke_count_change'] );

		$partial_window = Pool_Analytics::aggregate_repetition_rows( $rows, array( 'start' => '2026-09-15 00:00:00', 'end' => '2026-10-20 23:59:59' ) );
		$this->assertNull( $partial_window['rows'][1]['previous_month'] );
		$this->assertNull( $partial_window['rows'][1]['pace_change_ms'], 'Partial calendar months are not used for interval comparisons.' );
	}

	public function test_repeat_analysis_ui_explains_comparison_eligibility_and_exclusions() {
		$analytics_admin = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-analytics.php' );
		$this->assertStringContainsString( 'Comparable Repeat-Length Trends', $analytics_admin );
		$this->assertStringContainsString( 'at least two comparable timed repetitions', $analytics_admin );
		$this->assertStringContainsString( 'adjacent complete calendar months', $analytics_admin );
		$this->assertStringContainsString( 'does not reconstruct prescribed sets', $analytics_admin );
		$this->assertStringContainsString( 'Excluded or unmeasured readings', $analytics_admin );
	}

	public function test_database_query_is_user_scoped_pool_only_and_source_agnostic() {
		$code = file_get_contents( dirname( __DIR__ ) . '/includes/class-pool-analytics.php' );
		$this->assertStringContainsString( 'WHERE w.user_id=%d', $code );
		$this->assertStringContainsString( "w.workout_type='pool'", $code );
		$this->assertStringContainsString( "n.length_type='active'", $code );
		$this->assertStringContainsString( 'w.pool_length_unit=%s', $code );
		$this->assertStringContainsString( 'w.workout_start >= %s', $code );
		$this->assertStringContainsString( 'w.workout_start <= %s', $code );
		$this->assertStringNotContainsString( "source_type='import'", $code );
	}

	public function test_admin_page_documents_metric_provenance_and_comparison_limits() {
		$admin = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin.php' );
		$analytics_admin = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-analytics.php' );
		$this->assertStringContainsString( "'swimlog-pool-analytics', array( \$this, 'pool_analytics' )", $admin );
		$this->assertStringContainsString( 'public function pool_analytics()', $admin );
		$this->assertStringContainsString( 'Missing timing and stroke-count data are never estimated.', $analytics_admin );
		$this->assertStringContainsString( 'SWOLF is elapsed seconds plus recorded strokes for the same length and is pool-length dependent', $analytics_admin );
	}
}
