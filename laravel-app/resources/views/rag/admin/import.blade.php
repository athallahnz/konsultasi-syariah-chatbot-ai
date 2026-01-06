@extends('layouts.app')

@section('title', 'Import Knowledge Base')

@section('content')
    <div class="container py-4">
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
            <div>
                <div class="page-title h4 mb-1">Import Knowledge Base</div>
                <div class="small muted-hint">Upload Excel untuk mengisi <code>qa_documents</code> dan <code>qa_chunks</code>
                    di FastAPI.</div>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <a class="btn btn-outline-secondary" href="{{ route('chat.index') }}">
                    <i class="bi bi-arrow-left me-1"></i> Kembali ke Chat
                </a>
                <a href="{{ route('rag.admin.template') }}" class="btn btn-success">
                    <i class="bi bi-download me-1"></i>
                    Download Template Excel
                </a>
            </div>
        </div>

        <div class="card card-soft">
            <div class="card-header">
                <div class="fw-semibold">Import Excel Knowledge Base</div>
                <small class="text-muted">Pastikan format kolom sesuai template yang Anda gunakan.</small>

            </div>

            <div class="card-body">
                @if (session('success'))
                    <div class="alert alert-success mb-3">{{ session('success') }}</div>
                @endif

                @if (session('error'))
                    <div class="alert alert-danger mb-3">
                        <div class="fw-semibold">{{ session('error') }}</div>
                        @if (session('detail'))
                            <pre class="mb-0 mt-2 small">{{ is_string(session('detail')) ? session('detail') : json_encode(session('detail'), JSON_PRETTY_PRINT) }}</pre>
                        @endif
                    </div>
                @endif

                <form method="POST" action="{{ route('rag.admin.import.preview') }}" enctype="multipart/form-data"
                    class="row g-3">
                    @csrf

                    <div class="col-lg-6">
                        <label class="form-label">File Excel (.xlsx)</label>
                        <input type="file" name="file" class="form-control @error('file') is-invalid @enderror"
                            required>
                        @error('file')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text">Ukuran maksimal mengikuti limit server.</div>
                    </div>

                    <div class="col-lg-6">
                        <label class="form-label">Mode</label>
                        <select name="mode" class="form-select @error('mode') is-invalid @enderror" required>
                            <option value="upsert" selected>Upsert (update/insert)</option>
                            <option value="rebuild">Rebuild (hapus semua, lalu isi ulang)</option>
                        </select>
                        @error('mode')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text">
                            Gunakan <b>Rebuild</b> jika mengganti embedding model atau ingin reset total.
                        </div>
                    </div>

                    <div class="col-12 d-flex flex-wrap gap-2 mt-4">
                        <button class="btn btn-primary" type="submit">
                            <i class="bi bi-upload me-1"></i> Upload & Proses
                        </button>
                    </div>
                </form>
                @if (session('preview') && session('import_job_id'))
                    <hr class="my-4">

                    <div class="fw-semibold mb-2">Preview Excel</div>

                    @php($p = session('preview'))

                    @foreach ($p['sheets'] as $s)
                        <div class="mb-3 p-3 border rounded">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="fw-semibold">Sheet: {{ $s['title'] }}</div>
                                @if ($s['valid'])
                                    <span class="badge bg-success">Valid</span>
                                @else
                                    <span class="badge bg-danger">Tidak valid</span>
                                @endif
                            </div>

                            @if (!$s['valid'])
                                <div class="small text-danger mt-2">
                                    Kolom wajib kurang: {{ implode(', ', $s['missing']) }}
                                </div>
                            @else
                                <div class="table-responsive mt-2">
                                    <table class="table table-sm table-striped align-middle">
                                        <thead>
                                            <tr>
                                                <th style="width:90px">id</th>
                                                <th>question</th>
                                                <th>answer</th>
                                                <th style="width:180px">ustadz</th>
                                                <th style="width:140px">category</th>
                                                <th style="width:160px">tags</th>
                                                <th>url</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($s['previewRows'] as $r)
                                                <tr>
                                                    <td>{{ $r['id'] }}</td>
                                                    <td class="small">
                                                        {{ \Illuminate\Support\Str::limit((string) $r['question'], 80) }}
                                                    </td>
                                                    <td class="small">
                                                        {{ \Illuminate\Support\Str::limit((string) $r['answer'], 90) }}
                                                    </td>
                                                    <td class="small">{{ $r['ustadz'] }}</td>
                                                    <td class="small">{{ $r['category'] }}</td>
                                                    <td class="small">{{ $r['tags'] }}</td>
                                                    <td class="small">
                                                        {{ \Illuminate\Support\Str::limit((string) $r['url'], 60) }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    @endforeach

                    <div class="d-flex flex-wrap gap-2 align-items-center mt-3">
                        <button id="startImportBtn" class="btn btn-success" type="button">
                            <i class="bi bi-play-circle me-1"></i> Mulai Import
                        </button>
                        <button id="cancelImportBtn" class="btn btn-outline-danger" type="button" disabled>
                            <i class="bi bi-x-circle me-1"></i> Batalkan Import
                        </button>

                        <span class="small text-muted">Import berjalan di background (tidak akan timeout).</span>
                    </div>

                    <div class="mt-3" id="progressWrap" style="display:none;">
                        <div class="d-flex justify-content-between">
                            <div class="fw-semibold">Progress Import</div>
                            <div class="small text-muted" id="progressText">0%</div>
                        </div>
                        <div class="progress mt-2" style="height: 14px;">
                            <div id="progressBar" class="progress-bar" role="progressbar" style="width:0%"></div>
                        </div>
                        <div class="small text-muted mt-2" id="progressMsg">Menunggu...</div>

                        <pre class="pretty-json small mt-3" id="progressResult" style="display:none;"></pre>
                    </div>

                    <script>
                        const importJobId = @json(session('import_job_id'));

                        const startBtn = document.getElementById('startImportBtn');
                        const wrap = document.getElementById('progressWrap');
                        const bar = document.getElementById('progressBar');
                        const text = document.getElementById('progressText');
                        const msg = document.getElementById('progressMsg');
                        const resultEl = document.getElementById('progressResult');
                        const cancelBtn = document.getElementById('cancelImportBtn');

                        let polling = false;
                        let pollTimer = null;

                        /* =========================
                           SweetAlert Helpers
                        ========================= */
                        function swalOk(title, text) {
                            return Swal.fire({
                                icon: 'success',
                                title: title,
                                text: text,
                                confirmButtonColor: '#198754',
                                confirmButtonText: 'OK'
                            });
                        }

                        function swalErr(title, text) {
                            return Swal.fire({
                                icon: 'error',
                                title: title,
                                text: text,
                                confirmButtonColor: '#dc3545',
                                confirmButtonText: 'Tutup'
                            });
                        }

                        function swalConfirmCancel() {
                            return Swal.fire({
                                icon: 'warning',
                                title: 'Batalkan Import?',
                                text: 'Proses import akan dihentikan.',
                                showCancelButton: true,
                                confirmButtonColor: '#dc3545',
                                cancelButtonColor: '#6c757d',
                                confirmButtonText: 'Ya, Batalkan',
                                cancelButtonText: 'Tidak'
                            });
                        }

                        /* =========================
                           Polling Status
                        ========================= */
                        async function pollStatus() {
                            if (!polling) return;

                            const res = await fetch("{{ url('/rag/admin/import/status') }}/" + importJobId, {
                                headers: {
                                    'Accept': 'application/json'
                                }
                            });

                            const data = await res.json();
                            if (!data.ok) return;

                            const p = Number(data.progress ?? 0);
                            bar.style.width = p + '%';
                            text.innerText = p + '%';
                            msg.innerText = data.message || data.status;

                            if (['success', 'failed', 'cancelled'].includes(data.status)) {
                                polling = false;
                                if (pollTimer) clearTimeout(pollTimer);

                                startBtn.disabled = false;
                                cancelBtn.disabled = true;

                                if (data.result) {
                                    resultEl.style.display = 'block';
                                    resultEl.innerText = JSON.stringify(data.result, null, 2);
                                }

                                if (data.status === 'success') {
                                    await swalOk('Import Berhasil', 'Knowledge base berhasil diimport.');
                                    location.reload();
                                    return;
                                }

                                if (data.status === 'cancelled') {
                                    await swalErr('Import Dibatalkan', 'Proses import dihentikan.');
                                    location.reload();
                                    return;
                                }

                                await swalErr('Import Gagal', 'Silakan cek detail error pada hasil import.');
                                return;
                            }

                            pollTimer = setTimeout(pollStatus, 2000);
                        }

                        /* =========================
                           Start Import
                        ========================= */
                        startBtn?.addEventListener('click', async () => {
                            startBtn.disabled = true;
                            wrap.style.display = 'block';
                            msg.innerText = 'Mengirim job...';

                            const res = await fetch("{{ route('rag.admin.import.start') }}", {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': "{{ csrf_token() }}",
                                },
                                body: JSON.stringify({
                                    import_job_id: importJobId
                                })
                            });

                            const j = await res.json();

                            if (!res.ok || !j.ok) {
                                startBtn.disabled = false;
                                msg.innerText = j.message || 'Gagal memulai import.';
                                await swalErr('Tidak Bisa Memulai Import', j.message || 'Gagal memulai import.');
                                return;
                            }

                            cancelBtn.disabled = false;
                            msg.innerText = 'Import berjalan...';

                            polling = true;
                            pollStatus();
                        });

                        /* =========================
                           Cancel Import
                        ========================= */
                        cancelBtn?.addEventListener('click', async () => {
                            const confirm = await swalConfirmCancel();
                            if (!confirm.isConfirmed) return;

                            cancelBtn.disabled = true;
                            msg.innerText = 'Mengirim permintaan pembatalan...';

                            await fetch("{{ route('rag.admin.import.cancel') }}", {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': "{{ csrf_token() }}",
                                },
                                body: JSON.stringify({
                                    import_job_id: importJobId
                                })
                            });
                        });
                    </script>
                @endif

                @if (session('result'))
                    <hr class="my-4">
                    <div class="fw-semibold mb-2">Hasil Import</div>
                    <pre class="pretty-json small">{{ json_encode(session('result'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                @endif
            </div>
        </div>
    </div>
@endsection
