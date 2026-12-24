<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kanal, percakapan, pesan, balasan cepat, tautan chat, panggilan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('type', 30)->index();
            $t->string('name');
            $t->string('external_id')->nullable()->index();
            $t->text('credentials')->nullable();
            $t->json('settings')->nullable();
            $t->boolean('is_demo')->default(true);
            $t->boolean('is_active')->default(true);
            $t->string('status', 20)->default('demo');
            $t->string('status_note', 500)->nullable();
            $t->foreignId('team_id')->nullable();
            $t->foreignId('flow_id')->nullable();
            $t->foreignId('ai_agent_id')->nullable();
            $t->timestamp('last_inbound_at')->nullable();
            $t->timestamp('last_checked_at')->nullable();
            $t->json('state')->nullable();
            $t->timestamps();
        });

        Schema::create('contact_identities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->nullable()->index();
            $t->string('channel_type', 30);
            $t->string('external_id', 190);
            $t->string('username')->nullable();
            $t->json('meta')->nullable();
            $t->timestamps();
            $t->unique(['channel_id', 'external_id']);
        });

        Schema::create('conversations', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_identity_id')->nullable();
            $t->string('kind', 12)->default('dm');
            $t->string('external_id', 190)->nullable()->index();
            $t->string('subject')->nullable();
            $t->string('status', 12)->default('open');
            $t->string('priority', 10)->default('normal');
            $t->foreignId('assignee_id')->nullable()->index();
            $t->foreignId('team_id')->nullable()->index();
            $t->boolean('bot_active')->default(false);
            $t->json('bot_state')->nullable();
            $t->string('last_preview', 255)->nullable();
            $t->string('last_direction', 6)->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->timestamp('last_inbound_at')->nullable();
            $t->timestamp('waiting_since')->nullable();
            $t->unsignedInteger('unread_count')->default(0);
            $t->timestamp('window_expires_at')->nullable();
            $t->timestamp('snoozed_until')->nullable();
            $t->timestamp('first_response_at')->nullable();
            $t->unsignedInteger('first_response_seconds')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->foreignId('resolved_by')->nullable();
            $t->boolean('resolved_by_ai')->default(false);
            $t->unsignedInteger('reopen_count')->default(0);
            $t->foreignId('sla_policy_id')->nullable();
            $t->timestamp('sla_due_at')->nullable();
            $t->string('sla_type', 12)->nullable();
            $t->boolean('sla_breached')->default(false);
            $t->string('sentiment', 10)->nullable();
            $t->text('summary')->nullable();
            $t->string('closing_category')->nullable();
            $t->text('closing_note')->nullable();
            $t->json('referral')->nullable();
            $t->json('custom')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'status', 'last_message_at']);
        });

        Schema::create('conversation_participants', function (Blueprint $t) {
            $t->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['conversation_id', 'user_id']);
        });

        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->index();
            $t->string('direction', 6);
            $t->string('sender_type', 10)->default('contact');
            $t->foreignId('user_id')->nullable()->index();
            $t->string('type', 16)->default('text');
            $t->text('body')->nullable();
            $t->json('attachments')->nullable();
            $t->json('payload')->nullable();
            $t->string('external_id', 190)->nullable();
            $t->foreignId('reply_to_id')->nullable();
            $t->json('reactions')->nullable();
            $t->string('status', 10)->default('sent');
            $t->string('error', 500)->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->boolean('is_simulated')->default(false);
            $t->foreignId('campaign_id')->nullable()->index();
            $t->timestamp('scheduled_at')->nullable()->index();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->unique(['channel_id', 'external_id']);
            $t->index(['conversation_id', 'id']);
            $t->index(['workspace_id', 'created_at']);
        });

        Schema::create('canned_responses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable();
            $t->string('shortcut');
            $t->string('title');
            $t->string('category')->nullable();
            $t->text('body');
            $t->unsignedInteger('usage')->default(0);
            $t->timestamps();
        });

        Schema::create('macros', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->json('actions');
            $t->timestamps();
        });

        Schema::create('message_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->nullable()->index();
            $t->string('kind', 10)->default('whatsapp');
            $t->string('name');
            $t->string('language', 10)->default('id');
            $t->string('category', 20)->default('UTILITY');
            $t->string('header_type', 10)->nullable();
            $t->text('header')->nullable();
            $t->text('body');
            $t->string('footer')->nullable();
            $t->json('buttons')->nullable();
            $t->json('examples')->nullable();
            $t->string('subject')->nullable();
            $t->string('status', 20)->default('DRAFT');
            $t->string('external_id')->nullable();
            $t->string('rejected_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('webhook_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->nullable()->index();
            $t->foreignId('channel_id')->nullable()->index();
            $t->string('driver', 30);
            $t->longText('payload');
            $t->string('status', 12)->default('received');
            $t->text('error')->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        Schema::create('chat_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->nullable();
            $t->string('name');
            $t->string('code', 24)->unique();
            $t->string('target', 500);
            $t->string('text', 500)->nullable();
            $t->string('source', 60)->nullable();
            $t->unsignedInteger('clicks')->default(0);
            $t->timestamps();
        });

        Schema::create('calls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('conversation_id')->nullable()->index();
            $t->foreignId('deal_id')->nullable();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('direction', 3)->default('out');
            $t->string('provider', 20)->default('manual');
            $t->string('phone', 32)->nullable();
            $t->string('external_id')->nullable()->index();
            $t->string('status', 20)->default('completed');
            $t->unsignedInteger('duration')->default(0);
            $t->string('outcome')->nullable();
            $t->string('recording_url', 500)->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
        });

        Schema::create('widget_visitors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $t->string('token', 64)->unique();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('conversation_id')->nullable()->index();
            $t->string('page_url', 500)->nullable();
            $t->string('page_title')->nullable();
            $t->string('referrer', 500)->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->string('typing', 500)->nullable();
            $t->timestamp('typing_at')->nullable();
            $t->unsignedInteger('visits')->default(1);
            $t->json('pages')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['widget_visitors', 'calls', 'chat_links', 'webhook_logs', 'message_templates', 'macros', 'canned_responses', 'messages', 'conversation_participants', 'conversations', 'contact_identities', 'channels'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
