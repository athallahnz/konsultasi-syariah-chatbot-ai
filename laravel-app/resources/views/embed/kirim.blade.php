@extends('layouts.app')
@section('title', 'Kirim Konsultasi')

@push('styles')
    <style>
        /* Pastikan area konten bisa full screen meskipun memakai layout */
        html,
        body {
            height: 100%;
        }

        /* Wrapper full screen */
        .iframe-wrap {
            position: fixed;
            inset: 0;
            width: 100vw;
            height: 100vh;
            background: #fff;
            z-index: 1;
        }

        .iframe-wrap iframe {
            width: 100%;
            height: 100%;
            border: 0;
        }

        /* Floating ChatBot – Circle Green */
        .chatbot-fab {
            position: fixed;
            right: 18px;
            bottom: 18px;
            z-index: 9999;

            width: 56px;
            height: 56px;
            border-radius: 50%;

            display: flex;
            align-items: center;
            justify-content: center;

            background: #0f9d58;
            /* hijau konsultasisyariah */
            color: #fff;
            text-decoration: none;

            box-shadow: 0 12px 26px rgba(15, 157, 88, 0.35);
            border: none;

            transition: transform .18s ease, box-shadow .18s ease, opacity .18s ease;
        }

        .chatbot-fab:hover {
            transform: translateY(-3px) scale(1.03);
            box-shadow: 0 18px 36px rgba(15, 157, 88, 0.45);
            opacity: 0.95;
        }

        .chatbot-fab:active {
            transform: scale(0.96);
        }

        /* Icon size */
        .chatbot-icon {
            width: 26px;
            height: 26px;
            display: block;
        }


        /* * OPTIONAL:
                             * Jika layout.app punya navbar fixed/topbar yang menutup iframe,
                             * Anda bisa beri padding-top sesuai tinggi navbar.
                             * Contoh:
                             * */
        .iframe-wrap {
            top: 24px;
            height: calc(100vh - 24px);
        }

        @keyframes chatbot-pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(15, 157, 88, 0.45);
            }

            70% {
                box-shadow: 0 0 0 14px rgba(15, 157, 88, 0);
            }

            100% {
                box-shadow: 0 0 0 0 rgba(15, 157, 88, 0);
            }
        }

        .chatbot-fab {
            animation: chatbot-pulse 3.2s infinite;
        }
    </style>
@endpush

@section('content')
    <div class="iframe-wrap">
        <iframe src="https://konsultasisyariah.net/konsultasi/kirim/" title="Kirim Konsultasi" loading="lazy"
            referrerpolicy="no-referrer-when-downgrade" allow="fullscreen; clipboard-read; clipboard-write"></iframe>
    </div>

    <a href="{{ url('/chat') }}" class="chatbot-fab" aria-label="Buka ChatBot">
        <svg class="chatbot-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path
                d="M7 8h10M7 12h6M21 12c0 4.418-4.03 8-9 8a10.8 10.8 0 0 1-3.6-.61L3 20l1.42-4.02A7.26 7.26 0 0 1 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"
                stroke="white" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
    </a>

@endsection

@push('scripts')
    <script>
        // Auto-detect tinggi navbar & footer supaya iframe pas
        (function() {
            const nav = document.querySelector('nav.navbar');
            const footer = document.querySelector('footer');
            const navH = nav ? Math.ceil(nav.getBoundingClientRect().height) : 0;
            const footH = footer ? Math.ceil(footer.getBoundingClientRect().height) : 0;
            document.documentElement.style.setProperty('--nav-h', navH + 'px');
            document.documentElement.style.setProperty('--footer-h', footH + 'px');
        })();
    </script>
@endpush
