<?php

namespace App\Http\Controllers;

use App\Jobs\RagImportExcelJob;
use App\Models\RagImportJob;
use App\Services\RagExcelInspector;
use App\Exports\KnowledgeBaseTemplateExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class RagAdminController extends Controller
{
    public function showImport()
    {
        return view('rag.admin.import');
    }

    public function preview(Request $request, RagExcelInspector $inspector)
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
            'mode' => ['required', 'in:upsert,rebuild'],
        ]);

        // ✅ Bersihkan preview queued lama milik user (biar tidak menumpuk)
        $oldQueued = RagImportJob::where('user_id', auth()->id())
            ->where('status', 'queued')
            ->get();

        foreach ($oldQueued as $oj) {
            if (!empty($oj->file_path)) {
                Storage::delete($oj->file_path);
            }
            $oj->delete();
        }

        // simpan file excel sementara
        $file = $validated['file'];
        $path = $file->store('rag-imports');

        // inspect & preview
        $info = $inspector->inspect(Storage::path($path), previewRows: 8);

        if (!$info['anyValid']) {
            Storage::delete($path);
            return back()
                ->with('error', 'Template Excel tidak valid. Kolom wajib tidak ditemukan pada sheet manapun.')
                ->with('detail', $info);
        }

        // simpan record job (belum jalan import)
        $job = RagImportJob::create([
            'id' => (string) Str::uuid(),
            'user_id' => auth()->id(),
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mode' => $validated['mode'],
            'status' => 'queued',
            'progress' => 0,
            'cancel_requested' => false,
            'message' => 'Siap untuk import.',
            'result' => null,
        ]);

        return back()
            ->with('preview', $info)
            ->with('import_job_id', $job->id)
            ->with('success', 'File valid. Silakan cek preview lalu klik “Mulai Import”.');
    }

    public function startImport(Request $request)
    {
        $request->validate([
            'import_job_id' => ['required', 'uuid'],
        ]);

        $job = RagImportJob::findOrFail($request->import_job_id);

        if ($job->user_id && auth()->id() && $job->user_id !== auth()->id()) {
            abort(403);
        }

        // ✅ Auto-fail job running yang stale (mis. worker mati)
        RagImportJob::where('user_id', auth()->id())
            ->where('status', 'running')
            ->where('cancel_requested', false)
            ->where('updated_at', '<', now()->subMinutes(10))
            ->update([
                'status' => 'failed',
                'progress' => 100,
                'message' => 'Auto-failed: job stale (worker berhenti).',
            ]);

        // ✅ LOCK per-user: hanya blok jika user ini ada job running
        $exists = RagImportJob::where('user_id', auth()->id())
            ->where('status', 'running')
            ->where('cancel_requested', false)
            ->exists();

        if ($exists) {
            return response()->json([
                'ok' => false,
                'message' => 'Masih ada proses import yang berjalan. Silakan tunggu selesai atau batalkan terlebih dahulu.',
            ], 409);
        }

        // hanya boleh start jika status queued
        if ($job->status !== 'queued') {
            return response()->json([
                'ok' => false,
                'message' => 'Job ini sudah pernah dijalankan / tidak dalam status queued.',
            ], 409);
        }

        // opsional: update message agar UI jelas
        $job->update([
            'message' => 'Job dikirim ke queue, menunggu worker...',
        ]);

        RagImportExcelJob::dispatch($job->id);

        return response()->json([
            'ok' => true,
            'job_id' => $job->id,
        ]);
    }

    public function cancel(Request $request)
    {
        $request->validate([
            'import_job_id' => ['required', 'uuid'],
        ]);

        $job = RagImportJob::findOrFail($request->import_job_id);

        if ($job->user_id && auth()->id() && $job->user_id !== auth()->id()) {
            abort(403);
        }

        if (in_array($job->status, ['success', 'failed', 'cancelled'], true)) {
            return response()->json([
                'ok' => true,
                'message' => 'Job sudah selesai.',
                'status' => $job->status,
            ]);
        }

        $job->update([
            'cancel_requested' => true,
            'message' => 'Membatalkan import... (menunggu batch selesai)',
        ]);

        return response()->json([
            'ok' => true,
            'message' => 'Permintaan pembatalan diterima.',
        ]);
    }

    public function status(string $id)
    {
        $job = RagImportJob::findOrFail($id);

        if ($job->user_id && auth()->id() && $job->user_id !== auth()->id()) {
            abort(403);
        }

        return response()->json([
            'ok' => true,
            'status' => $job->status,
            'progress' => (int) $job->progress,
            'message' => $job->message,
            'result' => $job->result,
        ]);
    }

    public function downloadTemplate()
    {
        return Excel::download(new KnowledgeBaseTemplateExport(), 'template_knowledge_base.xlsx');
    }
}
