<?php

use App\Ai\Agents\GroceryAisleSorter;
use App\Models\GrocerySession;
use App\Models\GrocerySessionItem;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Shortlist;
use App\Models\User;
use App\Support\Groceries\StoreAisle;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function groceryUser(): User
{
    return User::factory()->create(['email_verified_at' => now()]);
}

test('advancing to the shopping phase classifies every ingredient into a store aisle', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $ui = RecipeIngredient::factory()->for($recipe)->create(['name' => 'ui', 'position' => 1]);
    $melk = RecipeIngredient::factory()->for($recipe)->create(['name' => 'melk', 'position' => 2]);
    $session = GrocerySession::factory()->for($recipe)->for($user)->create();

    GroceryAisleSorter::fake([
        [
            'items' => [
                ['index' => 1, 'aisle' => 'groente-fruit'],
                ['index' => 2, 'aisle' => 'zuivel-eieren'],
            ],
        ],
    ]);

    $this->actingAs($user)
        ->post("/grocery/{$session->id}/phase", ['phase' => 'shopping'])
        ->assertRedirect();

    expect($ui->fresh()->store_aisle)->toBe(StoreAisle::GroenteFruit);
    expect($melk->fresh()->store_aisle)->toBe(StoreAisle::ZuivelEieren);
});

test('already classified ingredients are not sent to the LLM again', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    RecipeIngredient::factory()->for($recipe)->create([
        'name' => 'ui',
        'position' => 1,
        'store_aisle' => StoreAisle::GroenteFruit,
    ]);
    $session = GrocerySession::factory()->for($recipe)->for($user)->create();

    GroceryAisleSorter::fake([]);

    $this->actingAs($user)
        ->post("/grocery/{$session->id}/phase", ['phase' => 'shopping'])
        ->assertRedirect();

    expect($session->fresh()->phase)->toBe(GrocerySession::PHASE_SHOPPING);
});

test('an unknown aisle slug falls back to overig instead of dropping the item', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $ingredient = RecipeIngredient::factory()->for($recipe)->create(['name' => 'ruimtevoer', 'position' => 1]);
    $session = GrocerySession::factory()->for($recipe)->for($user)->create();

    GroceryAisleSorter::fake([
        ['items' => [['index' => 1, 'aisle' => 'ruimteschip']]],
    ]);

    $this->actingAs($user)->post("/grocery/{$session->id}/phase", ['phase' => 'shopping']);

    expect($ingredient->fresh()->store_aisle)->toBe(StoreAisle::Overig);
});

test('a failing LLM call still lets the user go shopping with an unsorted list', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $ingredient = RecipeIngredient::factory()->for($recipe)->create(['name' => 'ui', 'position' => 1]);
    $session = GrocerySession::factory()->for($recipe)->for($user)->create();

    GroceryAisleSorter::fake([new RuntimeException('provider down')]);

    $this->actingAs($user)
        ->post("/grocery/{$session->id}/phase", ['phase' => 'shopping'])
        ->assertRedirect();

    expect($session->fresh()->phase)->toBe(GrocerySession::PHASE_SHOPPING);
    expect($ingredient->fresh()->store_aisle)->toBeNull();
});

test('a shortlist session sorts ingredients across all of its recipes', function () {
    $user = groceryUser();
    $shortlist = Shortlist::factory()->for($user)->create();
    $pasta = Recipe::factory()->for($user)->create();
    $toetje = Recipe::factory()->for($user)->create();
    $spaghetti = RecipeIngredient::factory()->for($pasta)->create(['name' => 'spaghetti', 'position' => 1]);
    $slagroom = RecipeIngredient::factory()->for($toetje)->create(['name' => 'slagroom', 'position' => 1]);
    $shortlist->recipes()->attach([$pasta->id => ['position' => 1], $toetje->id => ['position' => 2]]);

    $session = GrocerySession::factory()->for($user)->create([
        'recipe_id' => null,
        'shortlist_id' => $shortlist->id,
    ]);

    GroceryAisleSorter::fake([
        [
            'items' => [
                ['index' => 1, 'aisle' => 'pasta-rijst-wereldkeuken'],
                ['index' => 2, 'aisle' => 'zuivel-eieren'],
            ],
        ],
    ]);

    $this->actingAs($user)->post("/grocery/{$session->id}/phase", ['phase' => 'shopping']);

    expect($spaghetti->fresh()->store_aisle)->toBe(StoreAisle::PastaRijstWereldkeuken);
    expect($slagroom->fresh()->store_aisle)->toBe(StoreAisle::ZuivelEieren);
});

test('the sort endpoint reclassifies a list that failed to sort earlier', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $ingredient = RecipeIngredient::factory()->for($recipe)->create(['name' => 'diepvriesdoperwten', 'position' => 1]);
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();

    GroceryAisleSorter::fake([
        ['items' => [['index' => 1, 'aisle' => 'diepvries']]],
    ]);

    $this->actingAs($user)
        ->post("/grocery/{$session->id}/sort")
        ->assertRedirect();

    expect($ingredient->fresh()->store_aisle)->toBe(StoreAisle::Diepvries);
});

test('the show page exposes the aisle catalogue and whether the list is sorted', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    RecipeIngredient::factory()->for($recipe)->create([
        'name' => 'ui',
        'position' => 1,
        'store_aisle' => StoreAisle::GroenteFruit,
    ]);
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();

    $this->actingAs($user)
        ->get("/grocery/{$session->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('grocery/Show')
            ->where('session.is_sorted_by_aisle', true)
            ->where('storeAisles.0.slug', 'groente-fruit')
            ->has('storeAisles', count(StoreAisle::cases()))
        );
});

test('the show page reports an unsorted list when an ingredient has no aisle', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    RecipeIngredient::factory()->for($recipe)->create(['name' => 'ui', 'position' => 1]);
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();

    $this->actingAs($user)
        ->get("/grocery/{$session->id}")
        ->assertInertia(fn ($page) => $page->where('session.is_sorted_by_aisle', false));
});

test('adding an extra item puts it on the list and gives it an aisle', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();

    GroceryAisleSorter::fake([
        ['items' => [['index' => 1, 'aisle' => 'zuivel-eieren']]],
    ]);

    $this->actingAs($user)
        ->post("/grocery/{$session->id}/items", ['name' => 'tiramisu', 'quantity_text' => '1 bakje'])
        ->assertRedirect();

    $item = $session->items()->sole();
    expect($item->name)->toBe('tiramisu');
    expect($item->quantity_text)->toBe('1 bakje');
    expect($item->store_aisle)->toBe(StoreAisle::ZuivelEieren);
});

test('an extra item can be added without a quantity', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();

    GroceryAisleSorter::fake([
        ['items' => [['index' => 1, 'aisle' => 'bier-wijn']]],
    ]);

    $this->actingAs($user)
        ->post("/grocery/{$session->id}/items", ['name' => 'rode wijn'])
        ->assertRedirect();

    expect($session->items()->sole()->quantity_text)->toBeNull();
});

test('adding an extra item requires a name', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();

    $this->actingAs($user)
        ->post("/grocery/{$session->id}/items", ['name' => ''])
        ->assertSessionHasErrors('name');

    expect($session->items()->count())->toBe(0);
});

test('extra items are numbered so they keep the order they were added in', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();

    GroceryAisleSorter::fake([
        ['items' => [['index' => 1, 'aisle' => 'zuivel-eieren']]],
        ['items' => [['index' => 1, 'aisle' => 'bier-wijn']]],
    ]);

    $this->actingAs($user)->post("/grocery/{$session->id}/items", ['name' => 'vla']);
    $this->actingAs($user)->post("/grocery/{$session->id}/items", ['name' => 'rode wijn']);

    expect($session->items()->pluck('name')->all())->toBe(['vla', 'rode wijn']);
    expect($session->items()->pluck('position')->all())->toBe([1, 2]);
});

test('an extra item can be ticked off and un-ticked', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();
    $item = GrocerySessionItem::factory()->for($session)->create();

    $this->actingAs($user)
        ->post("/grocery/{$session->id}/items/{$item->id}", ['checked' => true])
        ->assertRedirect();

    expect($item->fresh()->checked_at)->not->toBeNull();
    expect($item->fresh()->checked_in_phase)->toBe(GrocerySession::PHASE_SHOPPING);

    $this->actingAs($user)->post("/grocery/{$session->id}/items/{$item->id}", ['checked' => false]);

    expect($item->fresh()->checked_at)->toBeNull();
});

test('an extra item can be removed from the list', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();
    $item = GrocerySessionItem::factory()->for($session)->create();

    $this->actingAs($user)
        ->delete("/grocery/{$session->id}/items/{$item->id}")
        ->assertRedirect();

    expect(GrocerySessionItem::query()->where('id', $item->id)->exists())->toBeFalse();
});

test('extra items appear on the show page', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();
    GrocerySessionItem::factory()->for($session)->sorted(StoreAisle::Diepvries)->create(['name' => 'ijs']);

    $this->actingAs($user)
        ->get("/grocery/{$session->id}")
        ->assertInertia(fn ($page) => $page
            ->has('session.items', 1)
            ->where('session.items.0.name', 'ijs')
            ->where('session.items.0.store_aisle', 'diepvries')
            ->where('session.items.0.checked', false)
        );
});

test('an unsorted extra item makes the whole list count as unsorted', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    RecipeIngredient::factory()->for($recipe)->create([
        'name' => 'ui',
        'position' => 1,
        'store_aisle' => StoreAisle::GroenteFruit,
    ]);
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();
    GrocerySessionItem::factory()->for($session)->create(['name' => 'ijs']);

    $this->actingAs($user)
        ->get("/grocery/{$session->id}")
        ->assertInertia(fn ($page) => $page->where('session.is_sorted_by_aisle', false));
});

test('a user cannot touch extra items on someone elses session', function () {
    $owner = groceryUser();
    $other = groceryUser();
    $recipe = Recipe::factory()->for($owner)->create();
    $session = GrocerySession::factory()->for($recipe)->for($owner)->shopping()->create();
    $item = GrocerySessionItem::factory()->for($session)->create();

    $this->actingAs($other)->post("/grocery/{$session->id}/items", ['name' => 'ijs'])->assertForbidden();
    $this->actingAs($other)->post("/grocery/{$session->id}/items/{$item->id}", ['checked' => true])->assertForbidden();
    $this->actingAs($other)->delete("/grocery/{$session->id}/items/{$item->id}")->assertForbidden();
    $this->actingAs($other)->post("/grocery/{$session->id}/sort")->assertForbidden();
});

test('an item belonging to another session cannot be toggled through this one', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $session = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();
    $otherSession = GrocerySession::factory()->for($recipe)->for($user)->shopping()->create();
    $foreignItem = GrocerySessionItem::factory()->for($otherSession)->create();

    $this->actingAs($user)
        ->post("/grocery/{$session->id}/items/{$foreignItem->id}", ['checked' => true])
        ->assertNotFound();
});

test('deleting a session takes its extra items with it', function () {
    $user = groceryUser();
    $recipe = Recipe::factory()->for($user)->create();
    $session = GrocerySession::factory()->for($recipe)->for($user)->create();
    $item = GrocerySessionItem::factory()->for($session)->create();

    $this->actingAs($user)->delete("/grocery/{$session->id}");

    expect(GrocerySessionItem::query()->where('id', $item->id)->exists())->toBeFalse();
});

test('every store aisle has a label and the walking route starts at the produce section', function () {
    foreach (StoreAisle::cases() as $aisle) {
        expect($aisle->label())->not->toBe('');
        expect($aisle->examples())->not->toBe('');
    }

    expect(StoreAisle::GroenteFruit->sortIndex())->toBe(0);
    expect(StoreAisle::Diepvries->sortIndex())
        ->toBeGreaterThan(StoreAisle::ZuivelEieren->sortIndex());
    expect(StoreAisle::Overig->sortIndex())->toBe(count(StoreAisle::cases()) - 1);
});
