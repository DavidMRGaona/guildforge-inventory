<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The closings of the inventory, as the general assembly approves them. Totals are worked out
 * once, when it is closed; the value is kept in whole cents, since it sums many items and may
 * outgrow what an item's `decimal(12,2)` holds. The units are a bigint too: each item holds up
 * to 100 000, so some 21 500 items already pass what an integer holds. The counts of items stay
 * integers: they count rows, which a closing copies at once. `unapproved` is true while the
 * closing waits for approval and null after: its unique index keeps one such closing at most, in
 * both databases, whatever writes to the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_closings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('label', 100)->unique();
            $table->date('closed_on');
            $table->string('status', 20);
            $table->boolean('unapproved')->nullable()->unique();
            $table->date('approved_on')->nullable();
            $table->string('approval_reference', 200)->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('items_count');
            $table->unsignedBigInteger('units_count');
            $table->unsignedBigInteger('total_value_cents');
            $table->unsignedInteger('unvalued_count');
            $table->timestamps();

            $table->index(['status', 'closed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_closings');
    }
};
