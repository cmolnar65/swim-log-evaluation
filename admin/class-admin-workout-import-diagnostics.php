<?php
namespace SwimLogEvaluation;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once dirname( __DIR__ ) . '/includes/class-workout-import-diagnostics.php';

/** Owner-only, no-write import inventory attached to recorded workout details. */
final class Admin_Workout_Import_Diagnostics {
    public static function render( $owner, $workout_id ) {
        $result = Workout_Import_Diagnostics::for_owner( $owner, $workout_id );
        if ( is_wp_error( $result ) ) return;
        Land_Activity::no_cache();
        ?>
        <section class="swimlog-import-diagnostics">
            <h2><?php esc_html_e( 'Import provenance and completeness', 'chriss-swim-training-progress-evaluation' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Read-only inventory of the stored workout. Source labels indicate attached imports, not which source measured every field. Missing means not recorded; zero is different. A missing route or lap does not prove the device failed to record it.', 'chriss-swim-training-progress-evaluation' ); ?></p>
            <h3><?php esc_html_e( 'Attached sources', 'chriss-swim-training-progress-evaluation' ); ?></h3>
            <div class="swimlog-table-wrap" tabindex="0" role="group"><table class="widefat striped"><thead><tr>
                <th><?php esc_html_e( 'Source', 'chriss-swim-training-progress-evaluation' ); ?></th>
                <th><?php esc_html_e( 'Format', 'chriss-swim-training-progress-evaluation' ); ?></th>
                <th><?php esc_html_e( 'Import status', 'chriss-swim-training-progress-evaluation' ); ?></th>
                <th><?php esc_html_e( 'Recorded at', 'chriss-swim-training-progress-evaluation' ); ?></th>
                <th><?php esc_html_e( 'Authority', 'chriss-swim-training-progress-evaluation' ); ?></th>
            </tr></thead><tbody>
            <?php foreach ( $result['sources'] as $source ) : ?><tr>
                <td><?php echo esc_html( $source['kind'] ); ?></td>
                <td><?php echo esc_html( $source['format'] ); ?></td>
                <td><?php echo esc_html( $source['status'] ); ?></td>
                <td><?php echo esc_html( $source['imported_at'] ?? '—' ); ?></td>
                <td><?php echo esc_html( $source['authority'] ? __( 'Recorded as authoritative import', 'chriss-swim-training-progress-evaluation' ) : '—' ); ?></td>
            </tr><?php endforeach; ?></tbody></table></div>
            <h3><?php esc_html_e( 'Normalized summary fields', 'chriss-swim-training-progress-evaluation' ); ?></h3>
            <div class="swimlog-table-wrap" tabindex="0" role="group"><table class="widefat striped"><thead><tr>
                <th><?php esc_html_e( 'Field', 'chriss-swim-training-progress-evaluation' ); ?></th>
                <th><?php esc_html_e( 'Availability', 'chriss-swim-training-progress-evaluation' ); ?></th>
            </tr></thead><tbody>
            <?php foreach ( $result['metrics'] as $metric ) : ?><tr><td><?php echo esc_html( $metric['label'] ); ?></td><td><?php echo esc_html( $metric['status'] ); ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <h3><?php esc_html_e( 'Stored workout detail counts', 'chriss-swim-training-progress-evaluation' ); ?></h3>
            <p><?php foreach ( array( 'laps' => 'Laps', 'lengths' => 'Lengths', 'gps_points' => 'GPS points', 'heart_rate_samples' => 'Health Connect heart-rate samples' ) as $key => $label ) : ?>
                <span><?php echo esc_html( $label . ': ' . (int) $result['counts'][$key] ); ?> </span>
            <?php endforeach; ?></p>
            <?php if ( 'health_connect' === ( $result['sources'][0]['kind'] === 'Health Connect' ? 'health_connect' : '' ) || $result['health_connect']['details_stored'] ) : ?>
            <h3><?php esc_html_e( 'Health Connect detail coverage', 'chriss-swim-training-progress-evaluation' ); ?></h3>
            <p><?php echo esc_html( $result['health_connect']['details_stored'] ? __( 'Detail payload stored', 'chriss-swim-training-progress-evaluation' ) : __( 'No stored detail payload', 'chriss-swim-training-progress-evaluation' ) ); ?></p>
            <div class="swimlog-table-wrap" tabindex="0" role="group"><table class="widefat striped"><tbody>
            <?php foreach ( $result['health_connect']['summary'] as $metric ) : ?><tr><th><?php echo esc_html( $metric['label'] ); ?></th><td><?php echo esc_html( $metric['status'] ); ?></td></tr><?php endforeach; ?>
            <?php foreach ( $result['health_connect']['series'] as $metric ) : ?><tr><th><?php echo esc_html( $metric['label'] ); ?></th><td><?php echo esc_html( (int) $metric['count'] ); ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php endif; ?>
            <?php if ( $result['notices'] ) : ?>
            <h3><?php esc_html_e( 'Items to review', 'chriss-swim-training-progress-evaluation' ); ?></h3>
            <ul>
            <?php foreach ( $result['notices'] as $notice ) : ?>
                <li><?php echo esc_html( str_replace( '_', ' ', $notice ) ); ?></li>
            <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <p class="description"><?php esc_html_e( 'These checks do not contact Garmin, Health Connect, or other providers. They do not import, delete, merge, or publish data.', 'chriss-swim-training-progress-evaluation' ); ?></p>
        </section>
        <?php
    }
}
