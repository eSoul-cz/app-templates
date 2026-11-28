<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config()->string('lunar.database.table_prefix');

        // A change an assistant proposed to a product, waiting for a person: `changes` holds the old and the new values.
        Schema::create('ai_pending_changes', function (Blueprint $table) use ($prefix): void {
            $table->id();
            $table->foreignId('product_id')->constrained("{$prefix}products")->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->json('changes');
            $table->foreignId('author_id')->constrained("{$prefix}staff");
            $table->foreignId('decided_by_id')->nullable()->constrained("{$prefix}staff");
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_pending_changes');
    }
};
