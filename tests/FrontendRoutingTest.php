<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Frontend\Router;
use SwimLogEvaluation\Frontend\Url;
use SwimLogEvaluation\Frontend\Goals;

require_once dirname(__DIR__) . '/includes/class-frontend.php';
require_once dirname(__DIR__) . '/frontend/app/Goals.php';

final class FrontendRoutingTest extends TestCase {
    public function test_prefix_is_scoped_and_supports_subdirectory_installations() {
        $this->assertSame('', Router::resolve('/site/swimlog/', '/site/swimlog/'));
        $this->assertSame('goals', Router::resolve('/site/swimlog/goals/', '/site/swimlog/'));
        $this->assertSame('calendar', Router::resolve('/site/swimlog/plans/', '/site/swimlog/'));
        $this->assertSame('structures', Router::resolve('/site/swimlog/prescriptions/', '/site/swimlog/'));
        $this->assertNull(Router::resolve('/site/swimlogger/goals/', '/site/swimlog/'));
        $this->assertNull(Router::resolve('/other/swimlog/', '/site/swimlog/'));
        foreach (array('unknown/', '../wp-admin/', 'goals/extra/', '%2e%2e/') as $path) {
            $this->assertFalse(Router::resolve('/site/swimlog/' . $path, '/site/swimlog/'));
        }
    }

    public function test_routes_cover_the_standalone_screens() {
        $screens = array_values(Router::screens());
        foreach (array('calendar','log','goals','events','structures','bests','compare_bests',
            'volume','trends','pool','readiness','pace','repeats','efficiency','plan_evaluation',
            'balance','swimmer','locations','integrations','sync_health','duplicates','manual',
            'import','training_pdf','garmin_setup','garmin_activities','garmin_measurements',
            'garmin_history') as $screen) {
            $this->assertContains($screen, $screens);
        }
    }

    public function test_asset_names_cannot_escape_the_plugin() {
        $this->assertSame('', Url::asset('../wp-config.php'));
        $this->assertSame('', Url::asset('brand/../../secret.png'));
        $this->assertSame('', Url::structuredAsset('../private'));
        $this->assertStringEndsWith('/frontend/public/assets/brand/icon.png', Url::asset('brand/icon.png'));
    }

    public function test_layout_renders_the_selected_screen() {
        $layout = file_get_contents(dirname(__DIR__) . '/frontend/app/home.php');
        $this->assertStringContainsString('<main id="main-content"', $layout);
        $this->assertStringContainsString('require __DIR__.$pageTemplate', $layout);
        $this->assertStringContainsString("action=logout", $layout);
    }

    public function test_templates_do_not_link_outside_the_swimlog_prefix() {
        $root = dirname(__DIR__) . '/frontend';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') continue;
            $source = file_get_contents($file->getPathname());
            $this->assertSame(0, preg_match('~(?:href|src|action)\s*=\s*["\']/((?!/)[^"\']*)~i', $source), $file->getPathname());
        }
    }

    public function test_goal_display_uses_canonical_progress_and_course() {
        $row = Goals::displayRow(array(
            'goal_type'=>'period_distance', 'course_unit'=>'yd',
            'target_distance_m'=>914.4, 'progress_meters'=>457.2, 'progress_percent'=>50
        ));
        $this->assertEquals(1000, $row['target_native']);
        $this->assertEquals(500, $row['progress_native']);
        $this->assertSame(50.0, $row['progress_percent']);
    }
}
