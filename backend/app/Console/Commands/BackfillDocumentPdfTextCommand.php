<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\PdfTextExtractor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class BackfillDocumentPdfTextCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'documents:backfill-pdf-text
                            {--chunk=100 : Number of records to process per batch}
                            {--force : Re-extract text even if the document is already indexed}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Extract and backfill searchable PDF text content for existing documents';

    public function __construct(
        private readonly PdfTextExtractor $pdfTextExtractor,
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $chunk = max((int) $this->option('chunk'), 1);
        $force = (bool) $this->option('force');

        $query = Document::query()
            ->whereRaw('LOWER(file_type) = ?', ['pdf'])
            ->orderBy('id');

        if (!$force) {
            $query->whereNull('pdf_text_extracted_at');
        }

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('No PDF documents require backfill.');
            return self::SUCCESS;
        }

        $this->info("Processing {$total} PDF document(s)...");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $processed = 0;

        $query->chunkById($chunk, function ($documents) use (&$processed, $bar): void {
            foreach ($documents as $document) {
                $absolutePath = Storage::disk('local')->path($document->file_path);
                $extractedText = $this->pdfTextExtractor->extractFromPath($absolutePath);

                $document->forceFill([
                    'pdf_text_content' => $extractedText,
                    'pdf_text_extracted_at' => now(),
                ])->save();

                $processed++;
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine();
        $this->info("Backfill completed. Processed {$processed} PDF document(s).");

        return self::SUCCESS;
    }
}
