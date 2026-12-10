<?php

use App\Http\Controllers\CookSessionController;
use App\Http\Controllers\DeveloperLoginController;
use App\Http\Controllers\GrocerySessionController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\PublicRecipeController;
use App\Http\Controllers\PublicShortlistController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\RecipeImportController;
use App\Http\Controllers\ShortlistController;
use App\Http\Controllers\TagController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::post('dev/login', DeveloperLoginController::class)->name('dev.login');

Route::get('share/{token}', [PublicShortlistController::class, 'show'])->name('share.shortlist.show');
Route::get('share/{token}/recipes/{recipe}', [PublicShortlistController::class, 'showRecipe'])->name('share.shortlist.recipe');
Route::post('share/{token}/recipes/{recipe}/copy', [PublicShortlistController::class, 'copyRecipe'])->name('share.shortlist.recipe.copy');

Route::get('share/recipe/{token}', [PublicRecipeController::class, 'show'])->name('share.recipe.show');
Route::post('share/recipe/{token}/copy', [PublicRecipeController::class, 'copy'])->name('share.recipe.copy');

Route::get('share/recipe/claim/pending', [PublicRecipeController::class, 'claim'])
    ->middleware('auth')
    ->name('share.recipe.claim');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [RecipeController::class, 'index'])->name('dashboard');

    Route::resource('recipes', RecipeController::class);
    Route::post('recipes/{recipe}/star', [RecipeController::class, 'toggleStar'])->name('recipes.star');
    Route::post('recipes/{recipe}/share', [RecipeController::class, 'share'])->name('recipes.share');
    Route::delete('recipes/{recipe}/share', [RecipeController::class, 'unshare'])->name('recipes.unshare');
    Route::post('recipes/import', [RecipeImportController::class, 'store'])
        ->middleware('throttle:recipe-import')
        ->name('recipes.import');
    Route::post('recipes/import/text', [RecipeImportController::class, 'storeFromText'])
        ->middleware('throttle:recipe-import')
        ->name('recipes.import.text');

    Route::post('recipes/{recipe}/cook', [CookSessionController::class, 'store'])->name('cook.start');
    Route::get('cook/{session}', [CookSessionController::class, 'show'])->name('cook.show');
    Route::patch('cook/{session}', [CookSessionController::class, 'update'])->name('cook.update');
    Route::post('cook/{session}/complete', [CookSessionController::class, 'complete'])->name('cook.complete');
    Route::post('cook/{session}/pause', [CookSessionController::class, 'pause'])->name('cook.pause');
    Route::post('cook/{session}/resume', [CookSessionController::class, 'resume'])->name('cook.resume');
    Route::delete('cook/{session}', [CookSessionController::class, 'destroy'])->name('cook.destroy');
    Route::post('cook/{session}/ingredients/{ingredient}', [CookSessionController::class, 'toggleIngredient'])->name('cook.ingredient.toggle');
    Route::post('cook/{session}/steps/{step}', [CookSessionController::class, 'toggleStep'])->name('cook.step.toggle');

    Route::post('recipes/{recipe}/grocery', [GrocerySessionController::class, 'store'])->name('grocery.start');
    Route::get('grocery/{session}', [GrocerySessionController::class, 'show'])->name('grocery.show');
    Route::post('grocery/{session}/phase', [GrocerySessionController::class, 'phase'])->name('grocery.phase');
    Route::post('grocery/{session}/complete', [GrocerySessionController::class, 'complete'])->name('grocery.complete');
    Route::delete('grocery/{session}', [GrocerySessionController::class, 'destroy'])->name('grocery.destroy');
    Route::post('grocery/{session}/ingredients/{ingredient}', [GrocerySessionController::class, 'toggleIngredient'])->name('grocery.ingredient.toggle');
    Route::post('grocery/{session}/sort', [GrocerySessionController::class, 'sort'])->name('grocery.sort');
    Route::post('grocery/{session}/items', [GrocerySessionController::class, 'storeItem'])->name('grocery.item.store');
    Route::post('grocery/{session}/items/{item}', [GrocerySessionController::class, 'toggleItem'])->name('grocery.item.toggle');
    Route::delete('grocery/{session}/items/{item}', [GrocerySessionController::class, 'destroyItem'])->name('grocery.item.destroy');

    Route::post('shortlists', [ShortlistController::class, 'store'])->name('shortlists.store');
    Route::get('shortlists/{shortlist}', [ShortlistController::class, 'show'])->name('shortlists.show');
    Route::patch('shortlists/{shortlist}', [ShortlistController::class, 'update'])->name('shortlists.update');
    Route::delete('shortlists/{shortlist}', [ShortlistController::class, 'destroy'])->name('shortlists.destroy');
    Route::post('shortlists/{shortlist}/recipes', [ShortlistController::class, 'attach'])->name('shortlists.attach');
    Route::delete('shortlists/{shortlist}/recipes/{recipe}', [ShortlistController::class, 'detach'])->name('shortlists.detach');
    Route::post('shortlists/{shortlist}/reorder', [ShortlistController::class, 'reorder'])->name('shortlists.reorder');
    Route::patch('shortlists/{shortlist}/recipes/{recipe}', [ShortlistController::class, 'updateRecipe'])->name('shortlists.recipe.update');

    Route::post('shortlists/{shortlist}/grocery', [GrocerySessionController::class, 'storeForShortlist'])->name('grocery.shortlist.start');

    Route::post('shortlists/{shortlist}/share', [ShortlistController::class, 'share'])->name('shortlists.share');
    Route::delete('shortlists/{shortlist}/share', [ShortlistController::class, 'unshare'])->name('shortlists.unshare');

    Route::get('history', [HistoryController::class, 'index'])->name('history.index');

    Route::get('tags', [TagController::class, 'index'])->name('tags.index');
    Route::post('tags', [TagController::class, 'store'])->name('tags.store');
});

require __DIR__.'/settings.php';
