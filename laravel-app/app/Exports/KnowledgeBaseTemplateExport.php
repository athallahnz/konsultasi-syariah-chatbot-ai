<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use App\Exports\Sheets\KnowledgeBaseTemplateSheet;

class KnowledgeBaseTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        // Nama sheet = kategori (sesuai kebiasaan data konsultasisyariah)
        $categories = [
            'Aqidah',
            'Al-Quran',
            'Hadits',
            'Thaharah',
            'Sholat',
            'Puasa',
            'Zakat',
            'Haji & Umrah',
            'Makanan & Sembelihan',
            'Dzikir & Doa',
            'Fiqih Muamalah',
            'Pernikahan & Keluarga',
            'Waris',
            'Akhlaq',
            'Dakwah',
            'Lain-lain',
        ];

        return array_map(fn ($cat) => new KnowledgeBaseTemplateSheet($cat), $categories);
    }
}
