<?php
#UatDemoSeeder.php
namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Bed2Plan;
use App\Models\Bed2PlanAmendment;
use App\Models\FundSource;
use App\Models\MeansOfVerification;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\OuHighlight;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\ReportingPeriod;
use App\Models\UnlockRequest;
use App\Models\User;
use App\Notifications\WorkflowDatabaseNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

class UatDemoSeeder extends Seeder
{
    public const FISCAL_YEAR = 2026;

    public const DEFAULT_PASSWORD = 'Password123!';

    /**
     * Populate realistic multi-OU, multi-fund FY 2026 UAT data for bureau-wide testing.
     */
    public function run(): void
    {
        if (app()->environment('production') && ! app()->runningUnitTests()) {
            $this->command?->warn('UatDemoSeeder is disabled in production environment.');

            return;
        }

        $this->call([
            RoleAndPermissionSeeder::class,
            PermissionSeeder::class,
            OperatingUnitSeeder::class,
            FundSourceSeeder::class,
            PAPSeeder::class,
            UserSeeder::class,
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $units = [
            'CPMD' => OperatingUnit::where('code', 'CPMD')->firstOrFail(),
            'NSQCS' => OperatingUnit::where('code', 'NSQCS')->firstOrFail(),
            'NPQSD' => OperatingUnit::where('code', 'NPQSD')->firstOrFail(),
            'BNCRDC' => OperatingUnit::where('code', 'BNCRDC')->firstOrFail(),
        ];

        $funds = [
            'GAA' => FundSource::where('code', 'GAA')->firstOrFail(),
            'RICE' => FundSource::where('code', 'RICE')->firstOrFail(),
            'CORN' => FundSource::where('code', 'CORN')->firstOrFail(),
            'HVCDP' => FundSource::where('code', 'HVCDP')->firstOrFail(),
        ];

        $actors = $this->seedUatUsers($units);
        $periods = $this->seedReportingPeriods();
        $planRecords = $this->seedPapsIndicatorsAndPlans($units, $funds, $actors);
        $this->seedSampleAmendments($planRecords, $actors);
        $reportsByKey = $this->seedMonthlyReportsAndMovs($units, $funds, $periods, $planRecords, $actors);
        $this->seedSampleOuHighlights($units, $actors);
        $this->seedNotifications($units, $funds, $actors, $reportsByKey);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        if ($this->command !== null) {
            $this->command->info('UatDemoSeeder completed for FY '.self::FISCAL_YEAR.'.');
            $this->command->table(
                ['Role', 'Unit', 'Email', 'Password'],
                [
                    ['Superadmin', 'PMO', 'superadmin@bpi.gov.ph', self::DEFAULT_PASSWORD],
                    ['Admin', 'PMO', 'admin@bpi.gov.ph', self::DEFAULT_PASSWORD],
                    ['PMO Evaluator', 'PMO', 'evaluator@bpi.gov.ph', self::DEFAULT_PASSWORD],
                    ['Executive Director', 'PMO', 'director@bpi.gov.ph', self::DEFAULT_PASSWORD],
                    ['Division Chief', 'CPMD', 'chief@bpi.gov.ph', self::DEFAULT_PASSWORD],
                    ['Encoder', 'CPMD', 'encoder@bpi.gov.ph', self::DEFAULT_PASSWORD],
                    ['Division Chief', 'NSQCS', 'chief.nsqcs@bpi.gov.ph', self::DEFAULT_PASSWORD],
                    ['Encoder', 'NSQCS', 'encoder.nsqcs@bpi.gov.ph', self::DEFAULT_PASSWORD],
                    ['Division Chief', 'NPQSD', 'chief.npqsd@bpi.gov.ph',        self::DEFAULT_PASSWORD],
                    ['Encoder', 'NPQSD', 'encoder.npqsd@bpi.gov.ph', self::DEFAULT_PASSWORD],
                    ['Center Chief', 'BNCRDC', 'chief.bncrdc@bpi.gov.ph', self::DEFAULT_PASSWORD],
                    ['Encoder', 'BNCRDC', 'encoder.bncrdc@bpi.gov.ph', self::DEFAULT_PASSWORD],
                ]
            );
        }
    }

    /**
     * @param  array<string, OperatingUnit>  $units
     * @return array{
     *     admin: User,
     *     evaluator: User,
     *     director: User,
     *     heads: array<string, User>,
     *     encoders: array<string, User>
     * }
     */
    private function seedUatUsers(array $units): array
    {
        $passwordHash = Hash::make(self::DEFAULT_PASSWORD);

        $admin = User::where('email', 'admin@bpi.gov.ph')->firstOrFail();
        $evaluator = User::where('email', 'evaluator@bpi.gov.ph')->firstOrFail();
        $director = User::where('email', 'director@bpi.gov.ph')->firstOrFail();

        $heads = [
            'CPMD' => User::where('email', 'chief@bpi.gov.ph')->firstOrFail(),
        ];
        $encoders = [
            'CPMD' => User::where('email', 'encoder@bpi.gov.ph')->firstOrFail(),
        ];

        $unitAccounts = [
            'NSQCS' => [
                'head' => [
                    'email' => 'chief.nsqcs@bpi.gov.ph',
                    'name' => 'Maria Santos',
                    'designation' => 'Chief, National Seed Quality Control Services',
                ],
                'encoder' => [
                    'email' => 'encoder.nsqcs@bpi.gov.ph',
                    'name' => 'Carlo Mendoza',
                    'designation' => 'NSQCS Seed Quality Planning Officer',
                ],
            ],
            'NPQSD' => [
                'head' => [
                    'email' => 'chief.npqsd@bpi.gov.ph',
                    'name' => 'Roberto Villanueva',
                    'designation' => 'Chief, National Plant Quarantine Services Division',
                ],
                'encoder' => [
                    'email' => 'encoder.npqsd@bpi.gov.ph',
                    'name' => 'Liza Reyes',
                    'designation' => 'NPQSD Quarantine Operations Encoder',
                ],
            ],
            'BNCRDC' => [
                'head' => [
                    'email' => 'chief.bncrdc@bpi.gov.ph',
                    'name' => 'Elena Bautista',
                    'designation' => 'Center Chief, Baguio NCRDC',
                ],
                'encoder' => [
                    'email' => 'encoder.bncrdc@bpi.gov.ph',
                    'name' => 'Marco Dizon',
                    'designation' => 'BNCRDC Highland Crops Encoder',
                ],
            ],
        ];

        foreach ($unitAccounts as $ouCode => $pair) {
            $unit = $units[$ouCode];

            $head = User::updateOrCreate(
                ['email' => $pair['head']['email']],
                [
                    'name' => $pair['head']['name'],
                    'designation' => $pair['head']['designation'],
                    'operating_unit_id' => $unit->id,
                    'password' => $passwordHash,
                    'is_active' => true,
                    'approval_status' => 'approved',
                    'email_verified_at' => now(),
                ]
            );
            $head->syncRoles(['ou-head']);

            $encoder = User::updateOrCreate(
                ['email' => $pair['encoder']['email']],
                [
                    'name' => $pair['encoder']['name'],
                    'designation' => $pair['encoder']['designation'],
                    'operating_unit_id' => $unit->id,
                    'password' => $passwordHash,
                    'is_active' => true,
                    'approval_status' => 'approved',
                    'email_verified_at' => now(),
                ]
            );
            $encoder->syncRoles(['encoder']);

            $unit->update([
                'division_chief_id' => $head->id,
                'reporting_officer_id' => $encoder->id,
            ]);

            $heads[$ouCode] = $head;
            $encoders[$ouCode] = $encoder;
        }

        return [
            'admin' => $admin,
            'evaluator' => $evaluator,
            'director' => $director,
            'heads' => $heads,
            'encoders' => $encoders,
        ];
    }

    /**
     * @return array<int, ReportingPeriod>
     */
    private function seedReportingPeriods(): array
    {
        $definitions = [
            1 => [
                'name' => 'January 2026 Monthly Physical Accomplishment',
                'window_start' => now()->subDays(95),
                'window_end' => now()->subDays(85),
                'is_active' => false,
                'status' => 'closed',
                'remarks' => 'UAT demo period — closed after PMO certification.',
            ],
            2 => [
                'name' => 'February 2026 Monthly Physical Accomplishment',
                'window_start' => now()->subDays(65),
                'window_end' => now()->subDays(55),
                'is_active' => false,
                'status' => 'closed',
                'remarks' => 'UAT demo period — closed (supports Unlock Request UAT).',
            ],
            3 => [
                'name' => 'March 2026 Monthly Physical Accomplishment',
                'window_start' => now()->subDays(35),
                'window_end' => now()->subDays(25),
                'is_active' => false,
                'status' => 'closed',
                'remarks' => 'UAT demo period — Q1 closing month.',
            ],
            4 => [
                'name' => 'April 2026 Monthly Physical Accomplishment',
                'window_start' => now()->subDays(2),
                'window_end' => now()->addDays(14),
                'is_active' => true,
                'status' => 'open',
                'remarks' => 'UAT active submission window for testing week.',
            ],
        ];

        $periods = [];
        foreach ($definitions as $month => $attrs) {
            $periods[$month] = ReportingPeriod::updateOrCreate(
                ['year' => self::FISCAL_YEAR, 'month' => $month],
                $attrs
            );
        }

        return $periods;
    }

    /**
     * @param  array<string, OperatingUnit>  $units
     * @param  array<string, FundSource>  $funds
     * @param  array{admin: User, evaluator: User, director: User, heads: array<string, User>, encoders: array<string, User>}  $actors
     * @return list<array{ou: string, fund: string, mode: string, plan: Bed2Plan, monthly: array<int, float>}>
     */
    private function seedPapsIndicatorsAndPlans(array $units, array $funds, array $actors): array
    {
        $papSpecs = [
            'CPMD' => [
                'code' => 'PAP-UAT-CPMD',
                'name' => 'Crop Pest Surveillance & Integrated Management Program',
                'category' => 'III. OPERATIONS',
                'description' => 'Bureau-wide pest monitoring, early warning, and biological control agent deployment.',
            ],
            'NSQCS' => [
                'code' => 'PAP-UAT-NSQCS',
                'name' => 'Seed Quality Assurance & Laboratory Accreditation Program',
                'category' => 'III. OPERATIONS',
                'description' => 'National seed testing, field inspection, and accredited seed lab maintenance.',
            ],
            'NPQSD' => [
                'code' => 'PAP-UAT-NPQSD',
                'name' => 'Plant Quarantine Regulatory & Border Biosecurity Services',
                'category' => 'III. OPERATIONS',
                'description' => 'Import/export phytosanitary certification and port interception operations.',
            ],
            'BNCRDC' => [
                'code' => 'PAP-UAT-BNCRDC',
                'name' => 'Highland Crop Production & Research Center Support',
                'category' => 'II. SUPPORT TO OPERATIONS',
                'description' => 'Cordillera highland vegetable seedstock multiplication and research facilities.',
            ],
        ];

        $paps = [];
        foreach ($papSpecs as $ouCode => $spec) {
            $paps[$ouCode] = PAP::updateOrCreate(
                ['code' => $spec['code']],
                [
                    'name' => $spec['name'],
                    'category' => $spec['category'],
                    'description' => $spec['description'],
                    'is_active' => true,
                ]
            );
        }

        $indicatorSpecs = [
            // CPMD (GAA, RICE, CORN approved; HVCDP submitted_to_head)
            [
                'ou' => 'CPMD', 'fund' => 'GAA', 'code' => 'UAT-CPMD-GAA-01',
                'sub_program' => 'Pest Surveillance & Early Warning', 'sub_group' => '',
                'activity' => 'Regional Pest Monitoring', 'sub_activity' => 'Field Surveillance Missions',
                'name' => 'Number of pest surveillance inspections conducted',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [12, 12, 14, 15, 14, 15, 14, 14, 15, 15, 15, 15],
            ],
            [
                'ou' => 'CPMD', 'fund' => 'GAA', 'code' => 'UAT-CPMD-GAA-02',
                'sub_program' => 'Biocontrol Agent Production', 'sub_group' => 'Regional Biocontrol Labs',
                'activity' => 'Laboratory Operations', 'sub_activity' => 'Rearing Facility Maintenance',
                'name' => 'Number of regional biocontrol mass-rearing laboratories maintained',
                'mode' => Bed2Plan::MODE_MAINTAINED, 'status' => 'approved',
                'monthly' => [6, 6, 6, 6, 6, 6, 6, 6, 6, 6, 6, 6],
            ],
            [
                'ou' => 'CPMD', 'fund' => 'GAA', 'code' => 'UAT-CPMD-GAA-03',
                'sub_program' => 'Technical Advisory Dissemination', 'sub_group' => '',
                'activity' => 'Extension & Training', 'sub_activity' => 'LGU Pest Clinics',
                'name' => 'Number of pest management advisories and farmer clinics delivered',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [8, 8, 10, 10, 10, 10, 10, 10, 10, 8, 8, 8],
            ],
            [
                'ou' => 'CPMD', 'fund' => 'RICE', 'code' => 'UAT-CPMD-RICE-01',
                'sub_program' => 'National Rice Pest Protection', 'sub_group' => 'Rice Black Bug Watch',
                'activity' => 'Rice Field Validation', 'sub_activity' => 'Transect Pest Surveys',
                'name' => 'Number of rice pest hotspot municipalities validated',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [10, 10, 12, 12, 10, 10, 10, 10, 10, 8, 8, 8],
            ],
            [
                'ou' => 'CPMD', 'fund' => 'RICE', 'code' => 'UAT-CPMD-RICE-02',
                'sub_program' => 'National Rice Pest Protection', 'sub_group' => 'Early Warning Stations',
                'activity' => 'Light Trap Network', 'sub_activity' => 'Station Maintenance',
                'name' => 'Number of rice pest light-trap monitoring stations maintained',
                'mode' => Bed2Plan::MODE_MAINTAINED, 'status' => 'approved',
                'monthly' => [12, 12, 12, 12, 12, 12, 12, 12, 12, 12, 12, 12],
            ],
            [
                'ou' => 'CPMD', 'fund' => 'CORN', 'code' => 'UAT-CPMD-CORN-01',
                'sub_program' => 'Fall Armyworm Response', 'sub_group' => '',
                'activity' => 'Corn Bio-Control Dispatch', 'sub_activity' => 'Trichogramma Card Deployment',
                'name' => 'Number of corn clusters supplied with Trichogramma biocontrol cards',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [15, 15, 20, 20, 20, 20, 15, 15, 15, 15, 15, 15],
            ],
            [
                'ou' => 'CPMD', 'fund' => 'HVCDP', 'code' => 'UAT-CPMD-HVCDP-01',
                'sub_program' => 'High-Value Crop Pest Forensics', 'sub_group' => '',
                'activity' => 'Diagnostic Clinic Services', 'sub_activity' => 'Sample Assays',
                'name' => 'Number of high-value crop pest diagnostic samples analyzed',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'submitted_to_head',
                'monthly' => [20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20],
            ],

            // NSQCS (GAA, RICE, CORN approved)
            [
                'ou' => 'NSQCS', 'fund' => 'GAA', 'code' => 'UAT-NSQCS-GAA-01',
                'sub_program' => 'Seed Testing & Certification', 'sub_group' => '',
                'activity' => 'Central & Regional Seed Labs', 'sub_activity' => 'Germination & Purity Testing',
                'name' => 'Number of seed lots tested and certified for germination standards',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [40, 45, 50, 50, 45, 45, 40, 40, 45, 45, 40, 35],
            ],
            [
                'ou' => 'NSQCS', 'fund' => 'GAA', 'code' => 'UAT-NSQCS-GAA-02',
                'sub_program' => 'ISO/ISTA Lab Compliance', 'sub_group' => '',
                'activity' => 'Laboratory Quality Management', 'sub_activity' => 'Satellite Testing Stations',
                'name' => 'Number of accredited seed testing laboratories maintained operational',
                'mode' => Bed2Plan::MODE_MAINTAINED, 'status' => 'approved',
                'monthly' => [14, 14, 14, 14, 14, 14, 14, 14, 14, 14, 14, 14],
            ],
            [
                'ou' => 'NSQCS', 'fund' => 'RICE', 'code' => 'UAT-NSQCS-RICE-01',
                'sub_program' => 'Inbred & Hybrid Rice Certification', 'sub_group' => '',
                'activity' => 'Seed Field Inspection', 'sub_activity' => 'Grow-Out & Field Roguing Audits',
                'name' => 'Number of rice seed production areas inspected for certification',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [25, 30, 35, 30, 30, 25, 25, 30, 35, 30, 25, 20],
            ],
            [
                'ou' => 'NSQCS', 'fund' => 'CORN', 'code' => 'UAT-NSQCS-CORN-01',
                'sub_program' => 'OPV & Hybrid Corn Seed Quality', 'sub_group' => '',
                'activity' => 'Seed Moisture & Purity Audits', 'sub_activity' => 'Warehouse Lot Verification',
                'name' => 'Number of corn seed warehouse lots audited and tagged',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [18, 18, 22, 22, 20, 20, 18, 18, 20, 20, 18, 16],
            ],

            // NPQSD (GAA, HVCDP approved)
            [
                'ou' => 'NPQSD', 'fund' => 'GAA', 'code' => 'UAT-NPQSD-GAA-01',
                'sub_program' => 'Import/Export Phytosanitary Clearance', 'sub_group' => '',
                'activity' => 'Port Inspection Services', 'sub_activity' => 'SPS Import Clearances',
                'name' => 'Number of phytosanitary certificates and clearances issued within SLA',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [120, 120, 130, 130, 130, 130, 125, 125, 130, 135, 135, 140],
            ],
            [
                'ou' => 'NPQSD', 'fund' => 'GAA', 'code' => 'UAT-NPQSD-GAA-02',
                'sub_program' => 'Border Quarantine Stations', 'sub_group' => '',
                'activity' => 'Seaport & Airport K9/Inspection', 'sub_activity' => 'Station Readiness',
                'name' => 'Number of plant quarantine inspection ports maintained operational',
                'mode' => Bed2Plan::MODE_MAINTAINED, 'status' => 'approved',
                'monthly' => [18, 18, 18, 18, 18, 18, 18, 18, 18, 18, 18, 18],
            ],
            [
                'ou' => 'NPQSD', 'fund' => 'HVCDP', 'code' => 'UAT-NPQSD-HVCDP-01',
                'sub_program' => 'Export Mango & Banana Compliance', 'sub_group' => '',
                'activity' => 'Packing House & Vapor Heat Audits', 'sub_activity' => 'Accreditation Inspections',
                'name' => 'Number of high-value export packing facilities audited for phytosanitary compliance',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [6, 6, 8, 8, 8, 8, 8, 8, 8, 10, 10, 10],
            ],

            // BNCRDC (GAA, HVCDP approved)
            [
                'ou' => 'BNCRDC', 'fund' => 'GAA', 'code' => 'UAT-BNCRDC-GAA-01',
                'sub_program' => 'Center Research Facilities Maintenance', 'sub_group' => '',
                'activity' => 'Greenhouse & Tissue Culture Lab', 'sub_activity' => 'Screenhouse Operations',
                'name' => 'Number of highland screenhouses and tissue culture labs maintained',
                'mode' => Bed2Plan::MODE_MAINTAINED, 'status' => 'approved',
                'monthly' => [4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4],
            ],
            [
                'ou' => 'BNCRDC', 'fund' => 'HVCDP', 'code' => 'UAT-BNCRDC-HVCDP-01',
                'sub_program' => 'Clean Potato & Strawberry Planting Materials', 'sub_group' => '',
                'activity' => 'Cooperator Nursery Distribution', 'sub_activity' => 'Meristem Plantlet Allocation',
                'name' => 'Number of highland farmer-cooperators supplied with clean planting materials',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [20, 25, 30, 35, 35, 30, 25, 25, 30, 30, 25, 20],
            ],
            [
                'ou' => 'BNCRDC', 'fund' => 'HVCDP', 'code' => 'UAT-BNCRDC-HVCDP-02',
                'sub_program' => 'Highland Varietal Adaptation Trials', 'sub_group' => 'Benguet Variety Trial',
                'activity' => 'Ongoing Field Trials', 'sub_activity' => 'Data Recording',
                'name' => 'Number of highland vegetable variety trial plots established',
                'mode' => Bed2Plan::MODE_CUMULATIVE, 'status' => 'approved',
                'monthly' => [4, 4, 4, 6, 6, 6, 4, 4, 4, 4, 2, 2],
            ],
        ];

        $planRecords = [];

        foreach ($indicatorSpecs as $spec) {
            $ouCode = $spec['ou'];
            $fundCode = $spec['fund'];
            $unit = $units[$ouCode];
            $fund = $funds[$fundCode];
            $pap = $paps[$ouCode];
            $months = $spec['monthly'];
            $isMaintained = $spec['mode'] === Bed2Plan::MODE_MAINTAINED;

            $indicator = PerformanceIndicator::updateOrCreate(
                ['code' => $spec['code']],
                [
                    'pap_id' => $pap->id,
                    'operating_unit_id' => $unit->id,
                    'sub_program' => $spec['sub_program'],
                    'sub_group' => $spec['sub_group'],
                    'activity' => $spec['activity'],
                    'sub_activity' => $spec['sub_activity'],
                    'name' => $spec['name'],
                    'type' => 'output',
                    'is_active' => true,
                ]
            );

            $q1 = $isMaintained ? $months[0] : ($months[0] + $months[1] + $months[2]);
            $q2 = $isMaintained ? $months[3] : ($months[3] + $months[4] + $months[5]);
            $q3 = $isMaintained ? $months[6] : ($months[6] + $months[7] + $months[8]);
            $q4 = $isMaintained ? $months[9] : ($months[9] + $months[10] + $months[11]);
            $annual = $isMaintained ? $months[0] : array_sum($months);

            $isApproved = $spec['status'] === 'approved';
            $plan = Bed2Plan::updateOrCreate(
                [
                    'operating_unit_id' => $unit->id,
                    'performance_indicator_id' => $indicator->id,
                    'year' => self::FISCAL_YEAR,
                    'fund_source_id' => $fund->id,
                ],
                [
                    'pap_id' => $pap->id,
                    'target_mode' => $spec['mode'],
                    'annual_target' => $annual,
                    'q1_target' => $q1,
                    'q2_target' => $q2,
                    'q3_target' => $q3,
                    'q4_target' => $q4,
                    'm1_target' => $months[0],
                    'm2_target' => $months[1],
                    'm3_target' => $months[2],
                    'm4_target' => $months[3],
                    'm5_target' => $months[4],
                    'm6_target' => $months[5],
                    'm7_target' => $months[6],
                    'm8_target' => $months[7],
                    'm9_target' => $months[8],
                    'm10_target' => $months[9],
                    'm11_target' => $months[10],
                    'm12_target' => $months[11],
                    'status' => $spec['status'],
                    'remarks' => $isApproved
                        ? 'Approved FY 2026 physical target baseline.'
                        : 'Awaiting Division Chief endorsement for HVCDP expansion targets.',
                    'submitted_by' => $actors['encoders'][$ouCode]->id,
                    'head_approved_by' => $isApproved ? $actors['heads'][$ouCode]->id : null,
                    'pmo_approved_by' => $isApproved ? $actors['evaluator']->id : null,
                ]
            );

            if ($isApproved) {
                $planRecords[] = [
                    'ou' => $ouCode,
                    'fund' => $fundCode,
                    'mode' => $spec['mode'],
                    'plan' => $plan,
                    'monthly' => $months,
                ];
            }
        }

        return $planRecords;
    }

    /**
     * @param  array<string, OperatingUnit>  $units
     * @param  array<string, FundSource>  $funds
     * @param  array<int, ReportingPeriod>  $periods
     * @param  list<array{ou: string, fund: string, mode: string, plan: Bed2Plan, monthly: array<int, float>}>  $planRecords
     * @param  array{admin: User, evaluator: User, director: User, heads: array<string, User>, encoders: array<string, User>}  $actors
     * @return array<string, MonthlyReport>
     */
    private function seedMonthlyReportsAndMovs(
        array $units,
        array $funds,
        array $periods,
        array $planRecords,
        array $actors
    ): array {
        $plansByScope = [];
        foreach ($planRecords as $record) {
            $scopeKey = "{$record['ou']}:{$record['fund']}";
            $plansByScope[$scopeKey][] = $record;
        }

        // Scenario matrix per scope across Months 1-4
        $reportStatuses = [
            'CPMD:GAA' => [1 => 'evaluated', 2 => 'evaluated', 3 => 'evaluated', 4 => 'submitted'],
            'CPMD:RICE' => [1 => 'evaluated', 2 => 'evaluated', 3 => 'returned', 4 => 'submitted'],
            'CPMD:CORN' => [1 => 'evaluated', 2 => 'evaluated', 3 => 'evaluated', 4 => 'draft'],
            'NSQCS:GAA' => [1 => 'evaluated', 2 => 'evaluated', 3 => 'evaluated', 4 => 'head_approved'],
            'NSQCS:RICE' => [1 => 'evaluated', 2 => 'evaluated', 3 => 'evaluated', 4 => 'head_approved'],
            'NSQCS:CORN' => [1 => 'evaluated', 2 => 'evaluated', 3 => 'evaluated', 4 => 'submitted'],
            'NPQSD:GAA' => [1 => 'evaluated', 2 => 'evaluated', 3 => 'evaluated', 4 => 'evaluated'],
            'NPQSD:HVCDP' => [1 => 'evaluated', 2 => 'evaluated', 3 => 'evaluated', 4 => 'evaluated'],
            'BNCRDC:GAA' => [1 => 'evaluated', 2 => 'evaluated', 3 => 'evaluated', 4 => 'draft'],
            'BNCRDC:HVCDP' => [1 => 'evaluated', 2 => 'evaluated', 3 => 'head_approved', 4 => 'returned'],
        ];

        $returnDetails = [
            'CPMD:RICE:3' => [
                'stage' => 'PMO',
                'actor' => $actors['evaluator'],
                'reason' => 'Please attach signed regional field transect tally sheet and reconcile rice black bug slippage variance in Region III.',
            ],
            'BNCRDC:HVCDP:4' => [
                'stage' => 'Division Chief',
                'actor' => $actors['heads']['BNCRDC'],
                'reason' => 'Clarify distribution count for La Trinidad farmer-cooperators and attach signed distribution log.',
            ],
        ];

        $reportsByKey = [];

        foreach ($plansByScope as $scopeKey => $scopePlans) {
            [$ouCode, $fundCode] = explode(':', $scopeKey, 2);
            $unit = $units[$ouCode];
            $fund = $funds[$fundCode];
            $encoder = $actors['encoders'][$ouCode];
            $head = $actors['heads'][$ouCode];
            $evaluator = $actors['evaluator'];

            for ($month = 1; $month <= 4; $month++) {
                $status = $reportStatuses[$scopeKey][$month] ?? 'evaluated';
                $period = $periods[$month];
                $returnKey = "{$scopeKey}:{$month}";
                $returnMeta = $returnDetails[$returnKey] ?? null;

                $baseTime = CarbonImmutable::create(self::FISCAL_YEAR, $month, min(24, 15 + $month), 9, 0, 0);
                if ($month === 4) {
                    $baseTime = CarbonImmutable::instance(now())->subHours(8);
                }

                $isSubmittedOrBeyond = in_array($status, ['submitted', 'head_approved', 'evaluated', 'returned'], true);
                $isHeadApprovedOrBeyond = in_array($status, ['head_approved', 'evaluated'], true)
                    || ($status === 'returned' && ($returnMeta['stage'] ?? '') === 'PMO');
                $isEvaluated = $status === 'evaluated';

                $report = MonthlyReport::updateOrCreate(
                    [
                        'operating_unit_id' => $unit->id,
                        'reporting_period_id' => $period->id,
                        'fund_source_id' => $fund->id,
                    ],
                    [
                        'year' => self::FISCAL_YEAR,
                        'month' => $month,
                        'status' => $status,
                        'remarks' => $returnMeta !== null
                            ? "Returned by {$returnMeta['stage']}: {$returnMeta['reason']}"
                            : null,
                        'submitted_by' => $isSubmittedOrBeyond ? $encoder->id : null,
                        'submitted_at' => $isSubmittedOrBeyond ? $baseTime : null,
                        'head_approved_by' => $isHeadApprovedOrBeyond ? $head->id : null,
                        'head_approved_at' => $isHeadApprovedOrBeyond ? $baseTime->addHours(2) : null,
                        'evaluated_by' => $isEvaluated ? $evaluator->id : null,
                        'evaluated_at' => $isEvaluated ? $baseTime->addHours(4) : null,
                    ]
                );

                $reportsByKey[$returnKey] = $report;

                foreach ($scopePlans as $itemIdx => $planRecord) {
                    $plan = $planRecord['plan'];
                    $target = (float) $planRecord['monthly'][$month - 1];
                    $specCode = (string) ($plan->performanceIndicator?->code ?? '');

                    [$actual, $rca] = $this->resolveAccomplishmentScenario(
                        $specCode,
                        $month,
                        $target,
                        $itemIdx,
                        $planRecord['mode']
                    );

                    $variance = round($actual - $target, 2);
                    $pct = $target > 0 ? ($actual / $target) * 100 : 100.0;
                    $slippageRate = $target > 0 ? round(max(0.0, 100.0 - $pct), 2) : 0.0;
                    $itemStatus = match (true) {
                        $target <= 0 || $pct >= 100.0 => 'on_track',
                        $pct >= 80.0 => 'caution',
                        default => 'critical_slippage',
                    };

                    $item = MonthlyReportItem::updateOrCreate(
                        [
                            'monthly_report_id' => $report->id,
                            'performance_indicator_id' => $plan->performance_indicator_id,
                        ],
                        [
                            'bed2_plan_id' => $plan->id,
                            'target' => $target,
                            'actual' => $actual,
                            'variance' => $variance,
                            'slippage_rate' => $slippageRate,
                            'status' => $itemStatus,
                            'root_cause' => $rca['root_cause'],
                            'immediate_correction' => $rca['immediate_correction'],
                            'preventative_action' => $rca['preventative_action'],
                            'remarks' => $rca['remarks'],
                        ]
                    );

                    // Attach a real previewable sample PDF MOV on CPMD GAA April Month 4 first item
                    if ($scopeKey === 'CPMD:GAA' && $month === 4 && $itemIdx === 0) {
                        $this->seedSamplePdfMov($unit, $item, $encoder);
                    }
                }

                $this->seedReportAuditTimeline($report, $encoder, $head, $evaluator, $returnMeta, $baseTime, count($scopePlans));
            }
        }

        // Approved UnlockRequest on returned CPMD:RICE March report (closed period) so encoder can revise & re-submit
        if (isset($reportsByKey['CPMD:RICE:3'])) {
            $cpmdRiceMar = $reportsByKey['CPMD:RICE:3'];
            UnlockRequest::updateOrCreate(
                [
                    'monthly_report_id' => $cpmdRiceMar->id,
                    'requested_by' => $actors['encoders']['CPMD']->id,
                ],
                [
                    'operating_unit_id' => $units['CPMD']->id,
                    'reason' => 'Reconcile March Region III rice black bug validation log returned by PMO.',
                    'status' => 'approved',
                    'reviewed_by' => $actors['evaluator']->id,
                    'reviewed_at' => now()->subHours(5),
                    'review_remarks' => 'Approved for 7-day revision window.',
                    'expires_at' => now()->addDays(7),
                ]
            );
        }

        // Pending UnlockRequest on NPQSD:GAA February report so PMO/Admin can test approval flow
        if (isset($reportsByKey['NPQSD:GAA:2'])) {
            $npqsdFeb = $reportsByKey['NPQSD:GAA:2'];
            UnlockRequest::updateOrCreate(
                [
                    'monthly_report_id' => $npqsdFeb->id,
                    'requested_by' => $actors['encoders']['NPQSD']->id,
                ],
                [
                    'operating_unit_id' => $units['NPQSD']->id,
                    'reason' => 'Late port customs clearance tallies from Batangas Sub-Port received after cutoff.',
                    'status' => 'pending',
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'review_remarks' => null,
                    'expires_at' => null,
                ]
            );
        }

        return $reportsByKey;
    }

    /**
     * @return array{0: float, 1: array{root_cause: ?string, immediate_correction: ?string, preventative_action: ?string, remarks: ?string}}
     */
    private function resolveAccomplishmentScenario(
        string $indicatorCode,
        int $month,
        float $target,
        int $itemIdx,
        string $mode
    ): array {
        $emptyRca = [
            'root_cause' => null,
            'immediate_correction' => null,
            'preventative_action' => null,
            'remarks' => null,
        ];

        // Maintained indicators stay at 100% except one deliberate caution case on CPMD:RICE light-trap M3
        if ($mode === Bed2Plan::MODE_MAINTAINED) {
            if ($indicatorCode === 'UAT-CPMD-RICE-02' && $month === 3) {
                return [
                    max(0.0, $target - 1),
                    [
                        'root_cause' => 'One solar light-trap telemetry unit in Nueva Ecija sustained typhoon wind damage.',
                        'immediate_correction' => 'Installed temporary manual trap assembly and logged readings daily.',
                        'preventative_action' => 'Stock spare mast brackets and solar controllers at regional stations.',
                        'remarks' => '11 of 12 stations operational pending bracket replacement.',
                    ],
                ];
            }

            return [$target, $emptyRca];
        }

        // Unfinished draft row with missing RCA so encoder sees live RCA warning banner immediately
        if ($indicatorCode === 'UAT-CPMD-CORN-01' && $month === 4) {
            return [round($target * 0.65, 2), $emptyRca];
        }

        // Intentional slippage rows with complete 3-part RCA
        $slippages = [
            'UAT-CPMD-GAA-01:2' => [
                0.75,
                [
                    'root_cause' => 'Heavy monsoon rains prevented field vehicle entry to two upland barangays in Region II.',
                    'immediate_correction' => 'Coordinated with Municipal Agriculture Offices for foot-patrol verification.',
                    'preventative_action' => 'Pre-schedule wet-season pest monitoring sorties ahead of weather advisories.',
                    'remarks' => '9 of 12 missions finished; 3 rescheduled to early March.',
                ],
            ],
            'UAT-CPMD-GAA-01:4' => [
                0.80,
                [
                    'root_cause' => 'Two pest surveillance teams redeployed for emergency locust scouting in Mindoro.',
                    'immediate_correction' => 'Paired regional focal staff to absorb remaining April monitoring sites.',
                    'preventative_action' => 'Maintain standby rapid-assessment roster separate from routine sorties.',
                    'remarks' => '12 of 15 April inspections completed.',
                ],
            ],
            'UAT-CPMD-RICE-01:3' => [
                0.67,
                [
                    'root_cause' => 'Delayed turnover of LGU barangay infestation baseline lists in Region III.',
                    'immediate_correction' => 'Deployed CPMD mobile validation team directly to priority municipalities.',
                    'preventative_action' => 'Require LGU pre-validation submissions 10 days before quarterly cutoff.',
                    'remarks' => '8 of 12 hotspot municipalities validated.',
                ],
            ],
            'UAT-NSQCS-RICE-01:3' => [
                0.86,
                [
                    'root_cause' => 'Staggered rice harvesting schedule shifted 5 seed grower plots into April maturity window.',
                    'immediate_correction' => 'Issued updated inspection calendar and prioritized early-maturing seed farms.',
                    'preventative_action' => 'Synchronize crop-cut monitoring with regional planting-date registries.',
                    'remarks' => '30 of 35 areas inspected; remaining 5 queued for April.',
                ],
            ],
            'UAT-NPQSD-HVCDP-01:2' => [
                0.83,
                [
                    'root_cause' => 'Export packing house delayed annual thermal calibration of vapor heat treatment chambers.',
                    'immediate_correction' => 'Conducted pre-audit readiness checklist and issued corrective schedule.',
                    'preventative_action' => 'Send 45-day calibration reminders prior to peak mango export season.',
                    'remarks' => '5 of 6 facilities accredited.',
                ],
            ],
            'UAT-BNCRDC-HVCDP-01:4' => [
                0.71,
                [
                    'root_cause' => 'Cold-spell hardening delayed release of second batch of meristem potato plantlets.',
                    'immediate_correction' => 'Supplied initial 25 highland farmer-cooperators and staged April delivery Batch B.',
                    'preventative_action' => 'Add heated propagation bench capacity for Q1-Q2 highland batches.',
                    'remarks' => '25 of 35 cooperators served pending signed distribution log.',
                ],
            ],
        ];

        $lookupKey = "{$indicatorCode}:{$month}";
        if (isset($slippages[$lookupKey])) {
            [$ratio, $rca] = $slippages[$lookupKey];

            return [round($target * $ratio, 2), $rca];
        }

        // Mix slight over-achievement and exact 100% target hits for realistic analytics bars
        if (($month + $itemIdx) % 4 === 0 && $target > 0) {
            return [round($target * 1.08, 2), $emptyRca];
        }

        return [$target, $emptyRca];
    }

    private function seedSamplePdfMov(OperatingUnit $unit, MonthlyReportItem $item, User $encoder): void
    {
        $relativeDir = 'mov/'.self::FISCAL_YEAR.'/4/unit-'.$unit->id;
        $filename = 'CPMD_April_2026_Surveillance_Summary.pdf';
        $relativePath = "{$relativeDir}/{$filename}";
        $absolutePath = storage_path('app/'.$relativePath);

        if (! is_file($absolutePath)) {
            File::ensureDirectoryExists(dirname($absolutePath), 0755, true);
            $pdfPayload = $this->buildMinimalPdfDocument(
                'BPI-IPMS UAT Sample MOV — CPMD April 2026 Pest Surveillance Summary'
            );
            file_put_contents($absolutePath, $pdfPayload);
        }

        MeansOfVerification::firstOrCreate(
            [
                'monthly_report_item_id' => $item->id,
                'file_name' => $filename,
            ],
            [
                'file_path' => $relativePath,
                'file_type' => 'application/pdf',
                'file_size' => is_file($absolutePath) ? (int) filesize($absolutePath) : 512,
                'uploaded_by' => $encoder->id,
                'description' => 'Sample surveillance field summary report for inline PDF preview UAT.',
            ]
        );
    }

    private function buildMinimalPdfDocument(string $titleText): string
    {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $titleText);
        $stream = "BT\n/F1 12 Tf\n48 740 Td\n({$escaped}) Tj\n0 -22 Td\n(Generated by BPI-IPMS UatDemoSeeder for inline MOV preview testing.) Tj\nET";

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length ".strlen($stream)." >>\nstream\n{$stream}\nendstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    /**
     * @param  array{stage: string, actor: User, reason: string}|null  $returnMeta
     */
    private function seedReportAuditTimeline(
        MonthlyReport $report,
        User $encoder,
        User $head,
        User $evaluator,
        ?array $returnMeta,
        CarbonImmutable $baseTime,
        int $itemCount
    ): void {
        $hasExistingLogs = AuditLog::query()
            ->where('auditable_type', MonthlyReport::class)
            ->where('auditable_id', $report->id)
            ->exists();

        if ($hasExistingLogs) {
            return;
        }

        $entries = [];

        if ($report->status === 'draft') {
            $entries[] = [
                'user_id' => $encoder->id,
                'action' => 'monthly_report.saved_draft',
                'new_values' => [
                    'year' => $report->year,
                    'month' => $report->month,
                    'status' => 'draft',
                    'items' => $itemCount,
                    'resubmitted' => false,
                ],
                'timestamp' => $baseTime,
            ];
        } else {
            $entries[] = [
                'user_id' => $encoder->id,
                'action' => 'monthly_report.submitted',
                'new_values' => [
                    'year' => $report->year,
                    'month' => $report->month,
                    'status' => 'submitted',
                    'items' => $itemCount,
                    'resubmitted' => false,
                ],
                'timestamp' => $baseTime,
            ];

            if (in_array($report->status, ['head_approved', 'evaluated'], true)
                || ($report->status === 'returned' && ($returnMeta['stage'] ?? '') === 'PMO')) {
                $entries[] = [
                    'user_id' => $head->id,
                    'action' => 'monthly_report.head_approved',
                    'new_values' => ['status' => 'head_approved'],
                    'timestamp' => $baseTime->addHours(2),
                ];
            }

            if ($report->status === 'evaluated') {
                $entries[] = [
                    'user_id' => $evaluator->id,
                    'action' => 'monthly_report.evaluated',
                    'new_values' => ['status' => 'evaluated'],
                    'timestamp' => $baseTime->addHours(4),
                ];
            } elseif ($report->status === 'returned' && $returnMeta !== null) {
                $entries[] = [
                    'user_id' => $returnMeta['actor']->id,
                    'action' => 'monthly_report.returned',
                    'new_values' => [
                        'status' => 'returned',
                        'stage' => $returnMeta['stage'],
                        'reason' => $returnMeta['reason'],
                        'remarks' => "Returned by {$returnMeta['stage']}: {$returnMeta['reason']}",
                    ],
                    'timestamp' => $baseTime->addHours(4),
                ];
            }
        }

        foreach ($entries as $entry) {
            $log = AuditLog::create([
                'user_id' => $entry['user_id'],
                'action' => $entry['action'],
                'auditable_type' => MonthlyReport::class,
                'auditable_id' => $report->id,
                'old_values' => null,
                'new_values' => $entry['new_values'],
                'ip_address' => '127.0.0.1',
                'user_agent' => 'UatDemoSeeder/1.0',
            ]);
            $log->created_at = $entry['timestamp'];
            $log->updated_at = $entry['timestamp'];
            $log->save();
        }
    }

    /**
     * @param  array<string, OperatingUnit>  $units
     * @param  array<string, FundSource>  $funds
     * @param  array{admin: User, evaluator: User, director: User, heads: array<string, User>, encoders: array<string, User>}  $actors
     * @param  array<string, MonthlyReport>  $reportsByKey
     */
    private function seedNotifications(array $units, array $funds, array $actors, array $reportsByKey): void
    {
        $items = [
            [
                'user' => $actors['encoders']['CPMD'],
                'event_key' => 'monthly.returned',
                'title' => 'March 2026 RICE Report Returned by PMO',
                'body' => 'PMO returned CPMD March 2026 (RICE) for revision. An active 7-day unlock override is enabled for immediate correction.',
                'url' => route('monthly-reports.index', ['year' => self::FISCAL_YEAR, 'month' => 3, 'fund_source_id' => $funds['RICE']->id]),
                'label' => 'Revise March Report',
                'tone' => 'rose',
            ],
            [
                'user' => $actors['encoders']['CPMD'],
                'event_key' => 'period.reminder',
                'title' => 'April 2026 Reporting Window Open',
                'body' => 'CORN April 2026 monthly targets remain in draft with one Root Cause Analysis entry pending completion.',
                'url' => route('monthly-reports.index', ['year' => self::FISCAL_YEAR, 'month' => 4, 'fund_source_id' => $funds['CORN']->id]),
                'label' => 'Finish CORN Draft',
                'tone' => 'amber',
            ],
            [
                'user' => $actors['heads']['CPMD'],
                'event_key' => 'monthly.submitted',
                'title' => '2 April 2026 Reports Ready for Division Endorsement',
                'body' => 'CPMD GAA (with PDF MOV) and RICE April 2026 reports are submitted and ready for single or batch endorsement.',
                'url' => route('monthly-reports.index', ['year' => self::FISCAL_YEAR, 'month' => 4, 'fund_source_id' => 'all']),
                'label' => 'Review & Batch Endorse',
                'tone' => 'indigo',
            ],
            [
                'user' => $actors['heads']['CPMD'],
                'event_key' => 'bed2.submitted_to_head',
                'title' => 'HVCDP FY 2026 BED-2 Target Plan Awaiting Endorsement',
                'body' => 'Jose Dalisay submitted the FY 2026 HVCDP indicator target plan for Division Chief review.',
                'url' => route('bed2-plans.index', ['year' => self::FISCAL_YEAR, 'fund_source_id' => $funds['HVCDP']->id]),
                'label' => 'Review BED-2 Plan',
                'tone' => 'indigo',
            ],
            [
                'user' => $actors['evaluator'],
                'event_key' => 'monthly.head_approved',
                'title' => '3 Endorsed Reports Awaiting PMO Certification',
                'body' => 'NSQCS April (GAA & RICE) and BNCRDC March (HVCDP) are ready for PMO validation & lock.',
                'url' => route('monthly-reports.index', ['year' => self::FISCAL_YEAR, 'month' => 4, 'operating_unit_id' => $units['NSQCS']->id, 'fund_source_id' => 'all']),
                'label' => 'Open PMO Validation Queue',
                'tone' => 'indigo',
            ],
            [
                'user' => $actors['admin'],
                'event_key' => 'unlock.requested',
                'title' => 'Pending Unlock Request from NPQSD',
                'body' => 'Liza Reyes requested an unlock for NPQSD February 2026 GAA to encode Batangas port tallies.',
                'url' => route('unlock-requests.index'),
                'label' => 'Review Unlock Request',
                'tone' => 'amber',
            ],
            [
                'user' => $actors['director'],
                'event_key' => 'quarterly.ready',
                'title' => 'Q1 2026 DBM BAR No. 1 Consolidated Summary Ready',
                'body' => 'Q1 2026 physical accomplishments across GAA, RICE, CORN, and HVCDP are available on the Executive Dashboard.',
                'url' => route('executive.dashboard'),
                'label' => 'View Executive Analytics',
                'tone' => 'emerald',
            ],
            [
                'user' => $actors['encoders']['BNCRDC'],
                'event_key' => 'monthly.returned',
                'title' => 'April 2026 HVCDP Report Returned by Center Chief',
                'body' => 'Elena Bautista returned BNCRDC April 2026 (HVCDP) for cooperator distribution clarification.',
                'url' => route('monthly-reports.index', ['year' => self::FISCAL_YEAR, 'month' => 4, 'fund_source_id' => $funds['HVCDP']->id]),
                'label' => 'Open Returned Sheet',
                'tone' => 'rose',
            ],
        ];

        foreach ($items as $item) {
            /** @var User $recipient */
            $recipient = $item['user'];
            $alreadyExists = $recipient->notifications()->get()->contains(function ($notification) use ($item): bool {
                $data = is_array($notification->data) ? $notification->data : [];

                return ($data['event_key'] ?? '') === $item['event_key']
                    && ($data['title'] ?? '') === $item['title'];
            });

            if ($alreadyExists) {
                continue;
            }

            $recipient->notify(new WorkflowDatabaseNotification(
                eventKey: $item['event_key'],
                title: $item['title'],
                body: $item['body'],
                actionUrl: $item['url'],
                actionLabel: $item['label'],
                tone: $item['tone'],
            ));
        }
    }

    /**
     * Seed one approved v1 -> v2 mid-year baseline amendment and one pending amendment for UAT.
     *
     * @param  list<array{ou: string, fund: string, mode: string, plan: Bed2Plan, monthly: array<int, float>}>  $planRecords
     * @param  array{admin: User, evaluator: User, director: User, heads: array<string, User>, encoders: array<string, User>}  $actors
     */
    private function seedSampleAmendments(array $planRecords, array $actors): void
    {
        $approvedRecord = collect($planRecords)->first(
            fn (array $rec): bool => $rec['ou'] === 'NPQSD' && $rec['fund'] === 'GAA'
        );

        if ($approvedRecord !== null) {
            /** @var Bed2Plan $plan */
            $plan = $approvedRecord['plan']->fresh();
            $existingApproved = Bed2PlanAmendment::where('reference_no', 'UAT-AMD-2026-001')->first();

            if ($existingApproved === null) {
                $previousSnapshot = Bed2PlanAmendment::snapshotFromPlan($plan);
                $v1Annual = (float) ($plan->original_annual_target ?? $plan->annual_target);

                $mTargets = [];
                for ($m = 1; $m <= 12; $m++) {
                    $base = (float) $plan->{"m{$m}_target"};
                    $mTargets["m{$m}_target"] = $m >= 7 ? round($base + 10, 2) : $base;
                }
                $qTargets = Bed2Plan::computeQuarterTargets($mTargets, $plan->target_mode);
                $newAnnual = $plan->target_mode === Bed2Plan::MODE_MAINTAINED
                    ? (float) max($mTargets)
                    : round((float) array_sum($mTargets), 2);

                $proposedSnapshot = array_merge([
                    'target_mode' => $plan->target_mode,
                    'annual_target' => $newAnnual,
                    'q1_target' => round($qTargets['q1_target'], 2),
                    'q2_target' => round($qTargets['q2_target'], 2),
                    'q3_target' => round($qTargets['q3_target'], 2),
                    'q4_target' => round($qTargets['q4_target'], 2),
                ], $mTargets);

                $plan->forceFill(array_merge([
                    'baseline_version' => 2,
                    'original_annual_target' => $v1Annual,
                    'annual_target' => $newAnnual,
                ], $qTargets, $mTargets))->save();

                Bed2PlanAmendment::create([
                    'bed2_plan_id' => $plan->id,
                    'operating_unit_id' => $plan->operating_unit_id,
                    'fund_source_id' => $plan->fund_source_id,
                    'year' => $plan->year,
                    'from_version' => 1,
                    'to_version' => 2,
                    'amendment_type' => 'supplemental_budget',
                    'reference_no' => 'UAT-AMD-2026-001',
                    'justification' => 'Mid-year supplemental allocation for expanded Q3–Q4 port phytosanitary inspections.',
                    'previous_snapshot' => $previousSnapshot,
                    'proposed_snapshot' => $proposedSnapshot,
                    'status' => Bed2PlanAmendment::STATUS_APPROVED,
                    'requested_by' => $actors['encoders']['NPQSD']->id,
                    'head_endorsed_by' => $actors['heads']['NPQSD']->id,
                    'head_endorsed_at' => CarbonImmutable::create(self::FISCAL_YEAR, 4, 5, 10, 0),
                    'reviewed_by' => $actors['evaluator']->id,
                    'reviewed_at' => CarbonImmutable::create(self::FISCAL_YEAR, 4, 6, 15, 30),
                    'review_remarks' => 'Verified against supplemental GAA allotment; v2 baseline locked.',
                ]);
            }
        }

        $pendingRecord = collect($planRecords)->first(
            fn (array $rec): bool => $rec['ou'] === 'CPMD' && $rec['fund'] === 'RICE'
        );

        if ($pendingRecord !== null) {
            /** @var Bed2Plan $pendingPlan */
            $pendingPlan = $pendingRecord['plan']->fresh();
            $previousSnapshot = Bed2PlanAmendment::snapshotFromPlan($pendingPlan);

            $mTargets = [];
            for ($m = 1; $m <= 12; $m++) {
                $base = (float) $pendingPlan->{"m{$m}_target"};
                if ($m === 5) {
                    $mTargets["m{$m}_target"] = round(max(0, $base - 5), 2);
                } elseif ($m === 8) {
                    $mTargets["m{$m}_target"] = round($base + 5, 2);
                } else {
                    $mTargets["m{$m}_target"] = $base;
                }
            }
            $qTargets = Bed2Plan::computeQuarterTargets($mTargets, $pendingPlan->target_mode);
            $proposedAnnual = $pendingPlan->target_mode === Bed2Plan::MODE_MAINTAINED
                ? (float) max($mTargets)
                : round((float) array_sum($mTargets), 2);

            $proposedSnapshot = array_merge([
                'target_mode' => $pendingPlan->target_mode,
                'annual_target' => $proposedAnnual,
                'q1_target' => round($qTargets['q1_target'], 2),
                'q2_target' => round($qTargets['q2_target'], 2),
                'q3_target' => round($qTargets['q3_target'], 2),
                'q4_target' => round($qTargets['q4_target'], 2),
            ], $mTargets);

            Bed2PlanAmendment::updateOrCreate(
                ['reference_no' => 'UAT-AMD-2026-002'],
                [
                    'bed2_plan_id' => $pendingPlan->id,
                    'operating_unit_id' => $pendingPlan->operating_unit_id,
                    'fund_source_id' => $pendingPlan->fund_source_id,
                    'year' => $pendingPlan->year,
                    'from_version' => $pendingPlan->baseline_version,
                    'to_version' => $pendingPlan->baseline_version + 1,
                    'amendment_type' => 'schedule_rephasing',
                    'justification' => 'Rephasing 5 regional pest surveillance sorties from May to August wet-season planting.',
                    'previous_snapshot' => $previousSnapshot,
                    'proposed_snapshot' => $proposedSnapshot,
                    'status' => Bed2PlanAmendment::STATUS_PENDING_HEAD,
                    'requested_by' => $actors['encoders']['CPMD']->id,
                ]
            );
        }
    }

    /**
     * Seed sample published OU Highlights for the landing carousel and PMO showcase manager.
     *
     * @param  array<string, OperatingUnit>  $units
     * @param  array{admin: User, evaluator: User, director: User, heads: array<string, User>, encoders: array<string, User>}  $actors
     */
    private function seedSampleOuHighlights(array $units, array $actors): void
    {
        $samples = [
            [
                'operating_unit_id' => $units['CPMD']->id,
                'title' => 'CPMD Advances Coordinated Pest Surveillance Across Luzon Rice Clusters',
                'category' => 'Field Operations',
                'highlight_date' => 'Q2 2026',
                'display_start_date' => self::FISCAL_YEAR.'-01-01',
                'display_end_date' => self::FISCAL_YEAR.'-12-31',
                'summary' => 'Crop Pest Management Division completed early-warning pest monitoring and rapid response briefings across major rice-producing provinces.',
                'body' => "The Crop Pest Management Division (CPMD) strengthened regional early-warning surveillance across Luzon rice clusters to safeguard wet-season yields.\n\nField teams coordinated with Regional Crop Protection Centers to deploy trap monitoring, validate pest incidence tallies, and issue timely advisories to partner LGUs.",
                'sort_order' => 10,
            ],
            [
                'operating_unit_id' => $units['NSQCS']->id,
                'title' => 'NSQCS Accelerates Seed Quality Certification for FY 2026 Planting Season',
                'category' => 'Seed Quality',
                'highlight_date' => 'Q2 2026',
                'display_start_date' => self::FISCAL_YEAR.'-01-01',
                'display_end_date' => self::FISCAL_YEAR.'-12-31',
                'summary' => 'National Seed Quality Control Services expanded laboratory germination and purity testing turnaround ahead of peak rice and corn distribution.',
                'body' => "The National Seed Quality Control Services (NSQCS) streamlined regional laboratory workflows to expedite certification of inbred and hybrid seed lots.\n\nUpdated quality assurance protocols ensure seed growers and farmer cooperatives receive verified planting materials on schedule.",
                'sort_order' => 11,
            ],
        ];

        foreach ($samples as $sample) {
            OuHighlight::updateOrCreate(
                ['title' => $sample['title']],
                array_merge($sample, [
                    'is_published' => true,
                    'published_at' => CarbonImmutable::create(self::FISCAL_YEAR, 4, 1, 8, 0),
                    'created_by' => $actors['evaluator']->id,
                    'updated_by' => $actors['evaluator']->id,
                ])
            );
        }
    }
}
