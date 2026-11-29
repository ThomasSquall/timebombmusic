<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the chat queries: latest message / last activity per thread,
     * and "threads of a user" lookups on the pivot.
     */
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->index(['thread_id', 'created_at'], 'messages_thread_id_created_at_index');
        });

        Schema::table('thread_user', function (Blueprint $table) {
            $table->index(['user_id', 'thread_id'], 'thread_user_user_id_thread_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('thread_user', function (Blueprint $table) {
            $table->dropIndex('thread_user_user_id_thread_id_index');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_thread_id_created_at_index');
        });
    }
};
