<?php

namespace App\Exports\Sheets;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class KnowledgeBaseTemplateSheet implements FromArray, WithTitle, WithHeadings, WithColumnWidths, WithStyles
{
    public function __construct(private string $category)
    {
    }

    public function title(): string
    {
        // Title sheet max 31 char (aturan Excel)
        return mb_substr($this->category, 0, 31);
    }

    public function headings(): array
    {
        // WAJIB sesuai FastAPI REQUIRED_COLS
        return ['id', 'question', 'answer', 'ustadz', 'category', 'tags', 'url'];
    }

    public function array(): array
    {
        // Contoh baris (bantu user paham format)
        // id: bebas (unik per sheet juga boleh), category bisa diisi sama dengan nama sheet
        return [
            [
                '1',
                'Contoh: Apakah membaca basmalah di awal Surat At-Taubah?',
                'Surat At-Taubah tidak diawali basmalah. Jika mulai membaca dari tengah surat, cukup ta’awudz menurut sebagian penjelasan ulama; basmalah tidak dibaca khusus di awal surat itu.',
                'Contoh Ustadz',
                $this->category,
                'quran,tilawah,adab',
                'https://konsultasisyariah.net/',
            ],
            [
                '2',
                'Contoh: Apakah hadits “Laa ilaaha illallah 70.000 kali” shahih?',
                'Hadits tersebut tidak shahih menurut penjelasan pada rujukan terkait; ada dzikir shahih lain seperti riwayat Muslim tentang dzikir 100 kali.',
                'Contoh Ustadz',
                $this->category,
                'hadits,dzikir,tauhid',
                'https://konsultasisyariah.net/',
            ],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 10,  // id
            'B' => 55,  // question
            'C' => 80,  // answer
            'D' => 28,  // ustadz
            'E' => 18,  // category
            'F' => 26,  // tags
            'G' => 55,  // url
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // Styling ringan tapi profesional
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);
        $sheet->freezePane('A2');

        // Wrap text untuk question & answer & url
        $sheet->getStyle('B:C')->getAlignment()->setWrapText(true);
        $sheet->getStyle('G:G')->getAlignment()->setWrapText(true);

        // Vertical align top biar rapi
        $sheet->getStyle('A:G')->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);

        return [];
    }
}
