@extends('layouts.app')

@section('title', 'Chat Konsultasi')

@section('content')
    <div class="container py-4">
        <div class="mb-3">
            <div class="chat-title h4 mb-1">Chat Konsultasi Syariah</div>
            <div class="small text-muted">
                Jawaban berbasis database rujukan. Jika belum ada rujukan, sistem akan menolak dengan aman.
            </div>
        </div>

        <div class="card card-chat">
            <div class="chat-box" id="chatBox">
                <div class="text-muted small">Silakan ketik pertanyaan Anda.</div>
            </div>

            <div class="chat-footer">
                <form id="chatForm" class="d-flex gap-1 align-items-center">
                    @csrf
                    <input type="hidden" id="session_id" value="{{ $ragSessionId }}">
                    <input type="text" class="form-control input-pill" id="question"
                        placeholder="Contoh: Apa itu Al-Qur'an dan Hadist?" autocomplete="off">
                    <button class="btn btn-primary btn-send" id="sendBtn" type="submit" aria-label="Kirim">
                        <i class="bi bi-send"></i>
                        <span class="btn-send-text">Kirim</span>
                    </button>

                </form>
                <div class="small text-muted mt-2">
                    Tips: gunakan pertanyaan spesifik agar rujukan lebih presisi.
                </div>
            </div>
        </div>
    </div>

    <script>
        const chatBox = document.getElementById('chatBox');
        const form = document.getElementById('chatForm');
        const input = document.getElementById('question');
        const sendBtn = document.getElementById('sendBtn');
        const sessionIdEl = document.getElementById('session_id');

        function storageKey() {
            return 'rag_chat_' + (sessionIdEl?.value || 'no-session');
        }

        function loadChat() {
            try {
                const raw = localStorage.getItem(storageKey());
                return raw ? JSON.parse(raw) : {
                    messages: []
                };
            } catch {
                return {
                    messages: []
                };
            }
        }

        function saveChat(chat) {
            localStorage.setItem(storageKey(), JSON.stringify(chat));
        }

        function el(tag, className, text) {
            const e = document.createElement(tag);
            if (className) e.className = className;
            if (text !== undefined) e.innerText = text;
            return e;
        }

        // render-only (tidak menyimpan)
        function renderUser(text) {
            const wrap = el('div', 'mb-3 d-flex justify-content-end');
            wrap.appendChild(el('div', 'bubble bubble-user', text));
            chatBox.appendChild(wrap);
        }

        // render-only (tidak menyimpan)
        function renderBot(text, opts = {}) {
            const wrap = el('div', 'mb-3');
            wrap.appendChild(el('div', 'bubble bubble-bot', text));

            if (opts.abstain) {
                const badgeRow = el('div', 'mt-2 d-flex flex-wrap gap-2 align-items-center');
                badgeRow.appendChild(el('span', 'badge-warn', 'Belum ada rujukan di database'));
                wrap.appendChild(badgeRow);
            }

            if (opts.citations && opts.citations.length) {
                const citeWrap = el('div', 'mt-2 cite-box small');
                citeWrap.appendChild(el('div', 'fw-bold mb-1', 'Rujukan'));

                opts.citations.forEach(c => {
                    const line = el('div', 'd-flex flex-wrap align-items-center gap-2');
                    const ust = c.ustadz ? `Ustadz ${c.ustadz}` : 'Ustadz -';
                    const cat = c.category ? c.category : '-';
                    const score = c.score != null ? Number(c.score).toFixed(2) : null;

                    line.appendChild(el('div', '', `• ${ust} • ${cat}${score ? ' • score ' + score : ''}`));

                    if (c.url) {
                        const a = document.createElement('a');
                        a.href = c.url;
                        a.target = '_blank';
                        a.rel = 'noopener';
                        a.className = 'fw-semibold';
                        a.innerText = 'buka';
                        line.appendChild(a);
                    }

                    citeWrap.appendChild(line);
                });

                wrap.appendChild(citeWrap);
            }

            chatBox.appendChild(wrap);
        }

        // render + simpan
        function appendUser(text) {
            renderUser(text);
            chatBox.scrollTop = chatBox.scrollHeight;

            const chat = loadChat();
            chat.messages.push({
                role: 'user',
                text
            });
            saveChat(chat);
        }

        // render + simpan
        function appendBot(text, opts = {}) {
            renderBot(text, opts);
            chatBox.scrollTop = chatBox.scrollHeight;

            const chat = loadChat();
            chat.messages.push({
                role: 'bot',
                text,
                abstain: !!opts.abstain,
                citations: opts.citations || []
            });
            saveChat(chat);
        }

        async function ask(question) {
            let res, text, json;

            try {
                res = await fetch("{{ route('chat.ask') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': "{{ csrf_token() }}"
                    },
                    body: JSON.stringify({
                        session_id: sessionIdEl.value,
                        question: question,
                    })
                });
            } catch {
                throw new Error('Gagal terhubung ke server');
            }

            text = await res.text();

            try {
                json = JSON.parse(text);
            } catch {
                console.error('Response bukan JSON:', text);
                throw new Error('Respon server tidak valid');
            }

            if (!res.ok) throw new Error(json.message || json.error || 'Terjadi kesalahan server');
            if (json.ok === false) throw new Error(json.message || json.error || 'Request gagal');

            if (json.session_id) sessionIdEl.value = json.session_id;

            return json.data;
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const q = input.value.trim();
            if (!q) return;

            appendUser(q);
            input.value = '';
            sendBtn.disabled = true;

            // placeholder: jangan simpan
            renderBot('Sedang memproses...');
            chatBox.scrollTop = chatBox.scrollHeight;

            try {
                const data = await ask(q);

                // hapus placeholder terakhir
                const last = chatBox.lastElementChild;
                if (last) chatBox.removeChild(last);

                appendBot(data.answer || '(tidak ada jawaban)', {
                    abstain: !!data.abstain,
                    citations: data.citations || []
                });
            } catch (err) {
                const last = chatBox.lastElementChild;
                if (last) chatBox.removeChild(last);

                appendBot('Terjadi kendala: ' + err.message, {
                    abstain: false
                });
            } finally {
                sendBtn.disabled = false;
                input.focus();
            }
        });

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                form.requestSubmit();
            }
        });

        // restore (tidak menyimpan ulang)
        (function restoreChatOnLoad() {
            const chat = loadChat();
            if (!chat.messages.length) return;

            chatBox.innerHTML = '';

            chat.messages.forEach(m => {
                if (m.role === 'user') {
                    renderUser(m.text);
                } else {
                    renderBot(m.text, {
                        abstain: m.abstain,
                        citations: m.citations
                    });
                }
            });

            chatBox.scrollTop = chatBox.scrollHeight;
        })();
    </script>

@endsection
