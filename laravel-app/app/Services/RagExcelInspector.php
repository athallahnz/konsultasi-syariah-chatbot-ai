<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;

class RagExcelInspector
{
    // sesuai REQUIRED_COLS FastAPI
    public const REQUIRED = ['id', 'question', 'answer', 'ustadz', 'category', 'tags', 'url'];

    public function inspect(string $filePath, int $previewRows = 8): array
    {
        $spreadsheet = IOFactory::load($filePath);

        $sheets = [];
        foreach ($spreadsheet->getWorksheetIterator() as $ws) {
            $title = trim($ws->getTitle());

            // ambil header row (row 1)
            $highestCol = $ws->getHighestColumn();
            $headerRow = $ws->rangeToArray("A1:{$highestCol}1", null, true, false)[0] ?? [];
            $headers = array_values(array_filter(array_map(fn($h) => strtolower(trim((string) $h)), $headerRow)));

            $missing = array_values(array_diff(self::REQUIRED, $headers));
            $hasRequired = empty($missing);

            // ambil preview rows (row 2..)
            $rows = [];
            if ($hasRequired) {
                $map = [];
                foreach ($headerRow as $idx => $h) {
                    $k = strtolower(trim((string) $h));
                    if ($k !== '')
                        $map[$k] = $idx;
                }

                $maxRow = min($ws->getHighestRow(), 1 + $previewRows);
                for ($r = 2; $r <= $maxRow; $r++) {
                    $row = $ws->rangeToArray("A{$r}:{$highestCol}{$r}", null, true, false)[0] ?? [];
                    $rows[] = [
                        'id' => $row[$map['id']] ?? null,
                        'question' => $row[$map['question']] ?? null,
                        'answer' => $row[$map['answer']] ?? null,
                        'ustadz' => $row[$map['ustadz']] ?? null,
                        'category' => $row[$map['category']] ?? $title,
                        'tags' => $row[$map['tags']] ?? null,
                        'url' => $row[$map['url']] ?? null,
                    ];
                }
            }

            $sheets[] = [
                'title' => $title,
                'headers' => $headers,
                'missing' => $missing,
                'valid' => $hasRequired,
                'previewRows' => $rows,
            ];
        }

        // valid kalau minimal ada 1 sheet valid
        $anyValid = collect($sheets)->contains(fn($s) => $s['valid'] === true);

        return [
            'required' => self::REQUIRED,
            'anyValid' => $anyValid,
            'sheets' => $sheets,
        ];
    }
}
