<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Marks recipes whose serving type is a fixed batch unit (Blech, Springform, Laib …) as batch.
 * Idempotent; updated_at stays untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('recipes:flag-batch-servings');
    }

    public function down(): void
    {
        // The kind stays; the column migration drops it.
    }
};
