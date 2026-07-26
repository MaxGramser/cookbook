<?php

namespace Database\Factories;

use App\Models\GrocerySession;
use App\Models\GrocerySessionItem;
use App\Support\Groceries\StoreAisle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GrocerySessionItem>
 */
class GrocerySessionItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'grocery_session_id' => GrocerySession::factory(),
            'name' => fake()->randomElement(['tiramisu', 'vla', 'slagroom', 'stroopwafels', 'rode wijn']),
            'quantity_text' => null,
            'store_aisle' => null,
            'position' => 1,
            'checked_at' => null,
            'checked_in_phase' => null,
        ];
    }

    public function sorted(StoreAisle $aisle = StoreAisle::ZuivelEieren): self
    {
        return $this->state(['store_aisle' => $aisle]);
    }

    public function checked(string $phase = GrocerySession::PHASE_SHOPPING): self
    {
        return $this->state(['checked_at' => now(), 'checked_in_phase' => $phase]);
    }
}
