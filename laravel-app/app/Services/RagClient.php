<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class RagClient
{
    public function chat(
        string $sessionId,
        string $question,
        ?int $userId = null,
        int $topK = 15,
        float $minScore = 0.40
    ): array {
        $baseUrl = rtrim((string) config('services.rag.base_url'), '/');
        $apiKey = (string) config('services.rag.api_key');

        $payload = [
            'session_id' => $sessionId,
            'user_id' => $userId,
            'question' => $question,
            'top_k' => $topK,
            'min_score' => $minScore,
        ];

        try {
            $resp = Http::acceptJson()
                ->connectTimeout(10)
                ->timeout(120)          // ⬅️ jangan < 60
                ->retry(1, 300)
                ->withToken($apiKey)
                ->post("{$baseUrl}/v1/chat", $payload);

            if (!$resp->successful()) {
                return [
                    'ok' => false,
                    'status' => $resp->status(),
                    'error' => $resp->json('detail') ?? $resp->body(),
                ];
            }

            return [
                'ok' => true,
                'data' => $resp->json(),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 0,
                'error' => 'Failed to reach RAG service: ' . $e->getMessage(),
            ];
        }
    }

    public function health(): array
    {
        $baseUrl = rtrim((string) config('services.rag.base_url'), '/');

        try {
            $resp = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(8)
                ->get("{$baseUrl}/health");

            return [
                'ok' => $resp->successful(),
                'status' => $resp->status(),
                'data' => $resp->json(),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 0,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function importExcel(\Illuminate\Http\UploadedFile $file, string $mode = 'upsert'): array
    {
        $baseUrl = rtrim((string) config('services.rag.base_url'), '/');
        $apiKey = (string) config('services.rag.api_key');

        try {
            $resp = Http::acceptJson()
                ->connectTimeout(10)
                ->timeout(300)              // import + embedding bisa lama
                ->retry(1, 500)
                ->withToken($apiKey)
                ->attach(
                    'file',
                    file_get_contents($file->getRealPath()),
                    $file->getClientOriginalName()
                )
                ->post($baseUrl . '/v1/index/import-excel', [
                    'mode' => $mode,        // upsert | rebuild
                ]);

            if (!$resp->successful()) {
                return [
                    'ok' => false,
                    'status' => $resp->status(),
                    'error' => $resp->json('detail') ?? $resp->body(),
                ];
            }

            return [
                'ok' => true,
                'data' => $resp->json(),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 0,
                'error' => 'Failed to reach RAG service: ' . $e->getMessage(),
            ];
        }
    }

}
