<?php

namespace Tests\Feature;

use App\Models\Bed2Plan;
use App\Models\MeansOfVerification;
use App\Models\MonthlyReport;
use App\Models\OperatingUnit;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MonthlyTimelineAndMovPreviewTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $createdMovPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdMovPaths as $relativePath) {
            $absolute = storage_path('app/'.$relativePath);
            if (is_file($absolute)) {
                @unlink($absolute);
            }
        }

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createUserWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    public function test_monthly_sheet_displays_submission_and_return_timeline_and_preserves_return_reason_after_resubmission(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', [
            'name' => 'Elena Encoder',
            'operating_unit_id' => $unit->id,
        ]);
        $head = $this->createUserWithRole('ou-head', [
            'name' => 'Hector Chief',
            'operating_unit_id' => $unit->id,
        ]);
        $evaluator = $this->createUserWithRole('evaluator', [
            'name' => 'Paula PMO',
        ]);

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 4,
            'name' => 'April 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 25,
            'q2_target' => 25, 'm4_target' => 25,
            'q1_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 0, 'm2_target' => 0, 'm3_target' => 0,
            'm5_target' => 0, 'm6_target' => 0, 'm7_target' => 0,
            'm8_target' => 0, 'm9_target' => 0, 'm10_target' => 0,
            'm11_target' => 0, 'm12_target' => 0,
        ]);

        // 1. Encoder submits initial report
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 4,
                'action' => 'submit',
                'items' => [
                    ['bed2_plan_id' => $plan->id, 'actual' => 25],
                ],
            ])
            ->assertSessionHas('status');

        $report = MonthlyReport::where('operating_unit_id', $unit->id)->where('month', 4)->firstOrFail();

        // 2. Division Chief returns report with explicit revision reason
        $returnReason = 'Missing signed Q1 inspection tally sheet';
        $this->actingAs($head)
            ->post(route('monthly-reports.return'), [
                'monthly_report_id' => $report->id,
                'remarks' => $returnReason,
            ])
            ->assertSessionHas('status');

        $encoderView = $this->actingAs($encoder)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 4]));
        $encoderView->assertOk()
            ->assertSee('Returned for Revision')
            ->assertSee('monthly-report-timeline')
            ->assertSee($returnReason)
            ->assertSee('Hector Chief')
            ->assertSee('Returned by Division Chief');

        // 3. Encoder re-submits (clears $report->remarks on model, but AuditLog timeline retains reason)
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 4,
                'action' => 'submit',
                'items' => [
                    ['bed2_plan_id' => $plan->id, 'actual' => 25],
                ],
            ])
            ->assertSessionHas('status');

        $this->assertNull($report->fresh()->remarks);

        $headView = $this->actingAs($head)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 4]));
        $headView->assertOk()
            ->assertSee('Re-submitted to Division Chief')
            ->assertSee('Returned Previously')
            ->assertSee($returnReason);

        // 4. Division Chief endorses & PMO validates
        $this->actingAs($head)
            ->post(route('monthly-reports.head-approve'), ['monthly_report_id' => $report->id])
            ->assertSessionHas('status');

        $this->actingAs($evaluator)
            ->post(route('monthly-reports.evaluate'), ['monthly_report_id' => $report->id])
            ->assertSessionHas('status');

        $pmoView = $this->actingAs($evaluator)
            ->get(route('monthly-reports.index', [
                'year' => 2026,
                'month' => 4,
                'operating_unit_id' => $unit->id,
            ]));
        $pmoView->assertOk()
            ->assertSee('Endorsed by Division Chief')
            ->assertSee('Validated & Locked by PMO')
            ->assertSee('Paula PMO')
            ->assertSee($returnReason);
    }

    public function test_mov_upload_returns_preview_metadata_and_inline_preview_streams_pdf_and_images(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $evaluator = $this->createUserWithRole('evaluator');

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 5,
            'name' => 'May 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 30,
            'q2_target' => 30, 'm5_target' => 30,
            'q1_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 0, 'm2_target' => 0, 'm3_target' => 0,
            'm4_target' => 0, 'm6_target' => 0, 'm7_target' => 0,
            'm8_target' => 0, 'm9_target' => 0, 'm10_target' => 0,
            'm11_target' => 0, 'm12_target' => 0,
        ]);

        // Upload PDF MOV
        $pdfUpload = $this->actingAs($encoder)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $plan->id,
            'year' => 2026,
            'month' => 5,
            'file' => UploadedFile::fake()->create('evidence.pdf', 80, 'application/pdf'),
        ]);
        $pdfMov = MeansOfVerification::where('file_name', 'evidence.pdf')->firstOrFail();
        $this->createdMovPaths[] = $pdfMov->file_path;

        $pdfUpload->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mov.is_previewable', true)
            ->assertJsonPath('mov.preview_kind', 'pdf')
            ->assertJsonPath('mov.preview_url', route('monthly-reports.mov.preview', $pdfMov));

        // Upload PNG MOV
        $pngUpload = $this->actingAs($encoder)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $plan->id,
            'year' => 2026,
            'month' => 5,
            'file' => UploadedFile::fake()->create('photo.png', 40, 'image/png'),
        ]);
        $pngMov = MeansOfVerification::where('file_name', 'photo.png')->firstOrFail();
        $this->createdMovPaths[] = $pngMov->file_path;

        $pngUpload->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mov.is_previewable', true)
            ->assertJsonPath('mov.preview_kind', 'image')
            ->assertJsonPath('mov.preview_url', route('monthly-reports.mov.preview', $pngMov));

        // Upload DOCX MOV (non-previewable)
        $docxUpload = $this->actingAs($encoder)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $plan->id,
            'year' => 2026,
            'month' => 5,
            'file' => UploadedFile::fake()->create('summary.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ]);
        $docxMov = MeansOfVerification::where('file_name', 'summary.docx')->firstOrFail();
        $this->createdMovPaths[] = $docxMov->file_path;

        $docxUpload->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mov.is_previewable', false)
            ->assertJsonPath('mov.preview_kind', null)
            ->assertJsonPath('mov.preview_url', null);

        // Authorized actors can stream PDF inline
        foreach ([$encoder, $head, $evaluator] as $viewer) {
            $pdfResponse = $this->actingAs($viewer)->get(route('monthly-reports.mov.preview', $pdfMov));
            $pdfResponse->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('inline', (string) $pdfResponse->headers->get('Content-Disposition'));
        }

        // PNG streams inline with image/png
        $pngResponse = $this->actingAs($encoder)->get(route('monthly-reports.mov.preview', $pngMov));
        $pngResponse->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('inline', (string) $pngResponse->headers->get('Content-Disposition'));

        // Non-previewable DOCX returns HTTP 415
        $this->actingAs($encoder)
            ->get(route('monthly-reports.mov.preview', $docxMov))
            ->assertStatus(415);

        // Sheet UI includes preview modal & button hooks
        $sheetResponse = $this->actingAs($encoder)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 5]));
        $sheetResponse->assertOk()
            ->assertSee('id="movPreviewModal"', false)
            ->assertSee('openMovPreviewFromEl', false)
            ->assertSee(route('monthly-reports.mov.preview', $pdfMov), false)
            ->assertSee(route('monthly-reports.mov.preview', $pngMov), false);
    }

    public function test_mov_preview_enforces_operating_unit_isolation(): void
    {
        $unitA = OperatingUnit::factory()->create();
        $unitB = OperatingUnit::factory()->create();

        $encoderA = $this->createUserWithRole('encoder', ['operating_unit_id' => $unitA->id]);
        $encoderB = $this->createUserWithRole('encoder', ['operating_unit_id' => $unitB->id]);
        $headB = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unitB->id]);
        $evaluator = $this->createUserWithRole('evaluator');
        $executive = $this->createUserWithRole('higher-up');

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 6,
            'name' => 'June 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        $planA = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unitA->id,
            'year' => 2026,
            'annual_target' => 15,
            'q2_target' => 15, 'm6_target' => 15,
            'q1_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 0, 'm2_target' => 0, 'm3_target' => 0,
            'm4_target' => 0, 'm5_target' => 0, 'm7_target' => 0,
            'm8_target' => 0, 'm9_target' => 0, 'm10_target' => 0,
            'm11_target' => 0, 'm12_target' => 0,
        ]);

        $this->actingAs($encoderA)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $planA->id,
            'year' => 2026,
            'month' => 6,
            'file' => UploadedFile::fake()->create('unit-a-evidence.pdf', 60, 'application/pdf'),
        ])->assertOk();

        $mov = MeansOfVerification::where('file_name', 'unit-a-evidence.pdf')->firstOrFail();
        $this->createdMovPaths[] = $mov->file_path;

        // Cross-unit encoder and OU head are blocked
        $this->actingAs($encoderB)
            ->get(route('monthly-reports.mov.preview', $mov))
            ->assertForbidden();

        $this->actingAs($headB)
            ->get(route('monthly-reports.mov.preview', $mov))
            ->assertForbidden();

        // PMO evaluator and higher-up executive can preview across units
        $this->actingAs($evaluator)
            ->get(route('monthly-reports.mov.preview', $mov))
            ->assertOk();

        $this->actingAs($executive)
            ->get(route('monthly-reports.mov.preview', $mov))
            ->assertOk();
    }
}
