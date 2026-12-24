<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Akun, ruang kerja (bisnis), peran, tim, dan catatan audit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('logo_path')->nullable();
            $t->string('color', 9)->default('#0b6b53');
            $t->string('timezone')->default('Asia/Jakarta');
            $t->string('currency', 3)->default('IDR');
            $t->json('settings')->nullable();
            $t->text('secrets')->nullable();
            $t->boolean('is_demo')->default(false);
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('current_workspace_id')->nullable();
            $t->string('phone')->nullable();
            $t->string('avatar_path')->nullable();
            $t->string('job_title')->nullable();
            $t->text('signature')->nullable();
            $t->text('two_factor_secret')->nullable();
            $t->timestamp('two_factor_enabled_at')->nullable();
            $t->json('preferences')->nullable();
            $t->timestamp('last_seen_at')->nullable();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('key');
            $t->string('name');
            $t->json('permissions');
            $t->boolean('is_system')->default(false);
            $t->timestamps();
            $t->unique(['workspace_id', 'key']);
        });

        Schema::create('workspace_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('role_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('availability', 12)->default('online');
            $t->unsignedInteger('max_chats')->default(0);
            $t->json('skills')->nullable();
            $t->timestamp('last_assigned_at')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'user_id']);
        });

        Schema::create('teams', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('description')->nullable();
            $t->string('routing', 20)->default('round_robin');
            $t->timestamps();
        });

        Schema::create('team_user', function (Blueprint $t) {
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['team_id', 'user_id']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->nullable()->index();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('action')->index();
            $t->string('subject_type')->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('description')->nullable();
            $t->json('changes')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamps();
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('user_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type')->default('info');
            $t->string('title');
            $t->string('body')->nullable();
            $t->string('url')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'workspace_id', 'read_at']);
        });

        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('endpoint_hash', 64)->unique();
            $t->text('endpoint');
            $t->string('p256dh');
            $t->string('auth');
            $t->timestamps();
        });

        Schema::create('custom_fields', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('entity', 30);
            $t->string('key');
            $t->string('label');
            $t->string('type', 20)->default('text');
            $t->text('options')->nullable();
            $t->boolean('is_required')->default(false);
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['workspace_id', 'entity', 'key']);
        });

        Schema::create('tags', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('color', 9)->default('#64748b');
            $t->timestamps();
            $t->unique(['workspace_id', 'name']);
        });

        Schema::create('taggables', function (Blueprint $t) {
            $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $t->string('taggable_type', 40);
            $t->unsignedBigInteger('taggable_id');
            $t->primary(['tag_id', 'taggable_type', 'taggable_id']);
            $t->index(['taggable_type', 'taggable_id']);
        });

        Schema::create('saved_views', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('entity', 30);
            $t->string('name');
            $t->json('filters');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['saved_views', 'taggables', 'tags', 'custom_fields', 'push_subscriptions', 'user_notifications', 'audit_logs', 'team_user', 'teams', 'workspace_user', 'roles', 'workspaces'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
