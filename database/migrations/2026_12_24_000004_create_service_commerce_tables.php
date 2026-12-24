<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tiket, SLA, basis pengetahuan, survei, produk, pesanan, pembayaran, loyalti, booking. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sla_policies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('priority', 10)->nullable();
            $t->foreignId('channel_id')->nullable();
            $t->unsignedInteger('first_response_minutes')->default(15);
            $t->unsignedInteger('next_response_minutes')->default(30);
            $t->unsignedInteger('resolution_minutes')->default(1440);
            $t->boolean('business_hours_only')->default(true);
            $t->foreignId('escalate_to')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('number');
            $t->string('token', 40)->unique();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('conversation_id')->nullable()->index();
            $t->foreignId('order_id')->nullable();
            $t->foreignId('parent_id')->nullable()->index();
            $t->foreignId('assignee_id')->nullable()->index();
            $t->foreignId('team_id')->nullable()->index();
            $t->string('subject');
            $t->text('description')->nullable();
            $t->string('category')->nullable()->index();
            $t->string('status', 12)->default('open')->index();
            $t->string('priority', 10)->default('normal');
            $t->string('source', 20)->default('manual');
            $t->foreignId('sla_policy_id')->nullable();
            $t->timestamp('first_due_at')->nullable();
            $t->timestamp('first_response_at')->nullable();
            $t->timestamp('resolve_due_at')->nullable();
            $t->boolean('sla_breached')->default(false);
            $t->timestamp('resolved_at')->nullable();
            $t->unsignedInteger('minutes_spent')->default(0);
            $t->json('custom')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'number']);
        });

        Schema::create('ticket_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable();
            $t->boolean('is_internal')->default(false);
            $t->boolean('from_customer')->default(false);
            $t->text('body');
            $t->json('attachments')->nullable();
            $t->timestamps();
        });

        Schema::create('kb_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('description')->nullable();
            $t->string('icon')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('kb_articles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('kb_category_id')->nullable()->index();
            $t->foreignId('user_id')->nullable();
            $t->string('title');
            $t->string('slug');
            $t->string('excerpt', 500)->nullable();
            $t->longText('body');
            $t->string('status', 12)->default('draft');
            $t->boolean('is_internal')->default(false);
            $t->boolean('use_for_ai')->default(true);
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('helpful')->default(0);
            $t->unsignedInteger('unhelpful')->default(0);
            $t->timestamps();
            $t->unique(['workspace_id', 'slug']);
        });

        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('type', 10)->default('csat');
            $t->string('question', 500);
            $t->string('follow_up', 500)->nullable();
            $t->string('trigger', 30)->default('manual');
            $t->unsignedInteger('delay_minutes')->default(0);
            $t->string('google_review_url', 500)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('survey_responses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $t->string('token', 40)->unique();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('conversation_id')->nullable();
            $t->foreignId('ticket_id')->nullable();
            $t->foreignId('order_id')->nullable();
            $t->foreignId('user_id')->nullable()->index();
            $t->unsignedInteger('score')->nullable();
            $t->text('comment')->nullable();
            $t->text('review_note')->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('sku')->nullable();
            $t->string('name');
            $t->string('category')->nullable()->index();
            $t->text('description')->nullable();
            $t->decimal('price', 16, 2)->default(0);
            $t->decimal('compare_price', 16, 2)->nullable();
            $t->decimal('cost', 16, 2)->default(0);
            $t->integer('stock')->nullable();
            $t->unsignedInteger('weight')->default(0);
            $t->string('image_path')->nullable();
            $t->string('retailer_id')->nullable();
            $t->unsignedInteger('reorder_days')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['workspace_id', 'sku']);
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('number');
            $t->string('token', 40)->unique();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('conversation_id')->nullable()->index();
            $t->foreignId('deal_id')->nullable()->index();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('source', 40)->default('manual');
            $t->string('status', 14)->default('new')->index();
            $t->string('payment_status', 12)->default('unpaid')->index();
            $t->decimal('subtotal', 16, 2)->default(0);
            $t->decimal('discount', 16, 2)->default(0);
            $t->decimal('shipping_cost', 16, 2)->default(0);
            $t->decimal('tax', 16, 2)->default(0);
            $t->decimal('total', 16, 2)->default(0);
            $t->string('voucher_code')->nullable();
            $t->unsignedInteger('points_used')->default(0);
            $t->unsignedInteger('points_earned')->default(0);
            $t->string('ship_name')->nullable();
            $t->string('ship_phone', 32)->nullable();
            $t->text('ship_address')->nullable();
            $t->string('ship_city')->nullable();
            $t->string('courier')->nullable();
            $t->string('courier_service')->nullable();
            $t->string('awb')->nullable();
            $t->text('note')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('shipped_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'number']);
        });

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->index();
            $t->string('name');
            $t->decimal('qty', 12, 2)->default(1);
            $t->decimal('price', 16, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->index();
            $t->foreignId('booking_id')->nullable()->index();
            $t->string('provider', 12)->default('manual');
            $t->string('reference', 80)->unique();
            $t->string('external_id')->nullable();
            $t->decimal('amount', 16, 2);
            $t->string('status', 12)->default('pending');
            $t->string('method')->nullable();
            $t->string('url', 500)->nullable();
            $t->string('proof_path')->nullable();
            $t->json('proof_check')->nullable();
            $t->foreignId('verified_by')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->boolean('is_simulated')->default(false);
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('code');
            $t->string('type', 10)->default('percent');
            $t->decimal('value', 16, 2);
            $t->decimal('min_order', 16, 2)->default(0);
            $t->decimal('max_discount', 16, 2)->nullable();
            $t->unsignedInteger('quota')->nullable();
            $t->unsignedInteger('used')->default(0);
            $t->date('starts_at')->nullable();
            $t->date('ends_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['workspace_id', 'code']);
        });

        Schema::create('loyalty_tiers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('color', 9)->default('#a16207');
            $t->decimal('min_spend', 16, 2)->default(0);
            $t->decimal('multiplier', 4, 2)->default(1);
            $t->string('perks')->nullable();
            $t->timestamps();
        });

        Schema::create('loyalty_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->nullable();
            $t->foreignId('reward_id')->nullable();
            $t->integer('points');
            $t->string('description');
            $t->timestamps();
        });

        Schema::create('rewards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('description')->nullable();
            $t->unsignedInteger('points');
            $t->integer('stock')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('description')->nullable();
            $t->unsignedInteger('duration')->default(60);
            $t->unsignedInteger('buffer')->default(0);
            $t->unsignedInteger('capacity')->default(1);
            $t->decimal('price', 16, 2)->default(0);
            $t->decimal('deposit', 16, 2)->default(0);
            $t->json('staff_ids')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('token', 40)->unique();
            $t->foreignId('service_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('conversation_id')->nullable();
            $t->foreignId('user_id')->nullable()->index();
            $t->dateTime('starts_at')->index();
            $t->dateTime('ends_at');
            $t->string('status', 12)->default('confirmed');
            $t->text('note')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['bookings', 'services', 'rewards', 'loyalty_transactions', 'loyalty_tiers', 'vouchers', 'payments', 'order_items', 'orders', 'products', 'survey_responses', 'surveys', 'kb_articles', 'kb_categories', 'ticket_comments', 'tickets', 'sla_policies'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
