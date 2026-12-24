<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('sku')->nullable();
            $t->decimal('price', 16, 2)->default(0);
            $t->integer('stock')->nullable();
            $t->unsignedInteger('weight')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
            $t->index(['workspace_id', 'sku']);
        });

        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('city')->nullable();
            $t->text('address')->nullable();
            $t->string('phone', 32)->nullable();
            $t->string('origin_id')->nullable();
            $t->boolean('is_main')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('stock_levels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            // 0 berarti produk tanpa variasi, supaya indeks uniknya bekerja di semua basis data.
            $t->unsignedBigInteger('variant_id')->default(0);
            $t->integer('qty')->default(0);
            $t->timestamps();
            $t->unique(['warehouse_id', 'product_id', 'variant_id']);
        });

        Schema::create('stock_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->nullable()->index();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable();
            $t->foreignId('order_id')->nullable()->index();
            $t->foreignId('user_id')->nullable();
            $t->integer('qty');
            $t->string('reason', 20);
            $t->string('note')->nullable();
            $t->timestamps();
        });

        Schema::create('product_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->index();
            $t->foreignId('variant_id')->nullable()->index();
            $t->string('item_id', 80);
            $t->string('model_id', 80)->default('');
            $t->string('sku')->nullable();
            $t->string('name');
            $t->decimal('price', 16, 2)->default(0);
            $t->integer('remote_stock')->nullable();
            $t->json('meta')->nullable();
            $t->timestamp('pushed_at')->nullable();
            $t->string('error')->nullable();
            $t->timestamps();
            $t->unique(['channel_id', 'item_id', 'model_id']);
        });

        Schema::table('order_items', fn (Blueprint $t) => $t->foreignId('variant_id')->nullable()->index());
        Schema::table('quote_items', fn (Blueprint $t) => $t->foreignId('variant_id')->nullable());
        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('warehouse_id')->nullable();
            $t->foreignId('channel_id')->nullable()->index();
            $t->string('external_id', 80)->nullable();
            $t->string('external_status', 40)->nullable();
            $t->timestamp('label_printed_at')->nullable();
            $t->unique(['channel_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropUnique(['channel_id', 'external_id']);
            $t->dropIndex(['channel_id']);
        });
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['warehouse_id', 'channel_id', 'external_id', 'external_status', 'label_printed_at']));
        Schema::table('quote_items', fn (Blueprint $t) => $t->dropColumn('variant_id'));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropIndex(['variant_id']));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('variant_id'));
        foreach (['product_links', 'stock_moves', 'stock_levels', 'warehouses', 'product_variants'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
