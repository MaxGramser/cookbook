<?php

namespace App\Actions\GrocerySessions;

use App\Models\GrocerySession;
use App\Models\GrocerySessionItem;

final class AddGrocerySessionItem
{
    public function __construct(private SortGrocerySessionByAisle $sorter) {}

    /**
     * Drop a one-off extra onto the list and give it a store aisle straight
     * away, so it slots into the right spot in the walking route.
     */
    public function handle(GrocerySession $session, string $name, ?string $quantityText = null): GrocerySessionItem
    {
        $quantityText = trim((string) $quantityText);

        $item = $session->items()->create([
            'name' => trim($name),
            'quantity_text' => $quantityText === '' ? null : $quantityText,
            'position' => ((int) $session->items()->max('position')) + 1,
        ]);

        $session->unsetRelation('items');
        $this->sorter->handleQuietly($session);

        return $item->refresh();
    }
}
