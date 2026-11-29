<?php
use PHPUnit\Framework\TestCase;

final class AdminMenuNavigationTest extends TestCase {
	public function test_left_menu_exposes_workflow_hubs_instead_of_every_page() {
		$admin = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin.php' );
		$start = strpos( $admin, 'public function register_menu()' );
		$end = strpos( $admin, 'public function enqueue_assets', $start );
		$menu = substr( $admin, $start, $end - $start );
		$this->assertSame( 10, substr_count( $menu, "\$this->submenu(" ) );
		foreach ( array( 'swimlog-dashboard', 'swimlog-calendar', 'swimlog-workouts', 'swimlog-planned-workouts', 'swimlog-analytics', 'swimlog-health-summary', 'swimlog-garmin', 'swimlog-sync-health', 'swimlog-events', 'swimlog-privacy' ) as $visible_page ) {
			$this->assertStringContainsString( "'$visible_page'", $menu );
		}
		foreach ( array( 'swimlog-upload', 'swimlog-manual-workout', 'swimlog-structured-workouts', 'swimlog-personal-bests', 'swimlog-training-volume', 'swimlog-training-trends', 'swimlog-pool-analytics', 'swimlog-goals', 'swimlog-locations', 'swimlog-settings', 'swimlog-shortcodes' ) as $grouped_page ) {
			$this->assertStringContainsString( "'$grouped_page'", $menu );
			$this->assertStringContainsString( 'add_submenu_page( null', $menu );
		}
	}

	public function test_tab_navigation_preserves_route_slugs_permissions_and_accessible_state() {
		$ui = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-ui.php' );
		foreach ( array( 'swimlog-upload', 'swimlog-manual-workout', 'swimlog-structured-workouts', 'swimlog-personal-bests', 'swimlog-training-volume', 'swimlog-training-trends', 'swimlog-pool-analytics', 'swimlog-goals', 'swimlog-events', 'swimlog-locations', 'swimlog-privacy', 'swimlog-settings', 'swimlog-shortcodes' ) as $page ) {
			$this->assertStringContainsString( "'page' => '$page'", $ui );
		}
		$this->assertStringContainsString( 'current_user_can( $tab[\'capability\'] )', $ui );
		$this->assertStringContainsString( 'aria-current="page"', $ui );
		$this->assertStringContainsString( 'esc_url( self::url(', $ui );
		$this->assertStringContainsString( "'swimlog-analytics'", $ui );
	}

	public function test_analytics_hub_links_only_to_reports_the_user_can_open() {
		$admin = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin.php' );
		$start = strpos( $admin, 'public function analytics()' );
		$end = strpos( $admin, 'public function personal_bests()', $start );
		$body = substr( $admin, $start, $end - $start );
		$this->assertStringContainsString( "current_user_can( \$report[3] )", $body );
		$this->assertStringContainsString( 'swimlog-analytics', $body );
		$this->assertStringContainsString( 'Admin_UI::url(', $body );
	}
	public function test_system_settings_tab_and_page_are_administrator_only() {
		$ui = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-ui.php' );
		$admin = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin.php' );
		$settings = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-settings.php' );
		$this->assertStringContainsString( "'page' => 'swimlog-settings', 'label' => __( 'Settings', 'chriss-swim-training-progress-evaluation' ), 'capability' => 'manage_options'", $ui );
		$this->assertStringContainsString( "'manage_options', 'swimlog-settings', array( \$this, 'settings' )", $admin );
		$this->assertStringContainsString( "current_user_can( 'manage_options' )", $settings );
	}

}
