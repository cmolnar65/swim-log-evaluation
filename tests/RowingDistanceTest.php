<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Rowing_Distance;

require_once dirname( __DIR__ ) . '/includes/class-rowing-distance.php';

final class RowingDistanceTest extends TestCase {
	public function test_distance_units_are_normalized_to_meters() {
		$this->assertSame( 5000.0, Rowing_Distance::meters( '5', 'km' ) );
		$this->assertSame( 1609.344, Rowing_Distance::meters( '1', 'mi' ) );
		$this->assertSame( 123.457, Rowing_Distance::meters( '123.4567', 'm' ) );
		$this->assertSame( 0.0, Rowing_Distance::meters( 0, 'm' ) );
		$this->assertSame( '5000', Rowing_Distance::input_value( '5000.000' ) );
		$this->assertSame( '12.34', Rowing_Distance::input_value( '12.340' ) );
		$this->assertSame( '0', Rowing_Distance::input_value( '0.000' ) );
		$this->assertSame( '', Rowing_Distance::input_value( null ) );
	}

	public function test_invalid_distances_and_units_are_rejected() {
		foreach ( array( '', 'invalid', '-1', INF, NAN, '10000000', array(), null ) as $value ) {
			$this->assertTrue( is_wp_error( Rowing_Distance::meters( $value, 'm' ) ) );
		}
		$this->assertTrue( is_wp_error( Rowing_Distance::meters( '1', 'yards' ) ) );
		$this->assertTrue( is_wp_error( Rowing_Distance::meters( '10000', 'km' ) ) );
	}
}
