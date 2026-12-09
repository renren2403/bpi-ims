<?php

namespace Tests\Feature;

use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function createUserWithRole(string $role, array $attributes = []): User
    {
        /** @var User $user */
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    public function test_guest_cannot_access_global_search_endpoint(): void
    {
        $this->get(route('global-search', ['q' => 'rice']))
            ->assertRedirect(route('login'));
    }

    public function test_topbar_renders_ctrl_k_command_palette_trigger_and_modal(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $this->actingAs($encoder)
            ->get(route('encoder.dashboard'))
            ->assertOk()
            ->assertSee('id="topbarSearchTrigger"', false)
            ->assertSee('id="globalSearchModal"', false)
            ->assertSee('Ctrl+K');
    }

    public function test_empty_query_returns_role_appropriate_quick_navigation_items(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $admin = $this->createUserWithRole('admin');

        $encoderRes = $this->actingAs($encoder)->getJson(route('global-search'));
        $encoderRes->assertOk();
        $encoderTitles = collect($encoderRes->json('groups.0.items'))->pluck('title')->all();
        $this->assertContains('BED-2 Physical Target Plans', $encoderTitles);
        $this->assertNotContains('User Management Directory', $encoderTitles);

        $adminRes = $this->actingAs($admin)->getJson(route('global-search'));
        $adminRes->assertOk();
        $adminTitles = collect($adminRes->json('groups.0.items'))->pluck('title')->all();
        $this->assertContains('Funding Sources Registry', $adminTitles);
        $this->assertContains('User Management Directory', $adminTitles);
    }

    public function test_search_scopes_bed2_units_and_users_by_role(): void
    {
        $unitA = OperatingUnit::factory()->create(['name' => 'Agricultural Engineering Alpha', 'code' => 'AED-A']);
        $unitB = OperatingUnit::factory()->create(['name' => 'Secret Entomology Beta', 'code' => 'CPMD-B']);

        $encoderA = $this->createUserWithRole('encoder', [
            'name' => 'Encoder Alpha',
            'operating_unit_id' => $unitA->id,
        ]);
        $admin = $this->createUserWithRole('admin');
        User::factory()->create([
            'name' => 'Special Staff Match',
            'email' => 'special.staff@bpi.gov.ph',
        ]);

        $pap = PAP::factory()->create(['code' => 'PAP-301', 'name' => 'Greenhouse Modernization Program']);
        $indA = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unitA->id,
            'name' => 'Smart Solar Dryers Installed',
        ]);
        $indB = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unitB->id,
            'name' => 'Secret Unit B Target',
        ]);

        $rice = FundSource::factory()->create(['code' => 'RICE', 'name' => 'National Rice Allocation']);

        Bed2Plan::factory()->create([
            'operating_unit_id' => $unitA->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indA->id,
            'fund_source_id' => $rice->id,
            'year' => 2026,
            'status' => 'approved',
        ]);

        Bed2Plan::factory()->create([
            'operating_unit_id' => $unitB->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indB->id,
            'fund_source_id' => $rice->id,
            'year' => 2026,
            'status' => 'approved',
        ]);

        // Encoder A searching "Smart Solar" sees Unit A indicator & plan
        $this->actingAs($encoderA)
            ->getJson(route('global-search', ['q' => 'Smart Solar']))
            ->assertOk()
            ->assertSee('Smart Solar Dryers Installed');

        // Encoder A searching Unit B secret target or users gets 0 matches from Unit B / Users
        $encoderSecret = $this->actingAs($encoderA)
            ->getJson(route('global-search', ['q' => 'Secret']))
            ->assertOk();
        $this->assertEmpty($encoderSecret->json('groups'));

        $encoderUsers = $this->actingAs($encoderA)
            ->getJson(route('global-search', ['q' => 'Special Staff']))
            ->assertOk();
        $this->assertEmpty($encoderUsers->json('groups'));

        // Admin searching "Special Staff" finds the User Directory entry
        $this->actingAs($admin)
            ->getJson(route('global-search', ['q' => 'Special Staff']))
            ->assertOk()
            ->assertSee('Special Staff Match')
            ->assertSee('Users Directory');

        // Admin searching "RICE" finds the Fund Source
        $this->actingAs($admin)
            ->getJson(route('global-search', ['q' => 'RICE']))
            ->assertOk()
            ->assertSee('[RICE] National Rice Allocation');
    }

    public function test_global_search_indexes_bed2_amendments_and_role_gated_mancom_briefing(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $evaluator = $this->createUserWithRole('evaluator');
        $executive = $this->createUserWithRole('higher-up');
        $admin = $this->createUserWithRole('admin');

        foreach ([$encoder, $head, $evaluator, $executive, $admin] as $actor) {
            $this->actingAs($actor)
                ->getJson(route('global-search', ['q' => 'amendment']))
                ->assertOk()
                ->assertJsonFragment([
                    'title' => 'BED-2 Baseline Amendments',
                    'url' => route('bed2-plans.amendments.index'),
                ]);
        }

        foreach ([$executive, $evaluator, $admin] as $privilegedActor) {
            $this->actingAs($privilegedActor)
                ->getJson(route('global-search', ['q' => 'mancom']))
                ->assertOk()
                ->assertJsonFragment([
                    'title' => 'Printable ManCom Briefing',
                    'url' => route('executive.briefing.print'),
                ]);
        }

        foreach ([$encoder, $head] as $divisionActor) {
            $res = $this->actingAs($divisionActor)
                ->getJson(route('global-search', ['q' => 'mancom']))
                ->assertOk();
            $this->assertEmpty($res->json('groups'));
        }
    }
}
