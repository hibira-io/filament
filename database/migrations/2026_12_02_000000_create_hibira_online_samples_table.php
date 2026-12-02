<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hibira_online_samples', function (Blueprint $table) {
            $table->id();
            $table->string('panel', 64);
            $table->unsignedInteger('count');
            $table->timestamp('sampled_at');

            $table->index(['panel', 'sampled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hibira_online_samples');
    }
};
