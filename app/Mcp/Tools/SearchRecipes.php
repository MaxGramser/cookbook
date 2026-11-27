<?php

namespace App\Mcp\Tools;

use App\Actions\Recipes\SearchRecipes as SearchRecipesAction;
use App\Mcp\RecipeFormat;
use App\Models\Recipe;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Search the cookbook. Matches the words in titles, notes and ingredient names; filter by tags, starred or total time. Without a query it lists the recipes, starred and most cooked first.')]
#[IsReadOnly]
class SearchRecipes extends Tool
{
    public function __construct(private SearchRecipesAction $search) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'query' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'array', 'max:30'],
            'tags.*' => ['string', 'max:80'],
            'starred' => ['nullable', 'boolean'],
            'time' => ['nullable', 'in:quick,medium,long'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();
        $tags = RecipeFormat::resolveTags($user, $data['tags'] ?? []);

        $page = $this->search->handle($user, [
            'q' => $data['query'] ?? null,
            'starred' => $data['starred'] ?? false,
            'time' => $data['time'] ?? null,
            'tag_ids' => $tags['ids'],
        ], $data['limit'] ?? 20);

        $page->loadMissing('tags');

        return Response::structured([
            'total' => $page->total(),
            'unknown_tags' => $tags['unknown'],
            'recipes' => collect($page->items())->map(fn (Recipe $recipe): array => RecipeFormat::summary($recipe))->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Words to look for, e.g. "bapao" or "tofu".'),
            'tags' => $schema->array()->items($schema->string())->description('Tag slugs or names; a recipe needs one tag of each group given.'),
            'starred' => $schema->boolean()->description('Only starred recipes.'),
            'time' => $schema->string()->enum(['quick', 'medium', 'long'])->description('quick: up to 20 min, medium: 21-45, long: over 45.'),
            'limit' => $schema->integer()->min(1)->max(50)->default(20)->description('How many recipes to return.'),
        ];
    }
}
