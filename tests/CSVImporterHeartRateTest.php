<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\CSV_Importer;

if ( ! function_exists( 'WP_Filesystem' ) ) {
	class Swimlog_Test_CSV_Filesystem {
		public function get_contents( $path ) {
			return file_get_contents( $path );
		}

		public function put_contents( $path, $contents, $mode = false ) {
			return false !== file_put_contents( $path, $contents );
		}
	}

	function WP_Filesystem() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) $wp_filesystem = new Swimlog_Test_CSV_Filesystem();
		return true;
	}
}

final class CSVImporterHeartRateTest extends TestCase {
	public function test_manual_csv_detail_rows_preserve_explicit_timestamped_heart_rate_samples() {
		global $wp_filesystem;
		$previous_filesystem = $wp_filesystem ?? null;
		$wp_filesystem = new class {
			public function get_contents( $path ) {
				return file_get_contents( $path );
			}
		};

		$path = tempnam( sys_get_temp_dir(), 'swimlog-csv-hr-' );
		file_put_contents( $path, "Swim Date,Swim Time,Length M,Move Time,Strk,Heart Rate BPM\n2026-11-29,12:00:00,25,0:20.0,FR,120\n2026-11-29,12:00:10,25,0:21.0,FR,255\n2026-11-29,12:00:20,25,0:22.0,FR,130\n" );

		try {
			$result = ( new CSV_Importer() )->parse( $path );
		} finally {
			unlink( $path );
			$wp_filesystem = $previous_filesystem;
		}

		$this->assertFalse( is_wp_error( $result ) );
		$this->assertCount( 3, $result['lengths'] );
		$this->assertCount( 2, $result['trackpoints'] );
		$this->assertSame( '2026-11-29 12:00:00', $result['trackpoints'][0]['recorded_at'] );
		$this->assertSame( 120, $result['trackpoints'][0]['heart_rate'] );
		$this->assertSame( '2026-11-29 12:00:20', $result['trackpoints'][1]['recorded_at'] );
		$this->assertSame( 130, $result['trackpoints'][1]['heart_rate'] );
		$this->assertNull( $result['trackpoints'][0]['latitude'] );
		$this->assertNull( $result['trackpoints'][0]['distance_m'] );
	}

	public function test_summary_or_non_measurement_fields_do_not_create_hr_samples() {
		global $wp_filesystem;
		$previous_filesystem = $wp_filesystem ?? null;
		$wp_filesystem = new class {
			public function get_contents( $path ) {
				return file_get_contents( $path );
			}
		};

		$path = tempnam( sys_get_temp_dir(), 'swimlog-csv-hr-' );
		file_put_contents( $path, "Swim Date,Swim Time,Length M,Move Time,Strk,Average Heart Rate\n2026-11-29,12:00:00,25,0:20.0,FR,135\n2026-11-29,12:00:20,25,0:21.0,FR,140\n" );

		try {
			$result = ( new CSV_Importer() )->parse( $path );
		} finally {
			unlink( $path );
			$wp_filesystem = $previous_filesystem;
		}

		$this->assertFalse( is_wp_error( $result ) );
		$this->assertSame( array(), $result['trackpoints'] );
	}
}
