<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\DocumentActivity;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ArchiveExpiredDocumentsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'documents:auto-archive-expired
                            {--chunk=200 : Number of records to process per batch}
                            {--as-of= : Evaluate expiry as of this date (YYYY-MM-DD) for easier testing}
                            {--dry-run : Preview how many documents would be archived without changing data}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Automatically archive documents whose expiry date has passed';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $chunk = max((int) $this->option('chunk'), 1);
        $dryRun = (bool) $this->option('dry-run');
        $asOfInput = $this->option('as-of');

        if ($asOfInput !== null && $asOfInput !== '') {
            try {
                Carbon::setTestNow(Carbon::createFromFormat('Y-m-d', (string) $asOfInput)->endOfDay());
            } catch (\Throwable) {
                $this->error('Invalid --as-of value. Expected format: YYYY-MM-DD.');
                return self::INVALID;
            }
        }

        try {
            $query = Document::query()
                ->notArchived()
                ->expired()
                ->orderBy('id');

            $total = (clone $query)->count();

            if ($total === 0) {
                $this->info('No expired documents require archiving.');
                return self::SUCCESS;
            }

            if ($dryRun) {
                $this->info("Dry run: {$total} expired document(s) would be archived.");
                return self::SUCCESS;
            }

            $this->info("Archiving {$total} expired document(s)...");

            $bar = $this->output->createProgressBar($total);
            $bar->start();

            $processed = 0;

            $query->chunkById($chunk, function ($documents) use (&$processed, $bar): void {
                foreach ($documents as $document) {
                    $archivedAt = now();

                    $document->forceFill([
                        'is_archived' => true,
                        'archived_at' => $archivedAt,
                        'archived_reason' => 'expired',
                    ])->save();

                    DocumentActivity::create([
                        'user_id' => null,
                        'document_id' => $document->id,
                        'action' => 'archived',
                        'metadata' => [
                            'title' => $document->title,
                            'reason' => 'expired',
                            'expires_at' => optional($document->expires_at)?->toDateString(),
                            'archived_by' => 'system',
                        ],
                    ]);

                    $processed++;
                    $bar->advance();
                }
            });

            $bar->finish();
            $this->newLine();
            $this->info("Done. Archived {$processed} document(s).");

            return self::SUCCESS;
        } finally {
            Carbon::setTestNow();
        }
    }
}
