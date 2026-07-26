<?php

namespace App\Actions\GrocerySessions;

use App\Models\GrocerySession;
use App\Models\GrocerySessionItem;

final class ToggleGrocerySessionItem
{
    public function handle(GrocerySession $session, GrocerySessionItem $item, bool $checked): void
    {
        $item->update([
            'checked_at' => $checked ? now() : null,
            'checked_in_phase' => $checked ? $session->phase : null,
        ]);
    }
}
