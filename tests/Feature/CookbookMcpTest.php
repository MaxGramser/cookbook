<?php

use App\Mcp\Servers\CookbookServer;
use App\Mcp\Tools\CreateRecipe;
use App\Mcp\Tools\GetRecipe;
use App\Mcp\Tools\ListTags;
use App\Mcp\Tools\SearchRecipes;
use App\Mcp\Tools\UpdateRecipe;
use App\Models\Recipe;
use App\Models\Tag;
use App\Models\User;

function bapaoArguments(array $overrides = []): array
{
    return [
        'title' => 'Vegan bapao',
        'servings' => 8,
        'cook_time_minutes' => 150,
        'notes' => 'Bewaar de bapao in de vriezer.',
        'ingredients' => [
            ['section' => 'Deeg', 'quantity' => '500', 'unit' => 'g', 'name' => 'bloem'],
            ['section' => 'Deeg', 'quantity' => 7, 'unit' => 'g', 'name' => 'gedroogde gist'],
            ['section' => 'Deeg', 'quantity' => '250', 'unit' => 'ml', 'name' => 'lauw water'],
            ['section' => 'Vulling', 'quantity' => '2', 'unit' => 'el', 'name' => 'hoisinsaus'],
            ['section' => 'Vulling', 'quantity' => '1/2', 'unit' => 'tl', 'name' => 'vijfkruidenpoeder'],
            ['section' => 'Vulling', 'quantity' => '2', 'name' => 'lente-uitjes'],
        ],
        'steps' => [
            ['section' => 'Deeg', 'body' => 'Kneed bloem, gist en water tot een soepel deeg.'],
            ['section' => 'Deeg', 'body' => 'Laat het deeg rijzen tot het dubbel zo groot is.', 'timer_minutes' => 60],
            ['section' => 'Vulling', 'body' => 'Meng de vulling.'],
            ['body' => 'Stoom de bapao 15 minuten.'],
        ],
        'tags' => ['vegan', 'Hoofdgerecht', 'bestaat-niet'],
        ...$overrides,
    ];
}

beforeEach(function () {
    $this->user = User::factory()->create();
    Tag::factory()->system()->group(Tag::GROUP_ATTRIBUTE)->create(['slug' => 'vegan', 'name' => 'Vegan']);
    Tag::factory()->system()->group(Tag::GROUP_MEAL_TYPE)->create(['slug' => 'main', 'name' => 'Hoofdgerecht']);
});

test('create-recipe saves a recipe with sections, normalized units, timers and tags', function () {
    $response = CookbookServer::actingAs($this->user)->tool(CreateRecipe::class, bapaoArguments());

    $response->assertOk()->assertSee(['Vegan bapao', 'bestaat-niet']);

    $recipe = Recipe::query()->with(['ingredients', 'steps', 'tags'])->sole();
    expect($recipe->user_id)->toBe($this->user->id)
        ->and($recipe->servings)->toBe(8)
        ->and($recipe->cook_time_minutes)->toBe(150)
        ->and($recipe->notes)->toBe('Bewaar de bapao in de vriezer.')
        ->and($recipe->ingredients)->toHaveCount(6)
        ->and($recipe->ingredients[0]->section)->toBe('Deeg')
        ->and($recipe->ingredients[0]->quantity)->toBe(500.0)
        ->and($recipe->ingredients[0]->unit)->toBe('g')
        ->and($recipe->ingredients[1]->quantity)->toBe(7.0)
        ->and($recipe->ingredients[3]->unit)->toBe('tbsp')
        ->and($recipe->ingredients[4]->quantity)->toBe(0.5)
        ->and($recipe->ingredients[4]->unit)->toBe('tsp')
        ->and($recipe->ingredients[5]->unit)->toBe('piece')
        ->and($recipe->steps)->toHaveCount(4)
        ->and($recipe->steps[1]->timer_minutes)->toBe(60)
        ->and($recipe->steps[3]->timer_minutes)->toBe(15)
        ->and($recipe->steps[3]->section)->toBeNull()
        ->and($recipe->tags->pluck('slug')->sort()->values()->all())->toBe(['main', 'vegan']);
});

test('get-recipe reads a saved recipe back in full', function () {
    CookbookServer::actingAs($this->user)->tool(CreateRecipe::class, bapaoArguments())->assertOk();
    $recipe = Recipe::query()->sole();

    CookbookServer::actingAs($this->user)
        ->tool(GetRecipe::class, ['recipe_id' => $recipe->id])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('id', $recipe->id)
            ->where('title', 'Vegan bapao')
            ->where('servings', 8)
            ->where('ingredients.0', ['section' => 'Deeg', 'quantity' => '500', 'unit' => 'g', 'name' => 'bloem'])
            ->where('ingredients.4.quantity', '0.5')
            ->where('steps.1.timer_minutes', 60)
            ->has('tags', 2)
            ->etc());
});

test('the tools only see the recipes of the signed in user', function () {
    $other = User::factory()->create();
    $theirs = Recipe::factory()->for($other)->create(['title' => 'Bapao van iemand anders']);
    Recipe::factory()->for($this->user)->create(['title' => 'Mijn bapao']);

    CookbookServer::actingAs($this->user)
        ->tool(SearchRecipes::class, ['query' => 'bapao'])
        ->assertOk()
        ->assertSee('Mijn bapao')
        ->assertDontSee('Bapao van iemand anders');

    CookbookServer::actingAs($this->user)
        ->tool(GetRecipe::class, ['recipe_id' => $theirs->id])
        ->assertHasErrors(["No recipe {$theirs->id} in this cookbook."]);

    CookbookServer::actingAs($this->user)
        ->tool(UpdateRecipe::class, ['recipe_id' => $theirs->id, ...bapaoArguments()])
        ->assertHasErrors();

    expect($theirs->refresh()->title)->toBe('Bapao van iemand anders');
});

test('search-recipes matches ingredient names and filters by tag', function () {
    CookbookServer::actingAs($this->user)->tool(CreateRecipe::class, bapaoArguments())->assertOk();
    CookbookServer::actingAs($this->user)->tool(CreateRecipe::class, bapaoArguments([
        'title' => 'Hoisin noedels',
        'tags' => [],
    ]))->assertOk();

    CookbookServer::actingAs($this->user)
        ->tool(SearchRecipes::class, ['query' => 'hoisinsaus'])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json->where('total', 2)->etc());

    CookbookServer::actingAs($this->user)
        ->tool(SearchRecipes::class, ['tags' => ['vegan']])
        ->assertOk()
        ->assertSee('Vegan bapao')
        ->assertDontSee('Hoisin noedels');
});

test('update-recipe replaces the lists and keeps notes and tags that are left out', function () {
    CookbookServer::actingAs($this->user)->tool(CreateRecipe::class, bapaoArguments())->assertOk();
    $recipe = Recipe::query()->sole();

    $arguments = bapaoArguments([
        'recipe_id' => $recipe->id,
        'title' => 'Vegan bapao met shiitake',
        'ingredients' => [['quantity' => '150', 'unit' => 'g', 'name' => 'shiitake']],
        'steps' => [['body' => 'Stoom de bapao.']],
    ]);
    unset($arguments['notes'], $arguments['tags']);

    CookbookServer::actingAs($this->user)->tool(UpdateRecipe::class, $arguments)->assertOk();

    $recipe->refresh()->load(['ingredients', 'steps', 'tags']);
    expect($recipe->title)->toBe('Vegan bapao met shiitake')
        ->and($recipe->notes)->toBe('Bewaar de bapao in de vriezer.')
        ->and($recipe->ingredients->pluck('name')->all())->toBe(['shiitake'])
        ->and($recipe->steps)->toHaveCount(1)
        ->and($recipe->tags)->toHaveCount(2);
});

test('create-recipe refuses a recipe without steps', function () {
    CookbookServer::actingAs($this->user)
        ->tool(CreateRecipe::class, bapaoArguments(['steps' => []]))
        ->assertHasErrors();

    expect(Recipe::query()->count())->toBe(0);
});

test('list-tags shows system tags and the user\'s own, not someone else\'s', function () {
    Tag::factory()->group(Tag::GROUP_CUISINE)->for($this->user)->create(['slug' => 'oma', 'name' => 'Oma']);
    Tag::factory()->group(Tag::GROUP_CUISINE)->for(User::factory())->create(['slug' => 'buren', 'name' => 'Buren']);

    CookbookServer::actingAs($this->user)
        ->tool(ListTags::class)
        ->assertOk()
        ->assertSee(['vegan', 'main', 'oma'])
        ->assertDontSee('buren');
});

test('the MCP route needs a token with the mcp ability', function () {
    $initialize = [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-06-18',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'test', 'version' => '1'],
        ],
    ];

    $this->postJson('/mcp/cookbook', $initialize)->assertUnauthorized();

    $other = $this->user->createToken('other', ['something-else'])->plainTextToken;
    $this->withToken($other)->postJson('/mcp/cookbook', $initialize)->assertForbidden();

    $this->artisan('cookbook:mcp-token', ['user' => $this->user->email])->assertSuccessful();
    expect($this->user->tokens()->where('name', 'Claude')->sole()->abilities)->toBe(['mcp']);

    $token = $this->user->createToken('Claude', ['mcp'])->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->postJson('/mcp/cookbook', $initialize)
        ->assertOk()
        ->assertJsonPath('result.serverInfo.name', 'Cookbook');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->postJson('/mcp/cookbook', [
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => ['name' => 'create-recipe', 'arguments' => bapaoArguments()],
    ])->assertOk()->assertJsonPath('result.isError', false);

    expect($this->user->recipes()->sole()->title)->toBe('Vegan bapao');

    $this->artisan('cookbook:mcp-token', ['user' => $this->user->email, '--revoke' => true])->assertSuccessful();
    expect($this->user->tokens()->where('name', 'Claude')->count())->toBe(0);
});
