<?php

namespace App\Mcp\Tools;

use App\Actions\Recipes\UpdateRecipe as UpdateRecipeAction;
use App\Mcp\RecipeFormat;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description('Change a recipe. The title, servings, ingredients and steps you send replace the old ones as a whole, so read the recipe with get-recipe first and send it back complete with your changes. Notes, source_url, cook_time_minutes and tags you leave out stay as they are.')]
#[IsIdempotent]
#[IsDestructive]
class UpdateRecipe extends Tool
{
    public function __construct(private UpdateRecipeAction $update) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $request->merge(RecipeFormat::normalizeArguments($request->all()));
        $data = $request->validate([
            'recipe_id' => ['required', 'integer'],
            ...RecipeFormat::rules(),
        ]);

        $user = $request->user();
        $recipe = $user->recipes()->with('tags')->find($data['recipe_id']);
        if ($recipe === null) {
            return Response::error("No recipe {$data['recipe_id']} in this cookbook.");
        }

        $tags = array_key_exists('tags', $data)
            ? RecipeFormat::resolveTags($user, $data['tags'] ?? [])
            : ['ids' => $recipe->tags->pluck('id')->map(fn ($id): int => (int) $id)->all(), 'unknown' => []];

        $recipe = $this->update->handle(
            $recipe,
            [
                'title' => $data['title'],
                'source_url' => array_key_exists('source_url', $data) ? $data['source_url'] : $recipe->source_url,
                'servings' => $data['servings'],
                'cook_time_minutes' => array_key_exists('cook_time_minutes', $data) ? $data['cook_time_minutes'] : $recipe->cook_time_minutes,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $recipe->notes,
            ],
            RecipeFormat::ingredientRows($data['ingredients']),
            RecipeFormat::stepRows($data['steps']),
            $tags['ids'],
        );

        return Response::structured([
            'recipe' => RecipeFormat::full($recipe->load(['ingredients', 'steps', 'tags'])),
            'unknown_tags' => $tags['unknown'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'recipe_id' => $schema->integer()->description('The id of the recipe to change.')->required(),
            ...RecipeFormat::schema($schema),
        ];
    }
}
