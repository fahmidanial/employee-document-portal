<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('file_name');
            $table->string('file_path');
            $table->string('file_type'); // pdf, docx, etc
            $table->unsignedBigInteger('file_size'); // in bytes
            $table->foreignId('category_id')->constrained('document_categories');
            $table->foreignId('department_id')->constrained('departments');
            $table->foreignId('uploaded_by')->constrained('users');
            $table->enum('access_level', ['public', 'department', 'private']);
            $table->bigInteger('download_count')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
