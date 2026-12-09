<?php
#FundSourceFactory.php
namespace Database\Factories;

use App\Models\FundSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FundSource>
 */
class FundSourceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('FS-????')),
            'name' => fake()->words(3, true).' Fund',
            'description' => fake()->sentence(),
            'is_active' => true,
        ];
    }
}
