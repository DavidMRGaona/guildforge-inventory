<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The association's assets, one row per acquisition. `quantity` is what is in force now (0 =
 * retired), `initial_quantity` what was acquired and never changes. Dates are calendar days;
 * amounts are euros with two decimals, never floats. A category or location in use cannot be
 * deleted: the module's services refuse it first, the foreign keys stop it all the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->foreignUuid('category_id')->constrained('inventory_categories')->restrictOnDelete();
            $table->foreignUuid('location_id')->constrained('inventory_locations')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('initial_quantity');
            $table->string('condition', 20);
            $table->string('acquisition_type', 20);
            $table->date('acquired_on')->nullable();
            $table->decimal('unit_value', 12, 2)->nullable();
            $table->string('voucher_reference', 100)->nullable();
            $table->decimal('book_value', 12, 2)->nullable();
            $table->string('encumbrances', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('image_public_id')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('name');
            $table->index('quantity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
    }
};
