<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Debit kartu otomatis. Yang disimpan hanya token dari penyedia, bukan nomor kartu.
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->boolean('auto_charge')->default(false);
            $t->string('card_provider', 20)->nullable();
            $t->text('card_token')->nullable();
            $t->string('card_label', 60)->nullable();
            $t->date('card_expires_on')->nullable();
            $t->decimal('card_limit', 15, 2)->nullable();
            $t->dateTime('card_agreed_at')->nullable();
            $t->unsignedTinyInteger('charge_tries')->default(0);
            $t->dateTime('charge_at')->nullable();
            $t->string('charge_error', 200)->nullable();
            $t->date('reminded_for')->nullable();
        });
        Schema::table('payments', fn (Blueprint $t) => $t->foreignId('save_for')->nullable());

        // Alamat notifikasi milik satu perangkat menempel di tokennya, jadi ikut hilang saat keluar.
        Schema::table('api_tokens', function (Blueprint $t) {
            $t->string('push_platform', 10)->nullable();
            $t->string('push_token', 500)->nullable();
            $t->string('push_env', 10)->nullable();
            $t->boolean('is_sso')->default(false);
        });

        Schema::table('site_pages', function (Blueprint $t) {
            $t->string('category', 80)->nullable();
            $t->string('cover', 500)->nullable();
            $t->dateTime('published_at')->nullable();
            $t->boolean('in_index')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('site_pages', fn (Blueprint $t) => $t->dropColumn(['category', 'cover', 'published_at', 'in_index']));
        Schema::table('api_tokens', fn (Blueprint $t) => $t->dropColumn(['push_platform', 'push_token', 'push_env', 'is_sso']));
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('save_for'));
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn(['auto_charge', 'card_provider', 'card_token', 'card_label', 'card_expires_on', 'card_limit', 'card_agreed_at', 'charge_tries', 'charge_at', 'charge_error', 'reminded_for']));
    }
};
