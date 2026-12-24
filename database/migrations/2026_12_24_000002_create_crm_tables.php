<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kontak, perusahaan, pipeline, deal, tugas, penawaran, target, kunjungan, formulir. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lifecycle_stages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('color', 9)->default('#0b6b53');
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_customer')->default(false);
            $t->timestamps();
        });

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name')->index();
            $t->string('industry')->nullable();
            $t->string('website')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('city')->nullable();
            $t->text('address')->nullable();
            $t->unsignedInteger('employees')->nullable();
            $t->foreignId('owner_id')->nullable()->index();
            $t->foreignId('parent_id')->nullable()->index();
            $t->json('custom')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('company_id')->nullable()->index();
            $t->foreignId('owner_id')->nullable()->index();
            $t->foreignId('lifecycle_stage_id')->nullable()->index();
            $t->foreignId('loyalty_tier_id')->nullable();
            $t->string('name')->index();
            $t->string('phone', 32)->nullable();
            $t->string('email')->nullable();
            $t->string('job_title')->nullable();
            $t->string('avatar_path')->nullable();
            $t->string('gender', 10)->nullable();
            $t->date('birthday')->nullable();
            $t->string('city')->nullable();
            $t->string('province')->nullable();
            $t->string('postal_code', 10)->nullable();
            $t->text('address')->nullable();
            $t->string('destination_id')->nullable();
            $t->string('source', 60)->nullable()->index();
            $t->string('source_detail')->nullable();
            $t->integer('score')->default(0);
            $t->integer('points')->default(0);
            $t->unsignedInteger('health')->nullable();
            $t->json('custom')->nullable();
            $t->json('referral')->nullable();
            $t->timestamp('opted_out_at')->nullable();
            $t->timestamp('blocked_at')->nullable();
            $t->timestamp('last_contacted_at')->nullable();
            $t->timestamp('last_inbound_at')->nullable();
            $t->unsignedInteger('orders_count')->default(0);
            $t->decimal('orders_total', 16, 2)->default(0);
            $t->timestamp('last_order_at')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'phone']);
            $t->index(['workspace_id', 'email']);
        });

        Schema::create('segments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('description')->nullable();
            $t->string('match', 5)->default('all');
            $t->json('rules');
            $t->timestamps();
        });

        Schema::create('notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable();
            $t->string('notable_type', 40);
            $t->unsignedBigInteger('notable_id');
            $t->text('body');
            $t->boolean('is_pinned')->default(false);
            $t->timestamps();
            $t->index(['notable_type', 'notable_id']);
        });

        Schema::create('attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable();
            $t->string('attachable_type', 40);
            $t->unsignedBigInteger('attachable_id');
            $t->string('name');
            $t->string('path');
            $t->string('mime')->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->timestamps();
            $t->index(['attachable_type', 'attachable_id']);
        });

        Schema::create('timeline', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('deal_id')->nullable()->index();
            $t->foreignId('user_id')->nullable();
            $t->string('type', 40);
            $t->string('title');
            $t->text('body')->nullable();
            $t->string('url')->nullable();
            $t->json('meta')->nullable();
            $t->timestamps();
        });

        Schema::create('pipelines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('stages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('color', 9)->default('#0b6b53');
            $t->unsignedInteger('probability')->default(10);
            $t->unsignedInteger('rot_days')->default(0);
            $t->json('required_fields')->nullable();
            $t->text('guidance')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('deals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pipeline_id')->index();
            $t->foreignId('stage_id')->index();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('company_id')->nullable()->index();
            $t->foreignId('owner_id')->nullable()->index();
            $t->foreignId('conversation_id')->nullable()->index();
            $t->string('title');
            $t->decimal('value', 16, 2)->default(0);
            $t->string('status', 10)->default('open')->index();
            $t->string('source', 60)->nullable();
            $t->string('lost_reason')->nullable();
            $t->string('priority', 10)->default('normal');
            $t->date('expected_close_at')->nullable();
            $t->timestamp('stage_entered_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->json('custom')->nullable();
            $t->text('description')->nullable();
            $t->boolean('is_repeat')->default(false);
            $t->timestamps();
        });

        Schema::create('deal_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable();
            $t->string('name');
            $t->decimal('qty', 12, 2)->default(1);
            $t->decimal('price', 16, 2)->default(0);
            $t->decimal('discount', 5, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('deal_stage_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $t->foreignId('from_stage_id')->nullable();
            $t->foreignId('to_stage_id')->nullable();
            $t->foreignId('user_id')->nullable();
            $t->unsignedBigInteger('seconds')->default(0);
            $t->timestamps();
        });

        Schema::create('tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->index();
            $t->foreignId('created_by')->nullable();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('deal_id')->nullable()->index();
            $t->foreignId('ticket_id')->nullable()->index();
            $t->string('type', 20)->default('todo');
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('priority', 10)->default('normal');
            $t->dateTime('due_at')->nullable()->index();
            $t->unsignedInteger('duration')->default(30);
            $t->string('location')->nullable();
            $t->unsignedInteger('remind_minutes')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->string('repeat', 10)->nullable();
            $t->timestamp('done_at')->nullable();
            $t->string('outcome')->nullable();
            $t->timestamps();
        });

        Schema::create('quotes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('number');
            $t->string('token', 40)->unique();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('deal_id')->nullable()->index();
            $t->foreignId('user_id')->nullable();
            $t->foreignId('order_id')->nullable();
            $t->string('title');
            $t->text('intro')->nullable();
            $t->text('terms')->nullable();
            $t->decimal('subtotal', 16, 2)->default(0);
            $t->decimal('discount', 16, 2)->default(0);
            $t->decimal('tax_rate', 5, 2)->default(0);
            $t->decimal('tax', 16, 2)->default(0);
            $t->decimal('total', 16, 2)->default(0);
            $t->string('status', 20)->default('draft');
            $t->date('valid_until')->nullable();
            $t->foreignId('approved_by')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('viewed_at')->nullable();
            $t->unsignedInteger('views')->default(0);
            $t->timestamp('accepted_at')->nullable();
            $t->string('signed_name')->nullable();
            $t->text('signature')->nullable();
            $t->string('signed_ip', 45)->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->unique(['workspace_id', 'number']);
        });

        Schema::create('quote_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable();
            $t->string('name');
            $t->string('description')->nullable();
            $t->decimal('qty', 12, 2)->default(1);
            $t->decimal('price', 16, 2)->default(0);
            $t->decimal('discount', 5, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable();
            $t->foreignId('team_id')->nullable();
            $t->string('metric', 30)->default('won_value');
            $t->string('period', 7);
            $t->decimal('value', 16, 2);
            $t->decimal('commission_rate', 5, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->index();
            $t->foreignId('contact_id')->nullable()->index();
            $t->string('purpose')->nullable();
            $t->dateTime('planned_at')->nullable();
            $t->dateTime('checked_in_at')->nullable();
            $t->decimal('in_lat', 10, 7)->nullable();
            $t->decimal('in_lng', 10, 7)->nullable();
            $t->unsignedInteger('in_accuracy')->nullable();
            $t->dateTime('checked_out_at')->nullable();
            $t->decimal('out_lat', 10, 7)->nullable();
            $t->decimal('out_lng', 10, 7)->nullable();
            $t->string('photo_path')->nullable();
            $t->text('result')->nullable();
            $t->string('client_uuid', 40)->nullable()->unique();
            $t->timestamps();
        });

        Schema::create('lead_forms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('headline')->nullable();
            $t->text('description')->nullable();
            $t->json('fields');
            $t->json('settings')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('submissions_count')->default(0);
            $t->timestamps();
        });

        Schema::create('form_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lead_form_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable()->index();
            $t->json('data');
            $t->string('source_url', 500)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamps();
        });

        Schema::create('score_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('event', 40);
            $t->string('keyword')->nullable();
            $t->integer('points');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['score_rules', 'form_submissions', 'lead_forms', 'visits', 'targets', 'quote_items', 'quotes', 'tasks', 'deal_stage_history', 'deal_items', 'deals', 'stages', 'pipelines', 'timeline', 'attachments', 'notes', 'segments', 'contacts', 'companies', 'lifecycle_stages'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
