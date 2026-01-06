<?php

namespace App\Jobs;

use App\Models\RagImportJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

class RagImportExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public string $jobId)
    {
    }

    private function ensureNotCancelled(string $jobId): void
    {
        $fresh = RagImportJob::find($jobId);
        if (!$fresh) {
            throw new \RuntimeException('Job not found');
        }

        if ($fresh->cancel_requested || $fresh->status === 'cancelled') {
            $fresh->update([
                'status' => 'cancelled',
                'progress' => 100,
                'message' => 'Import dibatalkan.',
            ]);

            throw new \RuntimeException('Import cancelled');
        }
    }

    public function handle(): void
    {
        $job = RagImportJob::findOrFail($this->jobId);

        $job->update([
            'status' => 'running',
            'progress' => 1,
            'message' => 'Membaca Excel...',
        ]);

        $base = rtrim((string) config('services.rag.base_url'), '/');
        $key = (string) config('services.rag.api_key');

        $path = Storage::path($job->file_path);
        $spreadsheet = IOFactory::load($path);

        // 1) Hitung total row valid (untuk progress akurat)
        $total = 0;
        $sheetsMeta = [];

        foreach ($spreadsheet->getWorksheetIterator() as $ws) {
            $title = trim($ws->getTitle());
            $highestCol = $ws->getHighestColumn();
            $headerRow = $ws->rangeToArray("A1:{$highestCol}1", null, true, false)[0] ?? [];
            $headers = array_map(fn($h) => strtolower(trim((string) $h)), $headerRow);

            $req = ['id', 'question', 'answer', 'ustadz', 'category', 'tags', 'url'];
            $missing = array_diff($req, $headers);

            if (!empty($missing)) {
                $sheetsMeta[] = ['title' => $title, 'valid' => false];
                continue;
            }

            $map = [];
            foreach ($headers as $idx => $h) {
                if ($h !== '')
                    $map[$h] = $idx;
            }

            $count = 0;
            $maxRow = $ws->getHighestRow();
            for ($r = 2; $r <= $maxRow; $r++) {
                $row = $ws->rangeToArray("A{$r}:{$highestCol}{$r}", null, true, false)[0] ?? [];
                $q = trim((string) ($row[$map['question']] ?? ''));
                $a = trim((string) ($row[$map['answer']] ?? ''));
                if ($q !== '' && $a !== '')
                    $count++;
            }

            $total += $count;
            $sheetsMeta[] = [
                'title' => $title,
                'valid' => true,
                'map' => $map,
                'highestCol' => $highestCol
            ];
        }

        if ($total <= 0) {
            $job->update([
                'status' => 'failed',
                'progress' => 100,
                'message' => 'Tidak ada baris valid untuk diimport.',
                'result' => ['processed' => 0],
            ]);
            return;
        }

        $rebuildFirst = ($job->mode === 'rebuild');

        $processed = 0;
        $batchSize = 8; // ✅ kecilkan biar cancel responsif

        $job->update([
            'progress' => 3,
            'message' => "Mulai import batch (total {$total} data)...",
        ]);

        foreach ($spreadsheet->getWorksheetIterator() as $ws) {
            $this->ensureNotCancelled($job->id);

            $title = trim($ws->getTitle());

            $meta = null;
            foreach ($sheetsMeta as $m) {
                if (($m['title'] ?? null) === $title && ($m['valid'] ?? false) === true) {
                    $meta = $m;
                    break;
                }
            }
            if (!$meta)
                continue;

            $map = $meta['map'];
            $highestCol = $meta['highestCol'];
            $maxRow = $ws->getHighestRow();

            $buffer = [];
            for ($r = 2; $r <= $maxRow; $r++) {
                $this->ensureNotCancelled($job->id);

                $row = $ws->rangeToArray("A{$r}:{$highestCol}{$r}", null, true, false)[0] ?? [];

                $q = trim((string) ($row[$map['question']] ?? ''));
                $a = trim((string) ($row[$map['answer']] ?? ''));

                if ($q === '' || $a === '')
                    continue;

                $buffer[] = [
                    'id' => (string) ($row[$map['id']] ?? ''),
                    'question' => $q,
                    'answer' => $a,
                    'ustadz' => (string) ($row[$map['ustadz']] ?? ''),
                    'category' => (string) ($row[$map['category']] ?? $title),
                    'tags' => (string) ($row[$map['tags']] ?? ''),
                    'url' => (string) ($row[$map['url']] ?? ''),
                    'sheet' => $title,
                ];

                if (count($buffer) >= $batchSize) {
                    $this->sendBatch($base, $key, $buffer, $rebuildFirst, $job);

                    $rebuildFirst = false;
                    $processed += count($buffer);
                    $buffer = [];

                    $this->updateProgress($job, $processed, $total);
                }
            }

            if (!empty($buffer)) {
                $this->sendBatch($base, $key, $buffer, $rebuildFirst, $job);

                $rebuildFirst = false;
                $processed += count($buffer);
                $buffer = [];

                $this->updateProgress($job, $processed, $total);
            }
        }

        // ✅ final check sebelum menutup
        $this->ensureNotCancelled($job->id);

        $job->update([
            'status' => 'success',
            'progress' => 100,
            'message' => "Import selesai. ({$processed}/{$total})",
            'result' => ['processed' => $processed, 'total' => $total],
        ]);
    }

    private function sendBatch(string $base, string $key, array $rows, bool $rebuildFirst, RagImportJob $job): void
    {
        $this->ensureNotCancelled($job->id);

        $resp = Http::acceptJson()
            ->connectTimeout(10)
            ->timeout(600)
            ->withToken($key)
            ->post($base . '/v1/index/import-batch', [
                'mode' => $job->mode,
                'rebuild_first' => $rebuildFirst,
                'rows' => $rows,
            ]);

        if (!$resp->successful()) {
            $job->update([
                'status' => 'failed',
                'progress' => 100,
                'message' => 'Import gagal saat mengirim batch ke RAG service.',
                'result' => [
                    'status' => $resp->status(),
                    'detail' => $resp->json('detail') ?? $resp->body(),
                ],
            ]);

            throw new \RuntimeException('Batch import failed: ' . $resp->status());
        }

        $this->ensureNotCancelled($job->id);
    }

    private function updateProgress(RagImportJob $job, int $processed, int $total): void
    {
        $pct = (int) floor(($processed / max(1, $total)) * 100);
        $pct = max(1, min(99, $pct));

        $job->update([
            'progress' => $pct,
            'message' => "Memproses... ({$processed}/{$total})",
        ]);
    }

    public function failed(\Throwable $e): void
    {
        if ($job = RagImportJob::find($this->jobId)) {
            // kalau dibatalkan, jangan override jadi failed
            if ($job->cancel_requested || $job->status === 'cancelled') {
                $job->update([
                    'status' => 'cancelled',
                    'progress' => 100,
                    'message' => 'Import dibatalkan.',
                ]);
                return;
            }

            $job->update([
                'status' => 'failed',
                'progress' => 100,
                'message' => 'Import gagal (exception).',
                'result' => ['error' => $e->getMessage()],
            ]);
        }
    }
}
