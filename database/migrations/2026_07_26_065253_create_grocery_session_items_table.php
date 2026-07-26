<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One-off extras a user throws onto the list while shopping (a dessert, a
     * bottle of wine, kitchen roll). They belong to a single grocery session
     * and are not tied to any recipe, so they vanish with the session.
     */
    public function up(): void
    {
        Schema::create('grocery_session_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grocery_session_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('quantity_text')->nullable();
            $table->string('store_aisle')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('checked_at')->nullable();
            $table->string('checked_in_phase')->nullable();
            $table->timestamps();

            $table->index(['grocery_session_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grocery_session_items');
    }
};
