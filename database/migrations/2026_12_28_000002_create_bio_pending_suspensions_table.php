<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Accounts abuse:scan suspended while the hub could not be asked; the call is made again on the next scan. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bio_pending_suspensions')) {
            return;
        }
        Schema::create('bio_pending_suspensions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('reason');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bio_pending_suspensions');
    }
};
