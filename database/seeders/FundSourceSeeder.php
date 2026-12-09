<?php
#FundSourceSeeder.php
namespace Database\Seeders;

use App\Models\FundSource;
use Illuminate\Database\Seeder;

class FundSourceSeeder extends Seeder
{
    /**
     * Seed standard BPI BED-2 funding sources.
     */
    public function run(): void
    {
        $sources = [
            [
                'code' => 'GAA',
                'name' => 'Regular / General Appropriations Act (GAA)',
                'description' => 'Regular agency appropriation under the General Appropriations Act (GAA).',
                'is_active' => true,
            ],
            [
                'code' => 'RICE',
                'name' => 'National Rice Program',
                'description' => 'DA National Rice Program banner allocation.',
                'is_active' => true,
            ],
            [
                'code' => 'CORN',
                'name' => 'National Corn Program',
                'description' => 'DA National Corn Program banner allocation.',
                'is_active' => true,
            ],
            [
                'code' => 'HVCDP',
                'name' => 'High Value Crops Development Program (HVCDP)',
                'description' => 'High Value Crops Development Program funding allocation.',
                'is_active' => true,
            ],
            [
                'code' => 'NOAP',
                'name' => 'National Organic Agriculture Program (NOAP)',
                'description' => 'National Organic Agriculture Program allocation.',
                'is_active' => true,
            ],
            [
                'code' => 'NUPAP',
                'name' => 'National Urban & Peri-Urban Agriculture Program (NUPAP)',
                'description' => 'Urban and Peri-Urban Agriculture Program allocation.',
                'is_active' => true,
            ],
            [
                'code' => 'CONT',
                'name' => 'Continuing Appropriations',
                'description' => 'Prior-year continuing appropriations carried over to current fiscal year.',
                'is_active' => true,
            ],
            [
                'code' => 'TRUST',
                'name' => 'Trust / Special Purpose Fund',
                'description' => 'Externally funded, RCEF, or special purpose trust allocations.',
                'is_active' => true,
            ],
        ];

        foreach ($sources as $source) {
            FundSource::query()->updateOrCreate(
                ['code' => $source['code']],
                [
                    'name' => $source['name'],
                    'description' => $source['description'],
                    'is_active' => $source['is_active'],
                ]
            );
        }
    }
}
