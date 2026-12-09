<?php

namespace Tests\Feature;

use App\Models\OperatingUnit;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SelfHostedAssetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createUserWithRole(string $role, array $attributes = []): User
    {
        /** @var User $user */
        $user = User::factory()->create(array_merge([
            'is_active' => true,
            'approval_status' => 'approved',
        ], $attributes));
        $user->assignRole($role);

        return $user;
    }

    public function test_vite_manifest_and_compiled_bundles_exist_for_css_and_chartjs(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertArrayHasKey('resources/css/app.css', $manifest);
        $this->assertArrayHasKey('resources/js/app.js', $manifest);

        $cssFile = public_path('build/'.$manifest['resources/css/app.css']['file']);
        $jsFile = public_path('build/'.$manifest['resources/js/app.js']['file']);
        $this->assertFileExists($cssFile);
        $this->assertFileExists($jsFile);

        $cssContent = (string) file_get_contents($cssFile);
        $jsContent = (string) file_get_contents($jsFile);

        $this->assertStringContainsString('botanic', $cssContent);
        $this->assertStringContainsString('dagreen', $cssContent);
        $this->assertStringContainsString('govblue', $cssContent);
        $this->assertStringContainsString('plus-jakarta-sans', $cssContent);
        $this->assertGreaterThan(10000, strlen($jsContent));

        // Verify local static seals and bundled font files exist
        $this->assertFileExists(public_path('images/bpi-logo.png'));
        $this->assertFileExists(public_path('images/ph-coat-of-arms.svg'));
        $this->assertFileExists(public_path('images/ph-flag.svg'));
        $woffFiles = glob(public_path('build/assets/plus-jakarta-sans-*.woff2')) ?: [];
        $this->assertNotEmpty($woffFiles);
    }

    public function test_rendered_pages_use_local_vite_assets_without_tailwind_or_chartjs_cdn(): void
    {
        $unit = OperatingUnit::factory()->create(['is_active' => true]);
        $exec = $this->createUserWithRole('higher-up');
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $publicResponses = [
            $this->get('/'),
            $this->get(route('login')),
        ];

        foreach ($publicResponses as $response) {
            $response->assertOk()
                ->assertSee('/build/assets/', false)
                ->assertSee('/images/bpi-logo.png', false)
                ->assertDontSee('cdn.tailwindcss.com', false)
                ->assertDontSee('cdn.jsdelivr.net', false)
                ->assertDontSee('fonts.googleapis.com', false)
                ->assertDontSee('fonts.gstatic.com', false)
                ->assertDontSee('DA-BPI-312313.png', false)
                ->assertDontSee('upload.wikimedia.org', false);
        }

        $authResponses = [
            $this->actingAs($exec)->get(route('executive.dashboard')),
            $this->actingAs($encoder)->get(route('encoder.dashboard')),
            $this->actingAs($exec)->get(route('executive.briefing.print')),
        ];

        foreach ($authResponses as $response) {
            $response->assertOk()
                ->assertSee('/build/assets/', false)
                ->assertSee('/images/bpi-logo.png', false)
                ->assertDontSee('cdn.tailwindcss.com', false)
                ->assertDontSee('cdn.jsdelivr.net', false)
                ->assertDontSee('fonts.googleapis.com', false)
                ->assertDontSee('fonts.gstatic.com', false)
                ->assertDontSee('DA-BPI-312313.png', false);
        }

        // Assert zero remaining CDN, external font, or external logo references across every Blade view
        foreach (File::allFiles(resource_path('views')) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            $this->assertStringNotContainsString(
                'cdn.tailwindcss.com',
                $content,
                "Unexpected Tailwind CDN reference in {$file->getPathname()}"
            );
            $this->assertStringNotContainsString(
                'cdn.jsdelivr.net',
                $content,
                "Unexpected Chart.js CDN reference in {$file->getPathname()}"
            );
            $this->assertStringNotContainsString(
                'fonts.googleapis.com',
                $content,
                "Unexpected Google Fonts stylesheet in {$file->getPathname()}"
            );
            $this->assertStringNotContainsString(
                'fonts.gstatic.com',
                $content,
                "Unexpected Google Fonts preconnect in {$file->getPathname()}"
            );
            $this->assertStringNotContainsString(
                'DA-BPI-312313.png',
                $content,
                "Unexpected external BPI seal URL in {$file->getPathname()}"
            );
            $this->assertStringNotContainsString(
                'upload.wikimedia.org',
                $content,
                "Unexpected external Wikimedia asset URL in {$file->getPathname()}"
            );
        }
    }
}
