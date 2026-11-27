<?php

use App\Mcp\Servers\CookbookServer;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Middleware\CheckToken;

/*
 * The cookbook for Claude and other MCP clients. A client finds the OAuth
 * endpoints through the metadata routes below, registers itself, and the user
 * approves it while signed in (Passport). Every tool only sees that user's
 * recipes.
 */
Mcp::oauthRoutes();

Mcp::web('/mcp/cookbook', CookbookServer::class)
    ->middleware(['auth:api', CheckToken::using('mcp:use'), 'throttle:120,1']);
