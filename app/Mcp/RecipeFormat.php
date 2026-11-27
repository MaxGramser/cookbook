<?php

namespace App\Mcp;

use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\RecipeStep;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The one shape a recipe has on the MCP server: the input schema and rules the
 * create and update tools share, the tag lookup by slug or name, and the array
 * a recipe is read back as.
 */
final class RecipeFormat
{
    /**
     * @return array<string, mixed>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->max(255)->description('The recipe title.')->required(),
            'servings' => $schema->integer()->min(1)->max(99)->description('How many people the recipe serves.')->required(),
            'cook_time_minutes' => $schema->integer()->min(0)->max(1440)->description('Total time from start to table, in minutes.'),
            'notes' => $schema->string()->description('Free text shown under the recipe: tips, variations, storage.'),
            'source_url' => $schema->string()->description('Where the recipe came from, if anywhere.'),
            'ingredients' => $schema->array()->min(1)->items($schema->object([
                'section' => $schema->string()->max(120)->description('Optional group, e.g. "Deeg" or "Vulling".'),
                'quantity' => $schema->string()->max(64)->description('Amount only, e.g. "250", "1/2", "1-2". Empty for "to taste".'),
                'unit' => $schema->string()->max(32)->description('Unit only, e.g. "g", "ml", "el", "tl". Empty for pieces.'),
                'name' => $schema->string()->max(255)->description('The ingredient, without amount or unit.')->required(),
            ]))->description('Ingredients in the order they are used.')->required(),
            'steps' => $schema->array()->min(1)->items($schema->object([
                'section' => $schema->string()->max(120)->description('Optional group, matching the ingredient sections.'),
                'body' => $schema->string()->description('One step of the method.')->required(),
                'timer_minutes' => $schema->integer()->min(1)->max(240)->description('Minutes to wait in this step (rise, steam, bake), offered as a timer while cooking.'),
            ]))->description('The method, one action per step.')->required(),
            'tags' => $schema->array()->items($schema->string())->max(30)
                ->description('Tag slugs or names from list-tags. Unknown tags are skipped and reported.'),
        ];
    }

    /**
     * @return array<string, array<int, string>|string>
     */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'servings' => ['required', 'integer', 'min:1', 'max:99'],
            'cook_time_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'notes' => ['nullable', 'string'],
            'source_url' => ['nullable', 'url', 'max:1000'],

            'ingredients' => ['required', 'array', 'min:1'],
            'ingredients.*.section' => ['nullable', 'string', 'max:120'],
            'ingredients.*.quantity' => ['nullable', 'string', 'max:64'],
            'ingredients.*.unit' => ['nullable', 'string', 'max:32'],
            'ingredients.*.name' => ['required', 'string', 'max:255'],

            'steps' => ['required', 'array', 'min:1'],
            'steps.*.section' => ['nullable', 'string', 'max:120'],
            'steps.*.body' => ['required', 'string'],
            'steps.*.timer_minutes' => ['nullable', 'integer', 'min:1', 'max:240'],

            'tags' => ['nullable', 'array', 'max:30'],
            'tags.*' => ['string', 'max:80'],
        ];
    }

    /**
     * A model may send a quantity as a number; the rules want the text the
     * app's unit parser reads.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function normalizeArguments(array $arguments): array
    {
        if (isset($arguments['ingredients']) && is_array($arguments['ingredients'])) {
            $arguments['ingredients'] = array_map(function (mixed $row): mixed {
                if (is_array($row) && isset($row['quantity']) && (is_int($row['quantity']) || is_float($row['quantity']))) {
                    $row['quantity'] = (string) $row['quantity'];
                }

                return $row;
            }, $arguments['ingredients']);
        }

        return $arguments;
    }

    /**
     * @param  array<int, array<string, mixed>>  $ingredients
     * @return array<int, array{section: ?string, quantity_text: ?string, unit_text: ?string, name: string}>
     */
    public static function ingredientRows(array $ingredients): array
    {
        return array_map(fn (array $row): array => [
            'section' => $row['section'] ?? null,
            'quantity_text' => $row['quantity'] ?? null,
            'unit_text' => $row['unit'] ?? null,
            'name' => $row['name'],
        ], array_values($ingredients));
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     * @return array<int, array{section: ?string, body: string, timer_minutes: ?int}>
     */
    public static function stepRows(array $steps): array
    {
        return array_map(fn (array $row): array => [
            'section' => $row['section'] ?? null,
            'body' => $row['body'],
            'timer_minutes' => $row['timer_minutes'] ?? null,
        ], array_values($steps));
    }

    /**
     * Find the tags a user may use (system tags and their own) by slug or name.
     *
     * @param  array<int, string>  $wanted
     * @return array{ids: list<int>, unknown: list<string>}
     */
    public static function resolveTags(User $user, array $wanted): array
    {
        $available = Tag::query()->availableTo($user)->get(['id', 'slug', 'name']);

        $ids = [];
        $unknown = [];
        foreach ($wanted as $word) {
            $needle = Str::slug($word);
            $tag = $available->first(fn (Tag $tag): bool => $tag->slug === $needle || Str::slug($tag->name) === $needle);
            if ($tag === null) {
                $unknown[] = $word;

                continue;
            }
            $ids[] = (int) $tag->id;
        }

        return ['ids' => array_values(array_unique($ids)), 'unknown' => $unknown];
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(Recipe $recipe): array
    {
        return [
            'id' => $recipe->id,
            'title' => $recipe->title,
            'servings' => $recipe->servings,
            'cook_time_minutes' => $recipe->cook_time_minutes,
            'starred' => $recipe->starred_at !== null,
            'cooked_count' => (int) $recipe->cooked_count,
            'tags' => self::tagSlugs($recipe->tags),
            'url' => route('recipes.show', $recipe),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function full(Recipe $recipe): array
    {
        $recipe->loadMissing(['ingredients', 'steps', 'tags']);

        return [
            'id' => $recipe->id,
            'title' => $recipe->title,
            'servings' => $recipe->servings,
            'cook_time_minutes' => $recipe->cook_time_minutes,
            'notes' => $recipe->notes,
            'source_url' => $recipe->source_url,
            'starred' => $recipe->starred_at !== null,
            'cooked_count' => (int) $recipe->cooked_count,
            'tags' => self::tagSlugs($recipe->tags),
            'ingredients' => $recipe->ingredients->map(fn (RecipeIngredient $ingredient): array => [
                'section' => $ingredient->section,
                'quantity' => $ingredient->quantity === null ? null : self::formatQuantity($ingredient->quantity),
                'unit' => $ingredient->unit,
                'name' => $ingredient->name,
            ])->values()->all(),
            'steps' => $recipe->steps->map(fn (RecipeStep $step): array => [
                'section' => $step->section,
                'body' => $step->body,
                'timer_minutes' => $step->timer_minutes,
            ])->values()->all(),
            'url' => route('recipes.show', $recipe),
        ];
    }

    /**
     * @param  Collection<int, Tag>  $tags
     * @return list<string>
     */
    private static function tagSlugs(Collection $tags): array
    {
        return $tags->pluck('slug')->values()->all();
    }

    private static function formatQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.');
    }
}
