<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('type', 10)->index();
            $t->string('name');
            $t->string('slug', 100)->nullable();
            $t->string('title')->nullable();
            $t->string('description', 300)->nullable();
            $t->json('blocks');
            $t->json('theme')->nullable();
            $t->boolean('is_published')->default(false);
            $t->unsignedInteger('views')->default(0);
            $t->timestamps();
            $t->unique(['workspace_id', 'slug']);
        });
        Schema::table('campaigns', fn (Blueprint $t) => $t->foreignId('site_page_id')->nullable());

        Schema::create('forum_topics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable()->index();
            $t->foreignId('user_id')->nullable();
            $t->string('author', 80);
            $t->string('category', 60)->nullable();
            $t->string('title', 190);
            $t->text('body');
            $t->string('status', 10)->default('pending')->index();
            $t->boolean('is_pinned')->default(false);
            $t->foreignId('answer_id')->nullable();
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('likes')->default(0);
            $t->unsignedInteger('replies_count')->default(0);
            $t->timestamp('last_at')->nullable()->index();
            $t->timestamps();
        });
        Schema::create('forum_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('forum_topic_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable();
            $t->foreignId('user_id')->nullable();
            $t->string('author', 80);
            $t->text('body');
            $t->string('status', 10)->default('pending')->index();
            $t->unsignedInteger('likes')->default(0);
            $t->timestamps();
        });

        Schema::create('courses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('slug', 100);
            $t->text('description')->nullable();
            $t->string('cover_path')->nullable();
            $t->decimal('price', 15, 2)->default(0);
            $t->boolean('is_published')->default(false);
            $t->boolean('certificate')->default(true);
            $t->timestamps();
            $t->unique(['workspace_id', 'slug']);
        });
        Schema::create('lessons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->string('section', 120)->nullable();
            $t->string('title');
            $t->string('video_url', 500)->nullable();
            $t->mediumText('body')->nullable();
            $t->boolean('is_free')->default(false);
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('enrollments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->index();
            $t->string('name', 120)->nullable();
            $t->string('token', 40)->unique();
            $t->string('status', 10)->default('pending');
            $t->json('done')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['course_id', 'contact_id']);
        });

        Schema::create('app_installs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('app', 40);
            $t->json('settings')->nullable();
            $t->text('secrets')->nullable();
            $t->json('events')->nullable();
            $t->json('state')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('runs')->default(0);
            $t->timestamp('last_run_at')->nullable();
            $t->string('last_error', 500)->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'app']);
        });
    }

    public function down(): void
    {
        foreach (['app_installs', 'enrollments', 'lessons', 'courses', 'forum_posts', 'forum_topics'] as $x) {
            Schema::dropIfExists($x);
        }
        Schema::table('campaigns', fn (Blueprint $t) => $t->dropColumn('site_page_id'));
        Schema::dropIfExists('site_pages');
    }
};
