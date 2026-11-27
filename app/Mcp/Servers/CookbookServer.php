<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\CreateRecipe;
use App\Mcp\Tools\GetRecipe;
use App\Mcp\Tools\ListTags;
use App\Mcp\Tools\SearchRecipes;
use App\Mcp\Tools\UpdateRecipe;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Cookbook')]
#[Version('1.0.0')]
#[Instructions(<<<'TEXT'
    The user's own cookbook. Use it to look up their recipes and to save recipes you invent or adapt together.
    - Search before you create, so a recipe is not saved twice; to change one, read it with get-recipe and send it back whole with update-recipe.
    - Write the recipe in the language the user writes in (usually Dutch), with metric units: g, kg, ml, l, el (tablespoon), tl (teaspoon), or no unit for pieces.
    - Keep each ingredient's amount and unit out of its name. Use sections (e.g. "Deeg", "Vulling") when a recipe has parts, the same in ingredients and steps.
    - One action per step; give a step timer_minutes when it waits (rising, steaming, baking).
    - Pick tags from list-tags; tags that do not exist are skipped.
    - Show the user the recipe and ask before you save or change it.
    TEXT)]
class CookbookServer extends Server
{
    protected array $tools = [
        SearchRecipes::class,
        GetRecipe::class,
        ListTags::class,
        CreateRecipe::class,
        UpdateRecipe::class,
    ];

    protected array $resources = [];

    protected array $prompts = [];
}
