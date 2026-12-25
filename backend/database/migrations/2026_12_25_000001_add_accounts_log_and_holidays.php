<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('role');
        });

        Schema::create('password_resets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('code_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->unsignedBigInteger('tenant_id')->index();
            $table->timestamps();
        });

        Schema::create('log_entries', function (Blueprint $table) {
            $table->id();
            // The names are copies: the entry has to say the same after a change of name.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->string('action', 50);
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_name', 511);
            $table->json('details');
            $table->unsignedBigInteger('tenant_id');
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'action']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('name', 100);
            $table->unsignedBigInteger('tenant_id');
            $table->timestamps();
            $table->unique(['tenant_id', 'date']);
        });
    }

    public function down(): void
    {
        foreach (['holidays', 'log_entries', 'password_resets'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_active'));
    }
};
