<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_version_comes_from_the_version_file(): void
    {
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', trim((string) file_get_contents(base_path('VERSION'))));
        $this->assertSame(trim((string) file_get_contents(base_path('VERSION'))), config('app.version'));
    }

    public function test_the_admin_panel_shows_the_app_version(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Travelworker '.config('app.version'));
    }

    public function test_the_changelog_has_an_entry_for_the_current_version(): void
    {
        $this->assertStringContainsString('## ['.config('app.version').']', (string) file_get_contents(base_path('CHANGELOG.md')));
    }
}
