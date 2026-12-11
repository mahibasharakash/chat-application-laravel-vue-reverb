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
                $table->string('attachment_path')->nullable();
                $table->string('attachment_name')->nullable();
                $table->string('attachment_mime', 100)->nullable();
                $table->unsignedBigInteger('attachment_size')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['messages', 'group_messages'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['attachment_path', 'attachment_name', 'attachment_mime', 'attachment_size']);
            });
        }
    }
};
