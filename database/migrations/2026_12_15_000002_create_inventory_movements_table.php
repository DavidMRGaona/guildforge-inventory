<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The history of each item, written by the module's services in the same transaction as the
 * change and never edited or deleted from the panel: only deleting an item made by mistake takes
 * its movements with it. Every column of the design is here already, those of retirements,
 * relocations and count adjustments included.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->string('type', 30);
            $table->integer('quantity_delta')->nullable();
            $table->string('retirement_reason', 20)->nullable();
            $table->foreignUuid('from_location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $table->foreignUuid('to_location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $table->json('changes')->nullable();
            $table->date('occurred_on');
            $table->string('note', 1000)->nullable();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['item_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
