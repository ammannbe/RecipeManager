<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Servings quality: what the servings count (portions or whole batch units such as a tray),
 * portions per batch unit, half portions (decimal(3,0) → decimal(5,1), default 4 kept) and a
 * log of reviewed changes applied by recipes:apply-servings (revertible).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->decimal('servings', 5, 1)->nullable()->default(4)->change();
            $table->string('servings_kind', 10)->default('portions')->after('serving_type');
            $table->decimal('portions_per_batch', 5, 1)->nullable()->after('servings_kind');
        });

        Schema::create('recipe_servings_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->uuid('batch')->index();
            $table->json('before');
            $table->json('after');
            $table->string('reason')->nullable();
            $table->string('source')->nullable();
            $table->timestamp('applied_at');
            $table->timestamp('reverted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_servings_changes');

        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn(['servings_kind', 'portions_per_batch']);
            $table->decimal('servings', 3, 0)->nullable()->default(4)->change();
        });
    }
};
