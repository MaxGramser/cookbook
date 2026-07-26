<?php

namespace App\Actions\GrocerySessions;

use App\Ai\Agents\GroceryAisleSorter;
use App\Models\GrocerySession;
use App\Models\GrocerySessionItem;
use App\Models\RecipeIngredient;
use App\Support\Groceries\StoreAisle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ask the LLM where in the supermarket each unsorted entry on a grocery list
 * lives, and cache the answer on the row. Already-classified entries are
 * skipped, so a repeat trip with familiar ingredients costs nothing.
 */
final class SortGrocerySessionByAisle
{
    public function __construct(private GroceryAisleSorter $sorter) {}

    /**
     * @return int the number of entries that were newly classified
     */
    public function handle(GrocerySession $session): int
    {
        $pending = $this->pendingRows($session);

        if ($pending === []) {
            return 0;
        }

        $extracted = $this->sorter->prompt(self::buildPayload($pending));

        $aislesByIndex = self::parseAisles($extracted['items'] ?? []);

        $sorted = 0;
        foreach ($pending as $index => $row) {
            $aisle = $aislesByIndex[$index] ?? null;

            if ($aisle === null) {
                continue;
            }

            $row->forceFill(['store_aisle' => $aisle])->save();
            $sorted++;
        }

        return $sorted;
    }

    /**
     * Same as `handle()`, but never lets an LLM hiccup break the shopping
     * flow — an unsorted list still works, it just is not grouped by aisle.
     */
    public function handleQuietly(GrocerySession $session): int
    {
        try {
            return $this->handle($session);
        } catch (Throwable $e) {
            Log::warning('Sorting grocery session by store aisle failed.', [
                'grocery_session_id' => $session->id,
                'exception' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * Every ingredient and extra on the list that has no aisle yet, keyed by
     * the 1-based index handed to the LLM.
     *
     * @return array<int, RecipeIngredient|GrocerySessionItem>
     */
    private function pendingRows(GrocerySession $session): array
    {
        $session->loadMissing(['items']);

        $ingredients = $this->ingredientsFor($session)
            ->filter(fn (RecipeIngredient $ingredient) => $ingredient->store_aisle === null);

        $items = $session->items
            ->filter(fn (GrocerySessionItem $item) => $item->store_aisle === null);

        $rows = [];
        $index = 1;
        foreach ($ingredients->concat($items) as $row) {
            $rows[$index] = $row;
            $index++;
        }

        return $rows;
    }

    /**
     * @return Collection<int, RecipeIngredient>
     */
    private function ingredientsFor(GrocerySession $session)
    {
        if ($session->isForShortlist()) {
            $session->loadMissing('shortlist.recipes.ingredients');

            return $session->shortlist->recipes
                ->flatMap(fn ($recipe) => $recipe->ingredients);
        }

        $session->loadMissing('recipe.ingredients');

        return $session->recipe->ingredients;
    }

    /**
     * @param  array<int, RecipeIngredient|GrocerySessionItem>  $rows
     */
    private static function buildPayload(array $rows): string
    {
        $lines = ['BOODSCHAPPENLIJST:'];

        foreach ($rows as $index => $row) {
            $lines[] = $index.'. '.self::describe($row);
        }

        return implode("\n", $lines);
    }

    /**
     * The product as the LLM should see it: the name plus whatever amount
     * hint exists, since "1 blik tomaten" lands in a different aisle than
     * "2 tomaten".
     */
    private static function describe(Model $row): string
    {
        if ($row instanceof GrocerySessionItem) {
            return trim($row->name.' '.($row->quantity_text ?? ''));
        }

        $amount = $row->raw_text
            ?? trim(($row->quantity ?? '').' '.($row->unit ?? ''));

        return trim($amount.' '.$row->name);
    }

    /**
     * @return array<int, StoreAisle>
     */
    private static function parseAisles(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $aisles = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['index'])) {
                continue;
            }

            $aisles[(int) $item['index']] = StoreAisle::fromSlug($item['aisle'] ?? null);
        }

        return $aisles;
    }
}
