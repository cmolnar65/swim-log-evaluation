<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Garmin_Measurement_Import as Importer;
require_once dirname( __DIR__ ) . '/includes/class-health-measurement-store.php';
require_once dirname( __DIR__ ) . '/includes/class-garmin-measurement-import.php';

final class GarminMeasurementImportTest extends TestCase {
    public function test_range_is_strict_bounded_and_requires_supported_categories() {
        $this->assertCount( 7, Importer::range( '2026-01-01', '2026-01-07', array( 'weight' ) ) );
        $this->assertCount( 1, Importer::range( '2026-01-01', '2026-01-01', array( 'weight', 'body_composition', 'spo2', 'heart_rate' ) ) );
        foreach ( array(
            array( '2026-01-01', '2026-01-08', array( 'weight' ) ),
            array( '2026-02-30', '2026-03-01', array( 'weight' ) ),
            array( '2026-01-02', '2026-01-01', array( 'weight' ) ),
            array( '2099-01-01', '2099-01-01', array( 'weight' ) ),
            array( '2026-01-01', '2026-01-01', array() ),
            array( '2026-01-01', '2026-01-01', array( 'blood_pressure' ) ),
            array( '2026-01-01', '2026-01-01', array( array( 'weight' ) ) ),
        ) as $args ) $this->assertTrue( is_wp_error( Importer::range( ...$args ) ) );
    }

    public function test_explicit_offsets_and_documented_gmt_are_normalized_without_guessing_epochs() {
        $this->assertSame( '2026-10-01T06:00:00.123Z', Importer::source_utc( '2026-10-01T00:00:00.123-0600' ) );
        $this->assertSame( '2026-10-01T06:00:00Z', Importer::source_utc( '2026-10-01T06:00:00', true ) );
        $this->assertTrue( is_wp_error( Importer::source_utc( '2026-10-01T06:00:00' ) ) );
        $this->assertTrue( is_wp_error( Importer::source_utc( 1790834400000, true ) ) );
        $this->assertTrue( is_wp_error( Importer::source_utc( '2026-10-01T00:00:00+14:30' ) ) );
        $this->assertTrue( is_wp_error( Importer::source_utc( '2026-02-30T00:00:00Z' ) ) );
    }

    public function test_weight_entries_keep_individual_readings_in_documented_kg() {
        $data = array(
            array( 'calendarDate' => '2026-10-01', 'timestampGMT' => '2026-10-01T06:00:00Z', 'date' => '2026-10-01T00:00:00', 'weight' => 82.125 ),
            array( 'calendarDate' => '2026-10-01', 'timestampGMT' => '2026-10-01T07:00:00Z', 'weight' => 82.125 ),
            array( 'calendarDate' => '2026-10-02', 'timestampGMT' => '2026-10-02T06:00:00Z', 'weight' => 81 ),
        );
        $result = Importer::normalize( 'weight', '2026-10-01', $data, '2026-10-02T12:00:00Z' );
        $this->assertCount( 2, $result['observations'] );
        $this->assertSame( 'kg', $result['observations'][0]['values']['weight']['unit'] );
        $this->assertSame( 1, $result['excluded'] );
        $this->assertSame( array(), $result['report']['summary'] );
    }

    public function test_composition_imports_bmi_without_guessing_other_units() {
        $data = array( array( 'calendarDate' => '2026-10-01', 'timestampGMT' => '2026-10-01T06:00:00Z', 'bmi' => 24.1, 'boneMass' => 4000, 'bodyFat' => 19 ) );
        $result = Importer::normalize( 'body_composition', '2026-10-01', $data, '2026-10-02T12:00:00Z' );
        $this->assertSame( array( 'bmi' ), array_keys( $result['observations'][0]['values'] ) );
        $this->assertSame( 2, $result['excluded'] );
    }

    public function test_spo2_preserves_provider_summary_roles_and_excludes_unverified_samples() {
        $data = array( 'calendarDate' => '2026-10-01', 'averageSpO2' => 96.4, 'lowestSpO2' => 91, 'latestSpO2' => 98, 'avgSleepSpO2' => 95.2, 'lastSevenDaysAvgSpO2' => 96.8, 'spO2SingleValues' => array( array( 1790834400000, 94 ), array( 1790838000000, 98 ) ), 'spO2HourlyAverages' => array( array( 1790834400000, 96 ) ), 'startTimestampGMT' => '2026-10-01T06:00:00', 'startTimestampLocal' => '2026-10-01T00:00:00', 'sleepStartTimestampGMT' => '2026-10-01T06:00:00' );
        $result = Importer::normalize( 'spo2', '2026-10-01', $data, '2026-10-02T12:00:00Z' );
        $this->assertSame( '96.4', $result['report']['summary']['average']['value'] );
        $this->assertSame( '96.8', $result['report']['summary']['seven_day_average']['value'] );
        $this->assertSame( '95.2', $result['report']['summary']['sleep_average']['value'] );
        $this->assertSame( '2026-10-01T06:00:00Z', $result['report']['context']['sleep_start_utc'] );
        $this->assertSame( '2026-10-01T00:00:00', $result['report']['context']['window_start_local'] );
        $this->assertCount( 0, $result['observations'] );
        $this->assertSame( 3, $result['excluded'] );
    }

    public function test_daily_resting_heart_rate_uses_only_verified_resting_fields() {
        $data = array( 'calendarDate' => '2026-10-01', 'restingHeartRate' => 52, 'lastSevenDaysAvgRestingHeartRate' => 55, 'maxHeartRate' => 143, 'minHeartRate' => 42 );
        $result = Importer::normalize( 'heart_rate', '2026-10-01', $data, '2026-10-02T12:00:00Z' );
        $this->assertSame( array(), $result['observations'] );
        $this->assertSame( '52', $result['report']['summary']['resting']['value'] );
        $this->assertSame( 'bpm', $result['report']['summary']['resting']['unit'] );
        $this->assertSame( '55', $result['report']['summary']['seven_day_average']['value'] );
        $this->assertSame( 2, $result['excluded'] );
        $this->assertFalse( $result['empty'] );
        $this->assertTrue( is_wp_error( Importer::normalize( 'heart_rate', '2026-10-01', array( 'calendarDate' => '2026-10-02', 'restingHeartRate' => 52 ), '2026-10-02T12:00:00Z' ) ) );
        $invalid = Importer::normalize( 'heart_rate', '2026-10-01', array( 'calendarDate' => '2026-10-01', 'restingHeartRate' => 256 ), '2026-10-02T12:00:00Z' );
        $this->assertSame( array(), $invalid['report']['summary'] );
        $this->assertSame( 1, $invalid['excluded'] );
        $this->assertTrue( Importer::normalize( 'heart_rate', '2026-10-01', array(), '2026-10-02T12:00:00Z' )['empty'] );
    }

    public function test_empty_and_unsupported_data_do_not_become_zero_measurements() {
        $empty = Importer::normalize( 'weight', '2026-10-01', array(), '2026-10-02T12:00:00Z' );
        $this->assertTrue( $empty['empty'] );
        $bad = Importer::normalize( 'spo2', '2026-10-01', array( 'calendarDate' => '2026-10-01', 'averageSpO2' => 0, 'latestSpO2' => 101 ), '2026-10-02T12:00:00Z' );
        $this->assertTrue( $bad['empty'] );
        $this->assertSame( 2, $bad['excluded'] );
        $this->assertTrue( is_wp_error( Importer::normalize( 'spo2', '2026-10-01', array( 'calendarDate' => '2026-10-02', 'averageSpO2' => 97 ), '2026-10-02T12:00:00Z' ) ) );
    }

    public function test_provider_float_precision_is_canonical_and_repeatable() {
        $data = array( 'calendarDate' => '2026-10-01', 'averageSpO2' => 96.33333333333333, 'avgSleepSpO2' => 95.12345678912345, 'latestSpO2' => 98 );
        $result = Importer::normalize( 'spo2', '2026-10-01', $data, '2026-10-02T12:00:00Z' );
        $values = \SwimLogEvaluation\Health_Measurement_Store::normalize_values( 'spo2', $result['report']['summary'], true );
        $this->assertFalse( is_wp_error( $values ) );
        $this->assertSame( '96.333333333', $values['average']['value'] );
        $this->assertSame( '95.123456789', $values['sleep_average']['value'] );
        $this->assertSame( '98', $values['latest']['value'] );
        $repeat = Importer::normalize( 'spo2', '2026-10-01', $data, '2026-10-02T12:00:00Z' );
        $this->assertSame( $result, $repeat );
        $weight = Importer::normalize( 'weight', '2026-10-01', array( array( 'calendarDate' => '2026-10-01', 'timestampGMT' => '2026-10-01T06:00:00Z', 'weight' => 82.12345678912345 ) ), '2026-10-02T12:00:00Z' );
        $this->assertCount( 1, $weight['observations'] );
        $this->assertSame( '82.123456789', $weight['observations'][0]['values']['weight']['value'] );
    }

    public function test_live_weight_millisecond_format_preserves_utc_and_provider_day() {
        $entry = array( 'calendarDate' => '2018-01-01', 'timestampGMT' => 1514786400123, 'date' => 1514764800123, 'weight' => 82125.0, 'bmi' => 24.1 );
        foreach ( array( 'weight', 'body_composition' ) as $category ) {
            $result = Importer::normalize( $category, '2018-01-01', array( $entry ), '2026-10-02T12:00:00Z' );
            $this->assertCount( 1, $result['observations'] );
            $this->assertSame( '2018-01-01T06:00:00.123Z', $result['observations'][0]['observed_at_utc'] );
            $this->assertSame( '2018-01-01', $result['observations'][0]['calendar_date'] );
            $this->assertArrayNotHasKey( 'source_local_time', $result['observations'][0] );
            if ( 'weight' === $category ) {
                $this->assertSame( '82.125', $result['observations'][0]['values']['weight']['value'] );
                $this->assertSame( '82125', $result['observations'][0]['provenance']['source_weight_grams'] );
            }
            $this->assertSame( 1, $result['excluded'] ); // Unverified numeric local date is not guessed.
        }
        $entry = array( 'calendarDate' => '2026-10-01', 'timestampGMT' => 1790811000001, 'weight' => 82.125 );
        $result = Importer::normalize( 'weight', '2026-10-01', array( $entry ), '2026-10-02T12:00:00Z' );
        $this->assertSame( '2026-09-30T23:30:00.001Z', $result['observations'][0]['observed_at_utc'] );
        $this->assertSame( '2026-10-01', $result['observations'][0]['calendar_date'] );
        foreach ( array( 1790811000, -1, 253402300800000, 1790811000001.5, '1790811000001', true ) as $invalid ) {
            $entry['timestampGMT'] = $invalid;
            $bad = Importer::normalize( 'weight', '2026-10-01', array( $entry ), '2026-10-02T12:00:00Z' );
            $this->assertCount( 0, $bad['observations'] );
        }
    }
}
