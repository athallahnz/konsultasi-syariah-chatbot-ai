<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('title', config('app.name'))</title>

    {{-- Bootstrap 5 CSS --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    {{-- Bootstrap Icons --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    {{-- CSRF --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="stylesheet" href="{{ asset('css/style.css') }}">

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    @stack('styles')

</head>

<body class="d-flex flex-column min-vh-100">

    <nav class="navbar navbar-expand-lg navbar-floating">
        <div class="container-fluid px-0">

            {{-- BRAND HIJAU: konsultasisyariah.net --}}
            <a class="brand-green-pill brand-text-only" href="{{ url('/') }}">
                konsultasisyariah.net
            </a>

            <button class="navbar-toggler border-0 ms-2" type="button" data-bs-toggle="collapse"
                data-bs-target="#navbarMain">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navbarMain">

                {{-- MENU UTAMA --}}
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0">
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('embed.kirim') ? 'active' : '' }}"
                            href="{{ route('embed.kirim') }}">
                            Kirim Konsultasi
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('embed.tentang') ? 'active' : '' }}"
                            href="{{ route('embed.tentang') }}">
                            Tentang Kami
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('embed.kontak') ? 'active' : '' }}"
                            href="{{ route('embed.kontak') }}">
                            Kontak
                        </a>
                    </li>
                </ul>

                {{-- RIGHT ACTIONS --}}
                <div class="d-flex gap-2 align-items-center">

                    {{-- IMPORT KB (ICON ONLY) --}}
                    <a href="{{ url('/admin') }}" class="nav-icon-btn" title="Import Knowledge Base">
                        <i class="bi bi-cloud-arrow-up fs-5"></i>
                    </a>

                    @guest
                        <a href="#" class="btn btn-brown">Login</a>
                        <a href="#" class="btn btn-brown-outline">Register</a>
                    @else
                        <div class="dropdown">
                            <button class="btn btn-brown dropdown-toggle" data-bs-toggle="dropdown">
                                <i class="bi bi-person-circle me-1"></i> {{ Auth::user()->name }}
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                                <li>
                                    <a class="dropdown-item" href="{{ url('/dashboard') }}">
                                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                                    </a>
                                </li>
                                <li>
                                    <hr class="dropdown-divider">
                                </li>
                                <li>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button class="dropdown-item" type="submit">
                                            <i class="bi bi-box-arrow-right me-1"></i> Logout
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    @endguest
                </div>
            </div>
        </div>
    </nav>

    {{-- MAIN CONTENT --}}
    <main class="flex-fill page-top-space">
        <div class="page-container">
            @yield('content')
        </div>
    </main>

    {{-- FOOTER --}}
    <footer class="footer-soft mt-auto">
        <div class="container py-3 text-center small text-muted">
            © {{ date('Y') }} {{ config('app.name') }} · Powered by AnzArt Studio
        </div>
    </footer>

    {{-- Bootstrap JS --}}
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    @stack('scripts')
</body>

</html>
