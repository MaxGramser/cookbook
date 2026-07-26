<?php

namespace App\Models;

use App\Support\Groceries\StoreAisle;
use Database\Factories\GrocerySessionItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-off extra on a grocery list — something the user decided to grab for
 * this trip only, so it never becomes part of a recipe.
 */
#[Fillable(['grocery_session_id', 'name', 'quantity_text', 'store_aisle', 'position', 'checked_at', 'checked_in_phase'])]
class GrocerySessionItem extends Model
{
    /** @use HasFactory<GrocerySessionItemFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'store_aisle' => StoreAisle::class,
            'checked_at' => 'datetime',
        ];
    }

    public function grocerySession(): BelongsTo
    {
        return $this->belongsTo(GrocerySession::class);
    }

    public function isChecked(): bool
    {
        return $this->checked_at !== null;
    }
}
