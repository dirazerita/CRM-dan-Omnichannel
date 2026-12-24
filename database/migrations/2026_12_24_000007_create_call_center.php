<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_queues', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->foreignId('team_id')->nullable();
            $t->string('strategy', 12)->default('longest');
            $t->unsignedSmallInteger('ring_seconds')->default(20);
            $t->unsignedSmallInteger('max_wait')->default(180);
            $t->string('greeting', 500)->nullable();
            $t->string('overflow', 12)->default('voicemail');
            $t->string('overflow_target', 60)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('call_menus', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('greeting', 1000);
            $t->string('closed_greeting', 1000)->nullable();
            $t->json('options');
            $t->string('fallback', 60)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('call_numbers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('number', 60);
            $t->string('name', 100)->nullable();
            $t->string('entry', 60)->nullable();
            $t->string('external_id', 60)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['workspace_id', 'number']);
        });
        Schema::create('dialers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name', 150);
            $t->string('type', 10)->default('agent');
            $t->string('status', 12)->default('draft');
            $t->text('script')->nullable();
            $t->foreignId('queue_id')->nullable();
            $t->foreignId('user_id')->nullable();
            $t->unsignedTinyInteger('per_minute')->default(5);
            $t->unsignedTinyInteger('attempts')->default(2);
            $t->timestamps();
        });
        Schema::create('dialer_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('dialer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $t->string('status', 12)->default('wait');
            $t->foreignId('user_id')->nullable();
            $t->foreignId('call_id')->nullable();
            $t->unsignedTinyInteger('tries')->default(0);
            $t->timestamp('next_at')->nullable();
            $t->string('digit', 4)->nullable();
            $t->timestamps();
            $t->unique(['dialer_id', 'contact_id']);
            $t->index(['dialer_id', 'status', 'next_at']);
        });
        Schema::table('calls', function (Blueprint $t) {
            $t->uuid('uuid')->nullable()->unique();
            $t->string('kind', 10)->default('phone');
            $t->foreignId('channel_id')->nullable();
            $t->foreignId('queue_id')->nullable();
            $t->foreignId('dialer_id')->nullable();
            $t->string('dialed', 60)->nullable();
            $t->string('conference_sid', 64)->nullable();
            $t->json('path')->nullable();
            $t->timestamp('queued_at')->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->unsignedInteger('wait_seconds')->default(0);
            $t->boolean('on_hold')->default(false);
            $t->boolean('is_simulated')->default(false);
            $t->string('voicemail_url', 500)->nullable();
            $t->json('transcript')->nullable();
            $t->text('summary')->nullable();
            $t->longText('offer')->nullable();
            $t->longText('answer')->nullable();
            $t->index(['workspace_id', 'status']);
        });
        Schema::create('call_legs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('call_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('role', 12)->default('agent');
            $t->string('mode', 10)->default('talk');
            $t->string('via', 10)->default('browser');
            $t->string('label', 120)->nullable();
            $t->string('address', 120)->nullable();
            $t->string('external_id', 64)->nullable();
            $t->string('status', 12)->default('ringing');
            $t->timestamp('joined_at')->nullable();
            $t->timestamp('left_at')->nullable();
            $t->timestamps();
            $t->index(['call_id', 'status']);
        });
        Schema::table('workspace_user', function (Blueprint $t) {
            $t->string('phone_mode', 10)->default('off');
            $t->timestamp('phone_seen_at')->nullable();
            $t->timestamp('phone_wrap_until')->nullable();
        });
        foreach (DB::table('calls')->pluck('id') as $id) {
            DB::table('calls')->where('id', $id)->update(['uuid' => (string) Str::uuid()]);
        }
        // Peran yang sudah ada ikut mendapat izin telepon.
        foreach (DB::table('roles')->get(['id', 'key', 'permissions']) as $r) {
            $p = json_decode($r->permissions, true) ?: [];
            if (in_array('inbox.view', $p, true)) {
                $p[] = 'calls.use';
            }
            if (in_array($r->key, ['owner', 'admin', 'supervisor'], true)) {
                $p[] = 'calls.monitor';
            }
            DB::table('roles')->where('id', $r->id)->update(['permissions' => json_encode(array_values(array_unique($p)))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('call_legs');
        Schema::dropIfExists('dialer_targets');
        Schema::dropIfExists('dialers');
        Schema::dropIfExists('call_numbers');
        Schema::dropIfExists('call_menus');
        Schema::dropIfExists('call_queues');
        Schema::table('workspace_user', fn (Blueprint $t) => $t->dropColumn(['phone_mode', 'phone_seen_at', 'phone_wrap_until']));
        Schema::table('calls', function (Blueprint $t) {
            $t->dropIndex(['workspace_id', 'status']);
            $t->dropUnique(['uuid']);
            $t->dropColumn(['uuid', 'kind', 'channel_id', 'queue_id', 'dialer_id', 'dialed', 'conference_sid', 'path', 'queued_at', 'answered_at', 'ended_at', 'wait_seconds', 'on_hold', 'is_simulated', 'voicemail_url', 'transcript', 'summary', 'offer', 'answer']);
        });
    }
};
