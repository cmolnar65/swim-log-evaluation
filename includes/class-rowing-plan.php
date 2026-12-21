<?php
namespace SwimLogEvaluation;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Read the optional timed rowing notation without changing the original instructions. */
final class Rowing_Plan {
    private static function error( $line, $message ) {
        return new \WP_Error( 'swimlog_rowing_plan', sprintf(
            /* translators: 1: line number, 2: validation message. */
            __( 'Rowing plan, line %1$d. %2$s', 'chriss-swim-training-progress-evaluation' ),
            $line, $message
        ) );
    }

    /**
     * Return null for free-form text. Recognized notation is checked in full.
     * A rounds line repeats the following steps in that section.
     */
    public static function parse( $instructions ) {
        if ( ! is_string( $instructions ) || strlen( $instructions ) > 20000 ) {
            return new \WP_Error( 'swimlog_rowing_plan', __( 'Invalid rowing instructions.', 'chriss-swim-training-progress-evaluation' ) );
        }
        $text = str_replace( array( "\xC2\xA0", '–', '—' ), array( ' ', '-', '-' ), $instructions );
        if ( ! preg_match( '/^\s*(?:(?:WARM[ -]?UP|MAIN\s+SET|COOL[ -]?DOWN)\s*-|TOTAL\s+TIME\s*:)/im', $text ) ) return null;

        $lines = preg_split( '/\r\n|\n|\r/', $text );
        $sections = array();
        $section = null;
        $total = null;
        $total_line = 0;
        foreach ( $lines as $index => $raw ) {
            $line = trim( $raw );
            $number = $index + 1;
            if ( '' === $line ) continue;
            if ( null !== $total ) return self::error( $number, __( 'Put private technique notes in the private notes field.', 'chriss-swim-training-progress-evaluation' ) );
            if ( preg_match( '/^(WARM[ -]?UP|MAIN\s+SET|COOL[ -]?DOWN)\s*-\s*(\d{1,4})\s*MINUTES?\s*$/i', $line, $m ) ) {
                if ( null !== $section ) {
                    $checked = self::finish( $section );
                    if ( is_wp_error( $checked ) ) return $checked;
                    $sections[] = $checked;
                }
                $section = array( 'label' => strtoupper( $m[1] ), 'declared_seconds' => (int) $m[2] * 60,
                    'rounds' => 1, 'steps' => array(), 'line' => $number );
                continue;
            }
            if ( preg_match( '/^TOTAL\s+TIME\s*:\s*(\d{1,4}):([0-5]\d)\s*$/i', $line, $m ) ) {
                if ( null === $section ) return self::error( $number, __( 'Add a section before the total.', 'chriss-swim-training-progress-evaluation' ) );
                $checked = self::finish( $section );
                if ( is_wp_error( $checked ) ) return $checked;
                $sections[] = $checked;
                $section = null;
                $total = ( (int) $m[1] * 60 + (int) $m[2] ) * 1000;
                $total_line = $number;
                continue;
            }
            if ( null === $section ) return self::error( $number, __( 'Start with a section heading and its duration in minutes.', 'chriss-swim-training-progress-evaluation' ) );
            if ( preg_match( '/^(\d{1,3})\s+ROUNDS?\s*:\s*$/i', $line, $m ) ) {
                $rounds = (int) $m[1];
                if ( $rounds < 1 || $rounds > 100 || $section['steps'] || ! empty( $section['rounds_declared'] ) || $section['rounds'] !== 1 ) {
                    return self::error( $number, __( 'Use 1–100 rounds before the section steps.', 'chriss-swim-training-progress-evaluation' ) );
                }
                $section['rounds'] = $rounds;
                // Remember even an explicit single round.
                $section['rounds_declared'] = true;
                continue;
            }
            if ( ! empty( $section['rounds_declared'] ) && preg_match( '/^\d+\s+ROUNDS?\s*:/i', $line ) ) {
                return self::error( $number, __( 'Use one rounds declaration per section.', 'chriss-swim-training-progress-evaluation' ) );
            }
            if ( ! preg_match( '/^(\d{1,4}):([0-5]\d)\s+(.+?)\s*@\s*(\d{1,3})(?:\s*-\s*(\d{1,3}))?\s*SPM\s*,\s*RPE\s*(\d{1,2})(?:\s*-\s*(\d{1,2}))?\s*$/i', $line, $m ) ) {
                return self::error( $number, __( 'Use M:SS description @ 16-18 SPM, RPE 2.', 'chriss-swim-training-progress-evaluation' ) );
            }
            $seconds = (int) $m[1] * 60 + (int) $m[2];
            $spm_min = (int) $m[4]; $spm_max = '' === ( $m[5] ?? '' ) ? $spm_min : (int) $m[5];
            $rpe_min = (int) $m[6]; $rpe_max = '' === ( $m[7] ?? '' ) ? $rpe_min : (int) $m[7];
            if ( $seconds < 1 || $spm_min < 1 || $spm_max > 100 || $spm_min > $spm_max || $rpe_min < 1 || $rpe_max > 10 || $rpe_min > $rpe_max ) {
                return self::error( $number, __( 'Check the duration, SPM range and RPE range (1–10).', 'chriss-swim-training-progress-evaluation' ) );
            }
            $section['steps'][] = array( 'seconds' => $seconds, 'description' => trim( $m[3] ),
                'spm_min' => $spm_min, 'spm_max' => $spm_max, 'rpe_min' => $rpe_min, 'rpe_max' => $rpe_max );
        }
        if ( null !== $section ) {
            $checked = self::finish( $section );
            if ( is_wp_error( $checked ) ) return $checked;
            $sections[] = $checked;
        }
        if ( ! $sections ) return self::error( 1, __( 'Add at least one timed section.', 'chriss-swim-training-progress-evaluation' ) );
        $duration = 0;
        foreach ( $sections as $item ) $duration += $item['seconds'] * 1000;
        if ( null !== $total && $total !== $duration ) return self::error( $total_line, __( 'Total time does not match the section times.', 'chriss-swim-training-progress-evaluation' ) );
        return array( 'duration_ms' => $duration, 'sections' => $sections );
    }

    private static function finish( $section ) {
        if ( ! $section['steps'] ) return self::error( $section['line'], __( 'Each section needs timed steps.', 'chriss-swim-training-progress-evaluation' ) );
        $seconds = 0;
        foreach ( $section['steps'] as $step ) $seconds += $step['seconds'];
        $seconds *= $section['rounds'];
        if ( $seconds !== $section['declared_seconds'] ) return self::error( $section['line'], __( 'Section duration does not match its steps and rounds.', 'chriss-swim-training-progress-evaluation' ) );
        $section['seconds'] = $seconds;
        return $section;
    }
}
