<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MeansOfVerification;
use App\Models\MonthlyReport;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use ZipArchive;

class CoaEvidenceControlsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $createdMovPaths = [];

    /**
     * @var list<string>
     */
    private array $tempZipPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdMovPaths as $relativePath) {
            $abs = storage_path('app/'.$relativePath);
            if (is_file($abs)) {
                @unlink($abs);
            }
        }

        foreach ($this->tempZipPaths as $zipPath) {
            if (is_file($zipPath)) {
                @unlink($zipPath);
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

    /**
     * @return array{names: list<string>, manifest: string}
     */
    private function inspectZipBinary(string $zipBinary): array
    {
        $this->assertStringStartsWith('PK', $zipBinary);
        $zipPath = storage_path('framework/cache/test_coa_pack_'.uniqid('', true).'.zip');
        file_put_contents($zipPath, $zipBinary);
        $this->tempZipPaths[] = $zipPath;

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true, "Failed to open ZIP archive at {$zipPath}");

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }

        $manifest = (string) ($zip->getFromName('00_EVIDENCE_MANIFEST.csv') ?: '');
        $zip->close();

        return [
            'names' => $names,
            'manifest' => $manifest,
        ];
    }

    public function test_missing_mov_soft_warn_gate_and_strict_gate_behavior(): void
    {
        Mail::fake();

        $unit = OperatingUnit::factory()->create(['code' => 'CPMD']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $gaaId = FundSource::defaultId();
        $pap = PAP::factory()->create();
        $indicator = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unit->id,
            'code' => 'IND-01',
            'name' => 'Field Inspections Conducted',
        ]);

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 1,
            'name' => 'January 2026',
            'window_start' => now()->subDays(2),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);
        ReportingPeriod::create([
            'year' => 2026,
            'month' => 2,
            'name' => 'February 2026',
            'window_start' => now()->subDays(2),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'fund_source_id' => $gaaId,
            'year' => 2026,
            'annual_target' => 20,
            'q1_target' => 20,
            'm1_target' => 10,
            'm2_target' => 10,
        ]);

        // 1. Default 'warn' mode: submitting actual > 0 with 0 MOVs succeeds with soft notice + audit flag
        config(['bpi.mov_gate_mode' => 'warn']);
        $this->actingAs($encoder)->post(route('monthly-reports.save'), [
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $gaaId,
            'year' => 2026,
            'month' => 1,
            'action' => 'submit',
            'items' => [
                ['bed2_plan_id' => $plan->id, 'actual' => 10],
            ],
        ])
            ->assertRedirect()
            ->assertSessionHas('status')
            ->assertSessionHas('mov_warning');

        $janReport = MonthlyReport::where('operating_unit_id', $unit->id)->where('year', 2026)->where('month', 1)->firstOrFail();
        $this->assertSame('submitted', $janReport->status);

        $submitLog = AuditLog::where('action', 'monthly_report.submitted')
            ->where('auditable_id', $janReport->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(1, $submitLog->new_values['missing_mov_count'] ?? null);

        $this->actingAs($encoder)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 1, 'fund_source_id' => $gaaId]))
            ->assertOk()
            ->assertSee('Missing MOV')
            ->assertSee('COA Evidence Notice:')
            ->assertSee('Evidence Pack (.zip)');

        // 2. 'strict' mode: submitting actual > 0 with 0 MOVs is blocked
        config(['bpi.mov_gate_mode' => 'strict']);
        $this->actingAs($encoder)->post(route('monthly-reports.save'), [
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $gaaId,
            'year' => 2026,
            'month' => 2,
            'action' => 'submit',
            'items' => [
                ['bed2_plan_id' => $plan->id, 'actual' => 10],
            ],
        ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $febBefore = MonthlyReport::where('operating_unit_id', $unit->id)->where('year', 2026)->where('month', 2)->first();
        $this->assertNull($febBefore);

        // Attach a valid MOV file and retry strict submission
        $this->actingAs($encoder)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $plan->id,
            'year' => 2026,
            'month' => 2,
            'file' => UploadedFile::fake()->create('feb-field-log.pdf', 64, 'application/pdf'),
        ])->assertOk();

        $mov = MeansOfVerification::where('file_name', 'feb-field-log.pdf')->firstOrFail();
        $this->createdMovPaths[] = $mov->file_path;

        $this->actingAs($encoder)->post(route('monthly-reports.save'), [
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $gaaId,
            'year' => 2026,
            'month' => 2,
            'action' => 'submit',
            'items' => [
                ['bed2_plan_id' => $plan->id, 'actual' => 10],
            ],
        ])
            ->assertRedirect()
            ->assertSessionHas('status')
            ->assertSessionMissing('mov_warning')
            ->assertSessionMissing('error');

        $febAfter = MonthlyReport::where('operating_unit_id', $unit->id)->where('year', 2026)->where('month', 2)->firstOrFail();
        $this->assertSame('submitted', $febAfter->status);
    }

    public function test_monthly_evidence_pack_downloads_zip_with_manifest_and_enforces_ou_isolation(): void
    {
        $cpmd = OperatingUnit::factory()->create(['code' => 'CPMD']);
        $nsqcs = OperatingUnit::factory()->create(['code' => 'NSQCS']);
        $cpmdEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $cpmd->id]);
        $nsqcsEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $nsqcs->id]);
        $admin = $this->createUserWithRole('admin');

        $gaaId = FundSource::defaultId();
        $pap = PAP::factory()->create(['code' => 'PAP-COA']);
        $cpmdInd = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $cpmd->id,
            'code' => 'CPMD-IND1',
        ]);
        $nsqcsInd = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $nsqcs->id,
            'code' => 'NSQCS-IND1',
        ]);

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 3,
            'name' => 'March 2026',
            'window_start' => now()->subDays(2),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        $cpmdPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $cpmd->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $cpmdInd->id,
            'fund_source_id' => $gaaId,
            'year' => 2026,
            'annual_target' => 10,
            'm3_target' => 10,
        ]);
        $nsqcsPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $nsqcs->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $nsqcsInd->id,
            'fund_source_id' => $gaaId,
            'year' => 2026,
            'annual_target' => 10,
            'm3_target' => 10,
        ]);

        $this->actingAs($cpmdEncoder)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $cpmdPlan->id,
            'year' => 2026,
            'month' => 3,
            'file' => UploadedFile::fake()->create('cpmd-proof.pdf', 40, 'application/pdf'),
        ])->assertOk();
        $this->actingAs($nsqcsEncoder)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $nsqcsPlan->id,
            'year' => 2026,
            'month' => 3,
            'file' => UploadedFile::fake()->create('nsqcs-proof.pdf', 40, 'application/pdf'),
        ])->assertOk();

        foreach (MeansOfVerification::all() as $mov) {
            $this->createdMovPaths[] = $mov->file_path;
        }

        // Empty scope redirects with friendly error
        $this->actingAs($cpmdEncoder)
            ->get(route('monthly-reports.export.evidence-pack', ['year' => 2026, 'month' => 5]))
            ->assertRedirect()
            ->assertSessionHas('error');

        // CPMD encoder requesting operating_unit_id=all stays locked to CPMD only
        $encoderResponse = $this->actingAs($cpmdEncoder)
            ->get(route('monthly-reports.export.evidence-pack', [
                'year' => 2026,
                'month' => 3,
                'operating_unit_id' => 'all',
                'fund_source_id' => $gaaId,
            ]));
        $encoderResponse->assertOk()->assertHeader('Content-Type', 'application/zip');

        $encoderZip = $this->inspectZipBinary($encoderResponse->streamedContent());

        $this->assertContains('00_EVIDENCE_MANIFEST.csv', $encoderZip['names']);
        $this->assertTrue(collect($encoderZip['names'])->contains(fn (string $n): bool => str_contains($n, 'cpmd-proof.pdf')));
        $this->assertFalse(collect($encoderZip['names'])->contains(fn (string $n): bool => str_contains($n, 'nsqcs-proof.pdf')));
        $this->assertStringContainsString('cpmd-proof.pdf', $encoderZip['manifest']);
        $this->assertStringNotContainsString('nsqcs-proof.pdf', $encoderZip['manifest']);

        // Admin downloading bureau-wide Evidence Pack receives both OUs
        $adminResponse = $this->actingAs($admin)
            ->get(route('monthly-reports.export.evidence-pack', [
                'year' => 2026,
                'month' => 3,
                'operating_unit_id' => 'all',
                'fund_source_id' => 'all',
            ]));
        $adminResponse->assertOk()->assertHeader('Content-Type', 'application/zip');

        $adminZip = $this->inspectZipBinary($adminResponse->streamedContent());

        $this->assertTrue(collect($adminZip['names'])->contains(fn (string $n): bool => str_contains($n, 'cpmd-proof.pdf')));
        $this->assertTrue(collect($adminZip['names'])->contains(fn (string $n): bool => str_contains($n, 'nsqcs-proof.pdf')));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'mov.evidence_pack_downloaded',
            'user_id' => $admin->id,
        ]);
    }

    public function test_quarterly_evidence_pack_spans_quarter_and_respects_validated_only_filter(): void
    {
        $unit = OperatingUnit::factory()->create(['code' => 'NPQSD']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $evaluator = $this->createUserWithRole('evaluator');

        $gaaId = FundSource::defaultId();
        $pap = PAP::factory()->create(['code' => 'PAP-Q1']);
        $indicator = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unit->id,
            'code' => 'NPQSD-Q1',
        ]);

        foreach ([1 => 'January 2026', 2 => 'February 2026'] as $m => $name) {
            ReportingPeriod::create([
                'year' => 2026,
                'month' => $m,
                'name' => $name,
                'window_start' => now()->subDays(2),
                'window_end' => now()->addDays(5),
                'is_active' => true,
                'status' => 'open',
            ]);
        }

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'fund_source_id' => $gaaId,
            'year' => 2026,
            'annual_target' => 30,
            'q1_target' => 30,
            'm1_target' => 15,
            'm2_target' => 15,
        ]);

        $this->actingAs($encoder)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $plan->id,
            'year' => 2026,
            'month' => 1,
            'file' => UploadedFile::fake()->create('jan-evaluated.pdf', 50, 'application/pdf'),
        ])->assertOk();
        $this->actingAs($encoder)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $plan->id,
            'year' => 2026,
            'month' => 2,
            'file' => UploadedFile::fake()->create('feb-draft.pdf', 50, 'application/pdf'),
        ])->assertOk();

        foreach (MeansOfVerification::all() as $mov) {
            $this->createdMovPaths[] = $mov->file_path;
        }

        MonthlyReport::where('operating_unit_id', $unit->id)
            ->where('year', 2026)
            ->where('month', 1)
            ->update(['status' => 'evaluated', 'evaluated_by' => $evaluator->id, 'evaluated_at' => now()]);

        $this->actingAs($evaluator)
            ->get(route('quarterly-reports.index', ['year' => 2026, 'quarter' => 1, 'operating_unit_id' => $unit->id, 'fund_source_id' => $gaaId]))
            ->assertOk()
            ->assertSee('Evidence Pack (.zip)')
            ->assertSee('(2)');

        // Q1 all statuses includes both Jan & Feb MOVs
        $q1AllResponse = $this->actingAs($evaluator)
            ->get(route('quarterly-reports.export.evidence-pack', [
                'year' => 2026,
                'quarter' => 1,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $gaaId,
            ]));
        $q1AllResponse->assertOk()->assertHeader('Content-Type', 'application/zip');

        $q1AllZip = $this->inspectZipBinary($q1AllResponse->streamedContent());
        $this->assertTrue(collect($q1AllZip['names'])->contains(fn (string $n): bool => str_contains($n, 'jan-evaluated.pdf')));
        $this->assertTrue(collect($q1AllZip['names'])->contains(fn (string $n): bool => str_contains($n, 'feb-draft.pdf')));

        // Q1 validated_only=1 includes ONLY Jan evaluated MOV
        $q1ValResponse = $this->actingAs($evaluator)
            ->get(route('quarterly-reports.export.evidence-pack', [
                'year' => 2026,
                'quarter' => 1,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $gaaId,
                'validated_only' => 1,
            ]));
        $q1ValResponse->assertOk()->assertHeader('Content-Type', 'application/zip');

        $q1ValZip = $this->inspectZipBinary($q1ValResponse->streamedContent());
        $this->assertTrue(collect($q1ValZip['names'])->contains(fn (string $n): bool => str_contains($n, 'jan-evaluated.pdf')));
        $this->assertFalse(collect($q1ValZip['names'])->contains(fn (string $n): bool => str_contains($n, 'feb-draft.pdf')));

        $auditLog = AuditLog::where('action', 'mov.evidence_pack_downloaded')
            ->where('user_id', $evaluator->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('quarterly', $auditLog->new_values['scope'] ?? null);
        $this->assertTrue((bool) ($auditLog->new_values['validated_only'] ?? false));
    }
}
