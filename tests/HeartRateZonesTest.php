<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Heart_Rate_Zones;

require_once dirname( __DIR__ ) . '/includes/class-heart-rate-zones.php';

final class HeartRateZonesTest extends TestCase {
	public function test_zone_starts_are_five_ordered_integer_bpm_boundaries() {
		$this->assertSame( array( 79, 95, 111, 126, 142 ), Heart_Rate_Zones::sanitize_starts( array( '79', '95', '111', '126', '142' ) ) );
		$this->assertSame( array(), Heart_Rate_Zones::sanitize_starts( array( '', '', '', '', '' ) ) );
		$this->assertInstanceOf( \WP_Error::class,  Heart_Rate_Zones::sanitize_starts( array( 79, 95, 95, 126, 142 ) ) );
		$this->assertInstanceOf( \WP_Error::class, Heart_Rate_Zones::sanitize_starts( array( 79, 95, 111, 126 ) ) );
	}

	public function test_time_in_zones_uses_measured_intervals_and_separates_below_zone_one() {
		$samples = array(
			array( 'timestamp' => 1000, 'bpm' => 70 ),
			array( 'timestamp' => 1005, 'bpm' => 79 ),
			array( 'timestamp' => 1010, 'bpm' => 95 ),
			array( 'timestamp' => 1015, 'bpm' => 126 ),
			array( 'timestamp' => 1020, 'bpm' => 142 ),
		);
		$result = Heart_Rate_Zones::analyze( $samples, array( 79, 95, 111, 126, 142 ), 20000 );
		$this->assertSame( 20000, $result['coverage_ms'] );
		$this->assertSame( 5000, $result['below_zone_one_ms'] );
		$this->assertSame( 5000, $result['zones'][0]['duration_ms'] );
		$this->assertSame( 5000, $result['zones'][1]['duration_ms'] );
		$this->assertSame( 5000, $result['zones'][3]['duration_ms'] );
		$this->assertEquals( 100.0, $result['coverage_percent'] );
	}

	public function test_long_gaps_and_unobserved_edges_are_not_filled_or_extrapolated() {
		$samples = array(
			array( 'timestamp' => 1000, 'bpm' => 80 ),
			array( 'timestamp' => 1005, 'bpm' => 100 ),
			array( 'timestamp' => 1025, 'bpm' => 105 ),
			array( 'timestamp' => 1030, 'bpm' => 110 ),
		);
		$result = Heart_Rate_Zones::analyze( $samples, array( 79, 95, 111, 126, 142 ), 30000 );
		$this->assertSame( 10000, $result['coverage_ms'] );
		$this->assertSame( 20000, $result['unmeasured_ms'] );
		$this->assertSame( 5000, $result['zones'][0]['duration_ms'] );
		$this->assertSame( 5000, $result['zones'][1]['duration_ms'] );
	}

	public function test_zero_and_out_of_range_samples_are_ignored() {
		$samples = array(
			array( 'timestamp' => 1000, 'bpm' => 0 ),
			array( 'timestamp' => 1001, 'bpm' => 80 ),
			array( 'timestamp' => 1002, 'bpm' => 100 ),
			array( 'timestamp' => 1003, 'bpm' => 255 ),
			array( 'timestamp' => 1004, 'bpm' => 100 ),
		);
		$result = Heart_Rate_Zones::analyze( $samples, array( 79, 95, 111, 126, 142 ), 10000 );
		$this->assertSame( 3000, $result['coverage_ms'] );
		$this->assertSame( 1000, $result['zones'][0]['duration_ms'] );
		$this->assertSame( 2000, $result['zones'][1]['duration_ms'] );
	}
}
