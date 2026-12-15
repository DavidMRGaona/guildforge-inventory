<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The barcode printed on an item, kept as Barcode normalises it (13 or 8 digits). Not unique:
 * each purchase is its own item, so several may carry the same code; indexed, since reading a
 * code looks for an item that already has it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->string('barcode', 13)->nullable()->after('description');
            $table->index('barcode');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->dropIndex(['barcode']);
            $table->dropColumn('barcode');
        });
    }
};
