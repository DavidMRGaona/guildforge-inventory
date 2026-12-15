<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A relocation keeps the names of both locations as they were, so the history reads the same
 * after a location is renamed or deleted; the ids stay only to link to what still exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            // As long as a location's name (CatalogueName::MAX_LENGTH)
            $table->string('from_location_name', 80)->nullable();
            $table->string('to_location_name', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropColumn(['from_location_name', 'to_location_name']);
        });
    }
};
