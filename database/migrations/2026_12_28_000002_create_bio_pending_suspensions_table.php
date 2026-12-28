<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Accounts that were suspended by abuse:scan, or restored from Imperium, while the hub could not be asked; the next scan asks again. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bio_pending_suspensions')) {
            return;
        }
        Schema::create('bio_pending_suspensions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('action', 16)->default('suspend'); // suspend or activate
            $table->string('reason');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bio_pending_suspensions');
    }
};
