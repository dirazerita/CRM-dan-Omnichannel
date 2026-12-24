<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('message_templates', function (Blueprint $t) {
            $t->json('cards')->nullable();
            $t->string('header_media', 500)->nullable();
        });

        Schema::table('contacts', fn (Blueprint $t) => $t->boolean('is_group')->default(false));

        Schema::create('wa_forms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->nullable()->index();
            $t->string('name');
            $t->string('category', 30)->default('LEAD_GENERATION');
            $t->string('external_id')->nullable();
            $t->string('status', 14)->default('DRAFT');
            $t->string('title', 30);
            $t->text('intro')->nullable();
            $t->string('body', 1000);
            $t->string('cta', 20)->default('Isi formulir');
            $t->string('done_text', 1000)->nullable();
            $t->json('fields');
            $t->json('settings')->nullable();
            $t->unsignedInteger('sent_count')->default(0);
            $t->timestamps();
        });

        Schema::create('wa_form_answers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wa_form_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('conversation_id')->nullable()->index();
            $t->json('data');
            $t->timestamps();
        });

        Schema::create('wa_groups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->index();
            $t->foreignId('contact_id')->nullable()->index();
            $t->string('external_id')->nullable()->index();
            $t->string('request_id')->nullable();
            $t->string('subject', 128);
            $t->text('description')->nullable();
            $t->boolean('approval')->default(false);
            $t->string('invite_link')->nullable();
            $t->string('status', 14)->default('pending');
            $t->string('error')->nullable();
            $t->json('members')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_groups');
        Schema::dropIfExists('wa_form_answers');
        Schema::dropIfExists('wa_forms');
        Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn('is_group'));
        Schema::table('message_templates', fn (Blueprint $t) => $t->dropColumn(['cards', 'header_media']));
    }
};
