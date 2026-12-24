<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Otomasi, alur chatbot, agen AI, kampanye, QA, API, webhook keluar, laporan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('event', 40)->index();
            $t->string('match', 5)->default('all');
            $t->json('conditions')->nullable();
            $t->json('actions');
            $t->unsignedInteger('delay_minutes')->default(0);
            $t->boolean('once_per_contact')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('run_count')->default(0);
            $t->timestamp('last_run_at')->nullable();
            $t->timestamps();
        });

        Schema::create('automation_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('automation_rule_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable()->index();
            $t->string('status', 10)->default('done');
            $t->text('detail')->nullable();
            $t->timestamps();
        });

        Schema::create('pending_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 30);
            $t->json('payload');
            $t->timestamp('run_at')->index();
            $t->string('status', 10)->default('pending')->index();
            $t->text('error')->nullable();
            $t->timestamps();
        });

        Schema::create('flows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('trigger', 20)->default('keyword');
            $t->string('keywords', 500)->nullable();
            $t->foreignId('channel_id')->nullable();
            $t->json('draft')->nullable();
            $t->json('graph')->nullable();
            $t->unsignedInteger('version')->default(0);
            $t->boolean('is_active')->default(false);
            $t->unsignedInteger('started')->default(0);
            $t->unsignedInteger('finished')->default(0);
            $t->timestamps();
        });

        Schema::create('flow_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('flow_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable();
            $t->unsignedInteger('version');
            $t->json('graph');
            $t->timestamps();
        });

        Schema::create('flow_node_stats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('flow_id')->constrained()->cascadeOnDelete();
            $t->string('node_id', 40);
            $t->unsignedInteger('entered')->default(0);
            $t->unique(['flow_id', 'node_id']);
        });

        Schema::create('sequences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->foreignId('channel_id')->nullable();
            $t->json('steps');
            $t->boolean('stop_on_reply')->default(true);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('sequence_enrollments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sequence_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('step')->default(0);
            $t->string('status', 12)->default('active')->index();
            $t->string('stop_reason')->nullable();
            $t->timestamp('next_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('ai_agents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('role', 30)->default('cs');
            $t->string('tone', 30)->default('ramah');
            $t->text('instructions')->nullable();
            $t->text('guardrails')->nullable();
            $t->text('handoff_rules')->nullable();
            $t->json('tools')->nullable();
            $t->json('approval_tools')->nullable();
            $t->string('schedule', 20)->default('always');
            $t->unsignedInteger('traffic_percent')->default(100);
            $t->unsignedInteger('max_replies')->default(15);
            $t->unsignedInteger('wait_seconds')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('ai_sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('type', 10)->default('text');
            $t->string('title');
            $t->string('url', 500)->nullable();
            $t->longText('content')->nullable();
            $t->string('status', 12)->default('ready');
            $t->string('error', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('ai_chunks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('source_type', 12);
            $t->unsignedBigInteger('source_id');
            $t->string('title');
            $t->text('content');
            $t->text('terms');
            $t->timestamps();
            $t->index(['source_type', 'source_id']);
        });

        Schema::create('ai_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ai_agent_id')->nullable()->index();
            $t->foreignId('conversation_id')->nullable()->index();
            $t->string('purpose', 20)->default('reply');
            $t->text('input')->nullable();
            $t->text('output')->nullable();
            $t->json('steps')->nullable();
            $t->unsignedInteger('confidence')->nullable();
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->unsignedInteger('latency_ms')->default(0);
            $t->string('provider', 20)->default('demo');
            $t->string('status', 12)->default('done');
            $t->string('error', 500)->nullable();
            $t->string('feedback', 5)->nullable();
            $t->timestamps();
        });

        Schema::create('ai_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ai_run_id')->nullable()->index();
            $t->foreignId('ai_agent_id')->nullable();
            $t->foreignId('conversation_id')->nullable()->index();
            $t->string('tool', 40);
            $t->json('args')->nullable();
            $t->text('result')->nullable();
            $t->string('status', 10)->default('done')->index();
            $t->foreignId('decided_by')->nullable();
            $t->timestamps();
        });

        Schema::create('ai_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('question', 500);
            $t->string('fingerprint', 64)->index();
            $t->unsignedInteger('count')->default(1);
            $t->string('status', 10)->default('open');
            $t->foreignId('conversation_id')->nullable();
            $t->timestamps();
        });

        Schema::create('ai_tests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ai_agent_id')->constrained()->cascadeOnDelete();
            $t->string('question', 500);
            $t->string('must_contain', 500)->nullable();
            $t->boolean('expect_handoff')->default(false);
            $t->text('last_answer')->nullable();
            $t->boolean('passed')->nullable();
            $t->timestamp('ran_at')->nullable();
            $t->timestamps();
        });

        Schema::create('qa_criteria', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('description', 500)->nullable();
            $t->unsignedInteger('weight')->default(20);
            $t->timestamps();
        });

        Schema::create('qa_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->index();
            $t->foreignId('reviewer_id')->nullable();
            $t->json('scores');
            $t->unsignedInteger('total');
            $t->text('notes')->nullable();
            $t->string('method', 10)->default('manual');
            $t->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable();
            $t->foreignId('channel_id')->nullable();
            $t->foreignId('fallback_channel_id')->nullable();
            $t->foreignId('message_template_id')->nullable();
            $t->foreignId('segment_id')->nullable();
            $t->foreignId('tag_id')->nullable();
            $t->string('name');
            $t->string('audience', 12)->default('all');
            $t->json('audience_ids')->nullable();
            $t->string('subject')->nullable();
            $t->text('body')->nullable();
            $t->text('body_b')->nullable();
            $t->unsignedInteger('split_b')->default(0);
            $t->json('variables')->nullable();
            $t->string('media_path')->nullable();
            $t->string('link_url', 500)->nullable();
            $t->unsignedInteger('per_minute')->default(60);
            $t->string('status', 12)->default('draft')->index();
            $t->timestamp('scheduled_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });

        Schema::create('campaign_recipients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $t->foreignId('message_id')->nullable()->index();
            $t->string('variant', 1)->default('A');
            $t->string('status', 12)->default('pending');
            $t->string('error', 500)->nullable();
            $t->string('click_code', 24)->nullable()->unique();
            $t->timestamp('clicked_at')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->boolean('used_fallback')->default(false);
            $t->timestamps();
            $t->unique(['campaign_id', 'contact_id']);
            $t->index(['campaign_id', 'status']);
        });

        Schema::create('conversion_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable()->index();
            $t->string('event', 40);
            $t->decimal('value', 16, 2)->default(0);
            $t->string('ad_id')->nullable()->index();
            $t->string('click_id')->nullable();
            $t->string('status', 12)->default('recorded');
            $t->string('error', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('ad_costs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('ad_id');
            $t->string('name');
            $t->string('period', 7);
            $t->decimal('cost', 16, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('token_hash', 64)->unique();
            $t->string('hint', 12);
            $t->boolean('can_write')->default(false);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('outgoing_webhooks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('format', 10)->default('json');
            $t->string('url', 500);
            $t->string('secret', 64)->nullable();
            $t->json('events');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outgoing_webhook_id')->constrained()->cascadeOnDelete();
            $t->string('event', 40);
            $t->json('payload');
            $t->string('status', 10)->default('pending')->index();
            $t->unsignedInteger('code')->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->string('error', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('custom_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable();
            $t->string('name');
            $t->json('config');
            $t->string('email_to', 500)->nullable();
            $t->string('frequency', 10)->nullable();
            $t->timestamp('last_sent_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['custom_reports', 'webhook_deliveries', 'outgoing_webhooks', 'api_tokens', 'ad_costs', 'conversion_events', 'campaign_recipients', 'campaigns', 'qa_reviews', 'qa_criteria', 'ai_tests', 'ai_questions', 'ai_actions', 'ai_runs', 'ai_chunks', 'ai_sources', 'ai_agents', 'sequence_enrollments', 'sequences', 'flow_node_stats', 'flow_versions', 'flows', 'pending_actions', 'automation_logs', 'automation_rules'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
