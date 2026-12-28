<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who a page address belongs to, and since when it is free: see Hop\Bio\Support\SlugHold. Pages that exist now are filled in. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bio_slug_holds')) {
            return;
        }
        Schema::create('bio_slug_holds', function (Blueprint $table) {
            $table->string('slug', 191)->primary();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->timestamp('released_at')->nullable()->index();
        });
        DB::table('bio_slug_holds')->insertUsing(['slug', 'user_id'], DB::table('bio_pages')->select('slug', 'user_id'));
    }

    public function down(): void
    {
        Schema::dropIfExists('bio_slug_holds');
    }
};
