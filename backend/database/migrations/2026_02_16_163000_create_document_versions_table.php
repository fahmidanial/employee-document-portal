<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('file_name');
            $table->string('file_path');
            $table->string('file_type');
            $table->unsignedBigInteger('file_size');
            $table->longText('pdf_text_content')->nullable();
            $table->timestamp('pdf_text_extracted_at')->nullable();
            $table->text('change_notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['document_id', 'version_number']);
            $table->index(['document_id', 'created_at']);
        });

        DB::table('documents')
            ->select([
                'id',
                'file_name',
                'file_path',
                'file_type',
                'file_size',
                'pdf_text_content',
                'pdf_text_extracted_at',
                'uploaded_by',
                'created_at',
                'updated_at',
            ])
            ->orderBy('id')
            ->chunkById(200, function ($documents): void {
                $rows = [];

                foreach ($documents as $document) {
                    $rows[] = [
                        'document_id' => $document->id,
                        'version_number' => 1,
                        'file_name' => $document->file_name,
                        'file_path' => $document->file_path,
                        'file_type' => $document->file_type,
                        'file_size' => $document->file_size,
                        'pdf_text_content' => $document->pdf_text_content,
                        'pdf_text_extracted_at' => $document->pdf_text_extracted_at,
                        'change_notes' => 'Initial version',
                        'uploaded_by' => $document->uploaded_by,
                        'created_at' => $document->created_at,
                        'updated_at' => $document->updated_at,
                    ];
                }

                if (count($rows) > 0) {
                    DB::table('document_versions')->insert($rows);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_versions');
    }
};
