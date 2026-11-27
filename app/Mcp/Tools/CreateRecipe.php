<?php

namespace App\Mcp\Tools;

use App\Actions\Recipes\StoreRecipe;
use App\Mcp\RecipeFormat;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Save a new recipe in the cookbook. Put the amount and unit of each ingredient in quantity and unit, not in its name. Returns the saved recipe as the cookbook stores it, with its id and link.')]
class CreateRecipe extends Tool
{
    public function __construct(private StoreRecipe $store) {}

    public function handle(Request $request): ResponseFactory
    {
        $request->merge(RecipeFormat::normalizeArguments($request->all()));
        $data = $request->validate(RecipeFormat::rules());

        $user = $request->user();
        $tags = RecipeFormat::resolveTags($user, $data['tags'] ?? []);

        $recipe = $this->store->handle(
            $user,
            [
                'title' => $data['title'],
                'source_url' => $data['source_url'] ?? null,
                'servings' => $data['servings'],
                'cook_time_minutes' => $data['cook_time_minutes'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            RecipeFormat::ingredientRows($data['ingredients']),
            RecipeFormat::stepRows($data['steps']),
            $tags['ids'],
        );

        return Response::structured([
            'recipe' => RecipeFormat::full($recipe->refresh()),
            'unknown_tags' => $tags['unknown'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return RecipeFormat::schema($schema);
    }
}
