<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $t) {
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
        });
        Schema::table('visits', function (Blueprint $t) {
            $t->unsignedInteger('distance')->nullable();
            $t->boolean('is_outside')->default(false);
            $t->string('signer_name')->nullable();
            $t->string('signature_path')->nullable();
        });
        Schema::create('deal_splits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->decimal('percent', 5, 2);
            $t->timestamps();
            $t->unique(['deal_id', 'user_id']);
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->json('items');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('unit', 10)->default('month');
            $t->unsignedSmallInteger('every')->default(1);
            $t->date('starts_on');
            $t->date('next_on')->nullable()->index();
            $t->date('ends_on')->nullable();
            $t->unsignedInteger('cycles')->default(0);
            $t->string('status', 20)->default('active')->index();
            $t->string('note', 500)->nullable();
            // Terisi bila langganan ini menagih ruang kerja lain di pemasangan yang sama.
            $t->foreignId('billed_workspace_id')->nullable()->index();
            $t->foreignId('plan_id')->nullable();
            $t->timestamps();
        });
        Schema::table('orders', fn (Blueprint $t) => $t->foreignId('subscription_id')->nullable()->index());
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->decimal('price', 15, 2)->default(0);
            $t->string('unit', 10)->default('month');
            $t->json('limits');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::table('workspaces', function (Blueprint $t) {
            $t->foreignId('plan_id')->nullable();
            $t->date('plan_until')->nullable();
        });
        Schema::table('users', fn (Blueprint $t) => $t->boolean('is_operator')->default(false));
        // Pengguna pertama adalah orang yang memasang aplikasi.
        if ($id = DB::table('users')->min('id')) {
            DB::table('users')->where('id', $id)->update(['is_operator' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_operator'));
        Schema::table('workspaces', fn (Blueprint $t) => $t->dropColumn(['plan_id', 'plan_until']));
        Schema::dropIfExists('plans');
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['subscription_id']);
            $t->dropColumn('subscription_id');
        });
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('deal_splits');
        Schema::table('visits', fn (Blueprint $t) => $t->dropColumn(['distance', 'is_outside', 'signer_name', 'signature_path']));
        Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn(['lat', 'lng']));
    }
};
