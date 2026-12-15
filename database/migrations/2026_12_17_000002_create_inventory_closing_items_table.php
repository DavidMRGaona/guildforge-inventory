<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The copy a closing keeps of each item, as it was on the closing day: names of category and
 * location as text, never links, so it reads the same whatever happens to the items, the
 * catalogues or the accounts afterwards. It goes only with its closing (reopening one). The item
 * it came from is kept only to link to it while it exists: the module never deletes an item a
 * closing copied, the foreign key only leaves the link empty if anything else does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_closing_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('closing_id')->constrained('inventory_closings')->cascadeOnDelete();
            $table->foreignUuid('item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('category_name', 80);
            $table->string('location_name', 80);
            $table->unsignedInteger('quantity');
            $table->string('condition', 20);
            $table->string('acquisition_type', 20);
            $table->date('acquired_on')->nullable();
            $table->decimal('unit_value', 12, 2)->nullable();
            $table->unsignedBigInteger('total_value_cents')->nullable();
            $table->string('voucher_reference', 100)->nullable();
            $table->decimal('book_value', 12, 2)->nullable();
            $table->string('encumbrances', 500)->nullable();

            $table->index(['closing_id', 'category_name', 'name']);
            $table->index('item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_closing_items');
    }
};
