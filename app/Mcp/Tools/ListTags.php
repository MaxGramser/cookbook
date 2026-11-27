<?php

namespace App\Mcp\Tools;

use App\Models\Tag;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the tags a recipe can get, by group: meal_type, cuisine and attribute (e.g. vegan, oven). Use their slugs in create-recipe, update-recipe and search-recipes.')]
#[IsReadOnly]
class ListTags extends Tool
{
    public function handle(Request $request): ResponseFactory
    {
        $groups = Tag::query()
            ->availableTo($request->user())
            ->orderBy('group')
            ->orderBy('sort')
            ->orderBy('name')
            ->get(['group', 'slug', 'name'])
            ->groupBy('group')
            ->map(fn ($tags) => $tags->map(fn (Tag $tag): array => ['slug' => $tag->slug, 'name' => $tag->name])->values()->all());

        return Response::structured(['groups' => $groups->all()]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
