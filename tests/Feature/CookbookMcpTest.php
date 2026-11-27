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
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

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
    $keys = sys_get_temp_dir().'/cookbook-passport-test-keys';
    if (! is_dir($keys)) {
        mkdir($keys);
    }
    Passport::loadKeysFrom($keys);
    if (! file_exists($keys.'/oauth-private.key')) {
        $this->artisan('passport:keys', ['--force' => true])->assertSuccessful();
    }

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

function mcpInitialize(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-06-18',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'test', 'version' => '1'],
        ],
    ];
}

test('without a token the MCP route answers 401 and points to its OAuth metadata', function () {
    $this->postJson('/mcp/cookbook', mcpInitialize())
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp/cookbook').'"');

    $this->getJson('/.well-known/oauth-protected-resource/mcp/cookbook')
        ->assertOk()
        ->assertJsonPath('resource', url('/mcp/cookbook'))
        ->assertJsonPath('scopes_supported', ['mcp:use']);

    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
        ->assertJsonPath('token_endpoint', url('/oauth/token'))
        ->assertJsonPath('registration_endpoint', url('/oauth/register'));
});

test('only Claude and local clients may register', function () {
    $this->postJson('/oauth/register', [
        'client_name' => 'Claude',
        'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
    ])->assertCreated()->assertJsonStructure(['client_id']);

    $this->postJson('/oauth/register', [
        'client_name' => 'Claude Code',
        'redirect_uris' => ['http://localhost:51234/callback'],
    ])->assertCreated();

    $this->postJson('/oauth/register', [
        'client_name' => 'Somebody',
        'redirect_uris' => ['https://evil.example/callback'],
    ])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
});

test('Claude connects through OAuth and then uses the tools as the user who approved it', function () {
    $redirect = 'https://claude.ai/api/mcp/auth_callback';
    $clientId = $this->postJson('/oauth/register', [
        'client_name' => 'Claude',
        'redirect_uris' => [$redirect],
    ])->assertCreated()->json('client_id');

    $verifier = Str::random(64);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $query = http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirect,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'state' => 'abc',
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
    ]);

    $this->get('/oauth/authorize?'.$query)->assertRedirect(route('login'));

    $page = $this->actingAs($this->user)->get('/oauth/authorize?'.$query)
        ->assertOk()
        ->assertSee('Claude toegang geven')
        ->assertSee($this->user->email);
    preg_match('/name="auth_token" value="([^"]+)"/', $page->getContent(), $match);

    $approved = $this->post('/oauth/authorize', [
        'state' => 'abc',
        'client_id' => $clientId,
        'auth_token' => $match[1],
    ])->assertRedirect();
    parse_str(parse_url($approved->headers->get('Location'), PHP_URL_QUERY), $callback);
    expect($callback['state'])->toBe('abc');

    $token = $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'redirect_uri' => $redirect,
        'code_verifier' => $verifier,
        'code' => $callback['code'],
    ])->assertOk()->json('access_token');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->postJson('/mcp/cookbook', mcpInitialize())
        ->assertOk()
        ->assertJsonPath('result.serverInfo.name', 'Cookbook');

    $this->withToken($token)->postJson('/mcp/cookbook', [
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => ['name' => 'create-recipe', 'arguments' => bapaoArguments()],
    ])->assertOk()->assertJsonPath('result.isError', false);

    expect($this->user->recipes()->sole()->title)->toBe('Vegan bapao');
});

test('a token without the mcp:use scope is refused', function () {
    Passport::actingAs($this->user, [], 'api');

    $this->postJson('/mcp/cookbook', mcpInitialize())->assertForbidden();
});
