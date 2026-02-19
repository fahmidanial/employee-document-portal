<?php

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
        Schema::table('documents', function (Blueprint $table): void {
            $table->date('expires_at')->nullable()->after('access_level');
            $table->boolean('is_archived')->default(false)->after('expires_at');
            $table->timestamp('archived_at')->nullable()->after('is_archived');
            $table->string('archived_reason')->nullable()->after('archived_at');

            $table->index(['is_archived', 'expires_at'], 'documents_archived_expiry_index');
            $table->index('archived_at', 'documents_archived_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropIndex('documents_archived_expiry_index');
            $table->dropIndex('documents_archived_at_index');

            $table->dropColumn([
                'expires_at',
                'is_archived',
                'archived_at',
                'archived_reason',
            ]);
        });
    }
};
