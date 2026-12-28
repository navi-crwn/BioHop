<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BioHop's own notes on a row of the shared abuse_flags table (see App\Support\Moderation): which addresses the finding
 * was about, as keyed hashes, and the state the owner had chosen before a moderator stepped in.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bio_flag_scopes')) {
            return;
        }
        Schema::create('bio_flag_scopes', function (Blueprint $table) {
            $table->unsignedBigInteger('flag_id')->primary();
            $table->json('destinations');
            $table->string('before', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bio_flag_scopes');
    }
};
