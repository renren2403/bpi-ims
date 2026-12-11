<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\OperatingUnit;
use App\Models\OuHighlight;
use App\Models\OuHighlightPhoto;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class OuHighlightsManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $createdPhotos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdPhotos as $relativePath) {
            $abs = public_path($relativePath);
            if (is_file($abs)) {
                @unlink($abs);
            }
        }

        parent::tearDown();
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

    public function test_role_authorization_and_global_search_visibility_for_ou_highlights(): void
    {
        $unit = OperatingUnit::factory()->create(['is_active' => true]);
        $evaluator = $this->createUserWithRole('evaluator');
        $admin = $this->createUserWithRole('admin');
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $exec = $this->createUserWithRole('higher-up');

        foreach ([$evaluator, $admin] as $privileged) {
            $this->actingAs($privileged)
                ->get(route('admin.ou-highlights.index'))
                ->assertOk()
                ->assertSee('OU Highlights &amp; Spotlights Bulletin', false);

            $this->actingAs($privileged)
                ->getJson(route('global-search', ['q' => 'highlight']))
                ->assertOk()
                ->assertJsonFragment([
                    'title' => 'OU Highlights Bulletin',
                    'url' => route('admin.ou-highlights.index'),
                ]);
        }

        foreach ([$encoder, $head, $exec] as $nonPrivileged) {
            $this->actingAs($nonPrivileged)
                ->get(route('admin.ou-highlights.index'))
                ->assertForbidden();

            $this->actingAs($nonPrivileged)
                ->post(route('admin.ou-highlights.store'), [
                    'title' => 'Unauthorized',
                    'category' => 'Test',
                    'summary' => 'Test',
                    'body' => 'Test',
                ])
                ->assertForbidden();
        }

        $encoderSearch = $this->actingAs($encoder)
            ->getJson(route('global-search', ['q' => 'highlights']))
            ->assertOk();
        $this->assertEmpty($encoderSearch->json('groups'));
    }

    public function test_evaluator_can_crud_highlights_with_photo_audit_logs_and_live_landing_feed(): void
    {
        $unit = OperatingUnit::factory()->create(['code' => 'CPMD', 'name' => 'Crop Pest Management Division', 'is_active' => true]);
        $evaluator = $this->createUserWithRole('evaluator');

        // 1. Create published highlight with cover photo
        $this->actingAs($evaluator)
            ->post(route('admin.ou-highlights.store'), [
                'operating_unit_id' => $unit->id,
                'title' => 'CPMD Exceeds Pest Surveillance Target by 118%',
                'category' => 'Field Operations',
                'highlight_date' => 'December 2026',
                'sort_order' => 1,
                'summary' => 'Field teams completed nationwide surveillance ahead of Q4 schedule.',
                'body' => 'Detailed operational story covering all 14 regional stations.',
                'is_published' => '1',
                'photo' => UploadedFile::fake()->create('cpmd-field.jpg', 120, 'image/jpeg'),
            ])
            ->assertRedirect(route('admin.ou-highlights.index'))
            ->assertSessionHas('status');

        $highlight = OuHighlight::where('title', 'CPMD Exceeds Pest Surveillance Target by 118%')->firstOrFail();
        $this->assertNotNull($highlight->photo_path);
        $this->assertStringStartsWith('uploads/highlights/', (string) $highlight->photo_path);
        $this->assertFileExists(public_path($highlight->photo_path));
        $this->createdPhotos[] = $highlight->photo_path;

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ou_highlight.created',
            'auditable_type' => OuHighlight::class,
            'auditable_id' => $highlight->id,
            'user_id' => $evaluator->id,
        ]);

        // Verify live published highlight + photo renders on public landing page and links to dedicated page
        Auth::logout();
        $this->get('/')
            ->assertOk()
            ->assertSee('CPMD Exceeds Pest Surveillance Target by 118%')
            ->assertSee($highlight->photo_path, false)
            ->assertSee(route('highlights.show', $highlight), false)
            ->assertDontSee('openHighlightModal', false);

        $this->get(route('highlights.show', $highlight))
            ->assertOk()
            ->assertSee('CPMD Exceeds Pest Surveillance Target by 118%')
            ->assertSee('Detailed operational story covering all 14 regional stations.')
            ->assertSee($highlight->photo_path, false);

        // 2. Update title and replace photo (old file deleted)
        $oldPhotoPath = $highlight->photo_path;
        $this->actingAs($evaluator)
            ->put(route('admin.ou-highlights.update', $highlight), [
                'operating_unit_id' => $unit->id,
                'title' => 'CPMD Surpasses 2026 Surveillance Commitment',
                'category' => 'Field Operations',
                'highlight_date' => 'Q4 2026',
                'sort_order' => 2,
                'summary' => 'Updated teaser summary.',
                'body' => 'Updated detailed story.',
                'is_published' => '1',
                'photo' => UploadedFile::fake()->create('cpmd-updated.png', 140, 'image/png'),
            ])
            ->assertRedirect(route('admin.ou-highlights.index'));

        $highlight->refresh();
        $this->assertSame('CPMD Surpasses 2026 Surveillance Commitment', $highlight->title);
        $this->assertNotSame($oldPhotoPath, $highlight->photo_path);
        $this->assertFileDoesNotExist(public_path($oldPhotoPath));
        $this->assertFileExists(public_path($highlight->photo_path));
        $this->createdPhotos[] = $highlight->photo_path;

        $updateLog = AuditLog::where('action', 'ou_highlight.updated')
            ->where('auditable_id', $highlight->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('CPMD Exceeds Pest Surveillance Target by 118%', $updateLog->old_values['title']);
        $this->assertSame('CPMD Surpasses 2026 Surveillance Commitment', $updateLog->new_values['title']);

        // 3. Toggle publish hides the highlight from landing page
        $this->actingAs($evaluator)
            ->patch(route('admin.ou-highlights.toggle-publish', $highlight))
            ->assertRedirect(route('admin.ou-highlights.index'));

        $highlight->refresh();
        $this->assertFalse($highlight->is_published);

        $toggleLog = AuditLog::where('action', 'ou_highlight.publish_toggled')
            ->where('auditable_id', $highlight->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertTrue((bool) $toggleLog->old_values['is_published']);
        $this->assertFalse((bool) $toggleLog->new_values['is_published']);

        Auth::logout();
        $this->get('/')
            ->assertOk()
            ->assertDontSee('CPMD Surpasses 2026 Surveillance Commitment');

        // 4. Delete highlight cleans up DB row and uploaded file
        $finalPhotoPath = (string) $highlight->photo_path;
        $highlightId = $highlight->id;

        $this->actingAs($evaluator)
            ->delete(route('admin.ou-highlights.destroy', $highlight))
            ->assertRedirect(route('admin.ou-highlights.index'));

        $this->assertDatabaseMissing('ou_highlights', ['id' => $highlightId]);
        $this->assertFileDoesNotExist(public_path($finalPhotoPath));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ou_highlight.deleted',
            'auditable_type' => OuHighlight::class,
            'auditable_id' => $highlightId,
        ]);
    }

    public function test_display_date_range_automatically_publishes_and_expires_highlights_on_landing_page(): void
    {
        $unit = OperatingUnit::factory()->create(['code' => 'NSQCS', 'is_active' => true]);
        $evaluator = $this->createUserWithRole('evaluator');

        try {
            Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));

            // 1. Validation rejects end date earlier than start date
            $this->actingAs($evaluator)
                ->post(route('admin.ou-highlights.store'), [
                    'operating_unit_id' => $unit->id,
                    'title' => 'Invalid Range Highlight',
                    'category' => 'Seed Quality',
                    'display_start_date' => '2026-12-20',
                    'display_end_date' => '2026-12-15',
                    'summary' => 'Invalid date order.',
                    'body' => 'Should fail validation.',
                    'is_published' => '1',
                ])
                ->assertSessionHasErrors('display_end_date');

            // 2. Schedule highlight for Dec 12 – Dec 15, 2026 (future relative to Dec 10)
            $this->actingAs($evaluator)
                ->post(route('admin.ou-highlights.store'), [
                    'operating_unit_id' => $unit->id,
                    'title' => 'NSQCS Scheduled Seed Summit Showcase',
                    'category' => 'Seed Quality',
                    'display_start_date' => '2026-12-12',
                    'display_end_date' => '2026-12-15',
                    'summary' => 'Scheduled showcase window.',
                    'body' => 'Automatically appears Dec 12 and expires after Dec 15.',
                    'is_published' => '1',
                ])
                ->assertRedirect(route('admin.ou-highlights.index'))
                ->assertSessionHas('status');

            $highlight = OuHighlight::where('title', 'NSQCS Scheduled Seed Summit Showcase')->firstOrFail();
            $this->assertSame('scheduled', $highlight->scheduleStatus());
            $this->assertSame('Dec 12–15, 2026', $highlight->displayDate());

            // Admin table shows Scheduled badge and landing page does NOT display it yet on Dec 10
            $this->actingAs($evaluator)
                ->get(route('admin.ou-highlights.index', ['status' => 'scheduled']))
                ->assertOk()
                ->assertSee('NSQCS Scheduled Seed Summit Showcase')
                ->assertSee('Scheduled');

            Auth::logout();
            $this->get('/')
                ->assertOk()
                ->assertDontSee('NSQCS Scheduled Seed Summit Showcase');
            $this->get(route('highlights.show', $highlight))->assertNotFound();

            // 3. Advance clock to start date (Dec 12): highlight automatically appears
            Carbon::setTestNow(Carbon::parse('2026-12-12 08:00:00'));
            $this->assertSame('live', $highlight->fresh()->scheduleStatus());
            $this->get('/')
                ->assertOk()
                ->assertSee('NSQCS Scheduled Seed Summit Showcase')
                ->assertDontSee('Dec 12–15, 2026');
            $this->get(route('highlights.show', $highlight))
                ->assertOk()
                ->assertSee('NSQCS Scheduled Seed Summit Showcase')
                ->assertDontSee('Dec 12–15, 2026');

            // Still visible through the last day (Dec 15)
            Carbon::setTestNow(Carbon::parse('2026-12-15 23:30:00'));
            $this->assertSame('live', $highlight->fresh()->scheduleStatus());
            $this->get('/')
                ->assertOk()
                ->assertSee('NSQCS Scheduled Seed Summit Showcase');

            // 4. Advance clock 1 day past end date (Dec 16): highlight automatically disappears
            Carbon::setTestNow(Carbon::parse('2026-12-16 00:05:00'));
            $this->assertSame('expired', $highlight->fresh()->scheduleStatus());
            $this->get('/')
                ->assertOk()
                ->assertDontSee('NSQCS Scheduled Seed Summit Showcase');
            $this->get(route('highlights.show', $highlight))->assertNotFound();

            $this->actingAs($evaluator)
                ->get(route('admin.ou-highlights.index', ['status' => 'expired']))
                ->assertOk()
                ->assertSee('NSQCS Scheduled Seed Summit Showcase')
                ->assertSee('Expired');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_highlight_supports_multiple_gallery_photos_and_hides_posting_period_publicly(): void
    {
        $unit = OperatingUnit::factory()->create(['code' => 'CRD', 'is_active' => true]);
        $evaluator = $this->createUserWithRole('evaluator');

        $cover = UploadedFile::fake()->create('cover.jpg', 120, 'image/jpeg');
        $galleryA = UploadedFile::fake()->create('gallery-a.jpg', 120, 'image/jpeg');
        $galleryB = UploadedFile::fake()->create('gallery-b.png', 120, 'image/png');

        $this->actingAs($evaluator)
            ->post(route('admin.ou-highlights.store'), [
                'operating_unit_id' => $unit->id,
                'title' => 'CRD Multi-Photo Field Showcase',
                'category' => 'Crop Research',
                'display_start_date' => '2026-01-01',
                'display_end_date' => '2026-12-31',
                'summary' => 'Field day gallery showcase.',
                'body' => 'Full story with multiple gallery images.',
                'is_published' => '1',
                'photo' => $cover,
                'photos' => [$galleryA, $galleryB],
            ])
            ->assertRedirect(route('admin.ou-highlights.index'))
            ->assertSessionHas('status');

        $highlight = OuHighlight::with('photos')
            ->where('title', 'CRD Multi-Photo Field Showcase')
            ->firstOrFail();

        $this->assertNotNull($highlight->photo_path);
        $this->createdPhotos[] = (string) $highlight->photo_path;
        $this->assertFileExists(public_path((string) $highlight->photo_path));

        $this->assertCount(2, $highlight->photos);
        foreach ($highlight->photos as $galleryPhoto) {
            $this->createdPhotos[] = $galleryPhoto->photo_path;
            $this->assertFileExists(public_path($galleryPhoto->photo_path));
        }

        $this->assertSame(3, $highlight->totalPhotoCount());

        // Public landing page shows multi-photo badge but hides posting period
        Auth::logout();
        $this->get('/')
            ->assertOk()
            ->assertSee('CRD Multi-Photo Field Showcase')
            ->assertSee('3 Photos')
            ->assertDontSee($highlight->displayDate());

        // Public detail page renders Photo Gallery (3) and hides posting period
        $this->get(route('highlights.show', $highlight))
            ->assertOk()
            ->assertSee('CRD Multi-Photo Field Showcase')
            ->assertSee('Photo Gallery (3)')
            ->assertDontSee($highlight->displayDate());

        // Remove first gallery photo via update
        /** @var OuHighlightPhoto $photoToRemove */
        $photoToRemove = $highlight->photos->first();
        $removedPath = $photoToRemove->photo_path;
        /** @var OuHighlightPhoto $remainingGalleryPhoto */
        $remainingGalleryPhoto = $highlight->photos->last();
        $remainingGalleryPath = $remainingGalleryPhoto->photo_path;

        $this->actingAs($evaluator)
            ->put(route('admin.ou-highlights.update', $highlight), [
                'operating_unit_id' => $unit->id,
                'title' => 'CRD Multi-Photo Field Showcase',
                'category' => 'Crop Research',
                'display_start_date' => '2026-01-01',
                'display_end_date' => '2026-12-31',
                'summary' => 'Field day gallery showcase.',
                'body' => 'Full story with multiple gallery images.',
                'is_published' => '1',
                'remove_gallery_ids' => [$photoToRemove->id],
            ])
            ->assertRedirect(route('admin.ou-highlights.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('ou_highlight_photos', ['id' => $photoToRemove->id]);
        $this->assertFileDoesNotExist(public_path($removedPath));
        $this->assertSame(2, $highlight->fresh()->totalPhotoCount());

        Auth::logout();
        $this->get(route('highlights.show', $highlight))
            ->assertOk()
            ->assertSee('Photo Gallery (2)');

        // Deleting highlight cleans up cover and remaining gallery photos
        $coverPath = (string) $highlight->photo_path;
        $this->actingAs($evaluator)
            ->delete(route('admin.ou-highlights.destroy', $highlight))
            ->assertRedirect(route('admin.ou-highlights.index'));

        $this->assertDatabaseMissing('ou_highlights', ['id' => $highlight->id]);
        $this->assertDatabaseMissing('ou_highlight_photos', ['id' => $remainingGalleryPhoto->id]);
        $this->assertFileDoesNotExist(public_path($coverPath));
        $this->assertFileDoesNotExist(public_path($remainingGalleryPath));
    }
}
