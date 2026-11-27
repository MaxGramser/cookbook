<?php

namespace App\Mcp\Tools;

use App\Mcp\RecipeFormat;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Read one recipe in full: servings, time, notes, tags, every ingredient with its amount and unit, and every step. Amounts come back in the units the cookbook stores (g, ml, tbsp, tsp, piece).')]
#[IsReadOnly]
class GetRecipe extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'recipe_id' => ['required', 'integer'],
        ]);

        $recipe = $request->user()->recipes()->find($data['recipe_id']);
        if ($recipe === null) {
            return Response::error("No recipe {$data['recipe_id']} in this cookbook.");
        }

        return Response::structured(RecipeFormat::full($recipe));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'recipe_id' => $schema->integer()->description('The id from search-recipes.')->required(),
        ];
    }
}
