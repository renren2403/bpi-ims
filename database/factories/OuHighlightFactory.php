<?php
#OuHighlightFactory.php
namespace Database\Factories;

use App\Models\OperatingUnit;
use App\Models\OuHighlight;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OuHighlight>
 */
class OuHighlightFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'operating_unit_id' => OperatingUnit::factory(),
            'title' => $this->faker->sentence(6),
            'category' => $this->faker->randomElement(['Field Operations', 'Seed Quality', 'Quarantine', 'Research & Crops', 'Engineering', 'Milestone']),
            'highlight_date' => 'December 2026',
            'display_start_date' => null,
            'display_end_date' => null,
            'summary' => $this->faker->paragraph(2),
            'body' => $this->faker->paragraphs(3, true),
            'photo_path' => null,
            'sort_order' => 0,
            'is_published' => true,
            'published_at' => now(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => [
            'is_published' => false,
            'published_at' => null,
            'expired_at' => null,
        ]);
    }
}
