<?php

namespace App\Http\Controllers;

use App\Models\UnansweredQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RagChatController extends Controller
{
    public function index(Request $request)
    {
        if (!$request->session()->has('rag_session_id')) {
            $request->session()->put('rag_session_id', (string) Str::uuid());
        }

        return view('chat.index', [
            'ragSessionId' => $request->session()->get('rag_session_id'),
        ]);
    }

    public function ask(Request $request)
    {
        // ⬅️ PENTING: cegah timeout PHP 60 detik
        set_time_limit(180);

        $validated = $request->validate([
            'question' => ['required', 'string', 'max:4000'],
            'top_k' => ['nullable', 'integer', 'min:1', 'max:50'],
            'min_score' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'session_id' => ['nullable', 'string', 'max:120'],
        ]);

        $sessionId = $validated['session_id']
            ?? $request->session()->get('rag_session_id')
            ?? (string) Str::uuid();

        $request->session()->put('rag_session_id', $sessionId);

        $payload = [
            'session_id' => $sessionId,
            'user_id' => auth()->id(),
            'question' => $validated['question'],
            'top_k' => $validated['top_k'] ?? 15,
            'min_score' => $validated['min_score'] ?? 0.40,
        ];

        $baseUrl = rtrim((string) config('services.rag.base_url'), '/');
        $apiKey = (string) config('services.rag.api_key');

        try {
            $resp = Http::acceptJson()
                ->connectTimeout(10)
                ->timeout(120)                 // ⬅️ lebih besar dari LLM latency
                ->retry(1, 300)
                ->withToken($apiKey)           // Authorization: Bearer <key>
                ->post("{$baseUrl}/v1/chat", $payload);

            if (!$resp->successful()) {
                return response()->json([
                    'ok' => false,
                    'status' => $resp->status(),
                    'error' => $resp->json('detail') ?? $resp->body(),
                ], 502);
            }

            $data = $resp->json();

            // Simpan backlog jika abstain
            if (!empty($data['abstain'])) {
                $debug = $data['debug'] ?? [];

                UnansweredQuestion::create([
                    'user_id' => auth()->id(),
                    'session_id' => $sessionId,
                    'question' => $validated['question'],
                    'abstain' => true,
                    'reason' => $debug['reason'] ?? null,
                    'best_score' => isset($debug['best_score'])
                        ? (float) $debug['best_score']
                        : null,
                    'status' => 'new',
                ]);
            }

            // Jangan kirim debug ke UI publik
            unset($data['debug']);

            return response()->json([
                'ok' => true,
                'data' => $data,
                'session_id' => $sessionId,
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => 'Failed to reach RAG service',
                'detail' => $e->getMessage(),
            ], 502);
        }
    }
}
