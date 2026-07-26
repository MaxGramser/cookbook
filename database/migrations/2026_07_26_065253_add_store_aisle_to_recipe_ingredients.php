<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cache the supermarket department the LLM assigned to an ingredient. The
     * aisle is a property of the ingredient itself rather than of a single
     * shopping trip, so classifying it once serves every future session.
     */
    public function up(): void
    {
        Schema::table('recipe_ingredients', function (Blueprint $table) {
            $table->string('store_aisle')->nullable()->after('raw_text');
        });
    }

    public function down(): void
    {
        Schema::table('recipe_ingredients', function (Blueprint $table) {
            $table->dropColumn('store_aisle');
        });
    }
};
