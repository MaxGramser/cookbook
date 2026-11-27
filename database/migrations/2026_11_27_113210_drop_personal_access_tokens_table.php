<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The MCP server first signed in with Sanctum tokens; it now uses OAuth
 * (Passport), so the Sanctum table goes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }

    public function down(): void
    {
        //
    }
};
