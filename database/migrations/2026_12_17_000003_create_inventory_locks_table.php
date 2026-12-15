<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rows only to be locked: a closing takes its row for itself, and every write whose date a
 * closing restricts shares it, so they never overlap whatever the inventory holds. The row is
 * created by whoever needs it first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_locks', function (Blueprint $table): void {
            $table->string('name', 50)->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_locks');
    }
};
