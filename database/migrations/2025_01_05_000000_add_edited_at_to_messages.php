<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['messages', 'group_messages'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->timestamp('edited_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['messages', 'group_messages'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('edited_at');
            });
        }
    }
};
