<?php

use App\Mcp\Servers\CookbookServer;
use Laravel\Mcp\Facades\Mcp;

/*
 * The cookbook for Claude and other MCP clients. A client signs in with a
 * personal access token (php artisan cookbook:mcp-token <email>) sent as
 * "Authorization: Bearer <token>", and only sees that user's recipes.
 */
Mcp::web('/mcp/cookbook', CookbookServer::class)
    ->middleware(['auth:sanctum', 'abilities:mcp', 'throttle:120,1']);
