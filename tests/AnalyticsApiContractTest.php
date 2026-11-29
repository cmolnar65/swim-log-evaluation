<?php
use PHPUnit\Framework\TestCase;

final class AnalyticsApiContractTest extends TestCase {
	public function test_analytics_routes_are_owner_scoped_and_return_private_no_store_responses() {
		$api = file_get_contents( dirname( __DIR__ ) . '/includes/class-rest-api.php' );
		foreach ( array( 'personal_bests', 'progression', 'events', 'pool_analytics', 'training_trends' ) as $callback ) {
			$this->assertStringContainsString( "'callback'=>array(__CLASS__,'" . $callback . "')", $api );
			$this->assertStringContainsString( "'permission_callback'=>array(__CLASS__,'permission')", $api );
			$start = strpos( $api, 'public static function ' . $callback . '(' );
			$end = strpos( $api, "\n public static function ", $start + 1 );
			$body = false === $end ? substr( $api, $start ) : substr( $api, $start, $end - $start );
			$this->assertStringContainsString( "header('Cache-Control','private, no-store')", $body, $callback . ' must not be cached' );
		}
		$this->assertStringNotContainsString( "'user'=>array", substr( $api, strpos( $api, "'/personal-bests'" ), strpos( $api, "'/calendar'" ) - strpos( $api, "'/personal-bests'" ) ) );
		$this->assertStringContainsString( 'Records::personal_bests($uid,$course)', $api );
		$this->assertStringContainsString( 'Records::progression($uid,$distance,$course,$stroke)', $api );
		$this->assertStringContainsString( 'Pool_Analytics::for_user(get_current_user_id(),$filters)', $api );
		$this->assertStringContainsString( 'Training_Trends::for_user(get_current_user_id(),$months)', $api );
	}

	public function test_analytics_documentation_describes_repeat_trends_and_private_data_scopes() {
		$doc = file_get_contents( dirname( __DIR__ ) . '/REST-API.md' );
		foreach ( array(
			'`repeat_trends`',
			'`rows[]`',
			'`excluded`',
			'`single_timed_repeat_workout`',
			'`pace_cv_change_percentage_points`',
			'adjacent complete calendar months',
			'`Cache-Control: private, no-store`',
			'`health:read`',
			'`location:read`',
		) as $contract ) {
			$this->assertStringContainsString( $contract, $doc, 'Missing analytics API contract: ' . $contract );
		}
		$this->assertStringContainsString( '`Pool_Analytics`, and `Training_Trends` services', $doc );
	}

	public function test_personal_best_progression_returns_the_records_service_result() {
		$records = file_get_contents( dirname( __DIR__ ) . '/includes/class-records.php' );
		$history_start = strpos( $records, 'public static function history(' );
		$history = substr( $records, $history_start );
		$this->assertStringContainsString( 'return Database::read(', $history );
		$this->assertStringNotContainsString( 'returnDatabase::read(', $history );
	}
}
