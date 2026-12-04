<?php

use App\Models\Attraction;
use App\Models\Province;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(User::class)->constrained('users')->cascadeOnDelete();
            $table->foreignIdFor(Province::class)->nullable()->constrained('provinces')->nullOnDelete();
            $table->foreignIdFor(Attraction::class)->nullable()->constrained('attractions')->nullOnDelete();
            $table->text('caption');
            $table->json('images')->nullable();
            $table->json('hashtags')->nullable();
            $table->enum('status', ['active', 'hidden'])->default('active');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
