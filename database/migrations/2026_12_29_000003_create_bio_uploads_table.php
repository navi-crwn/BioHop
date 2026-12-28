<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Whose each uploaded file is and how big. Files from before this table are added by the first bio:uploads:sweep. */
    public function up(): void
    {
        if (Schema::hasTable('bio_uploads')) {
            return;
        }
        Schema::create('bio_uploads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('path', 191)->unique();
            $table->unsignedBigInteger('bytes');
            $table->timestamp('unused_since')->nullable(); // set by the daily check while nothing names the file
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bio_uploads');
    }
};
