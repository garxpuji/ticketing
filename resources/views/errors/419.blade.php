<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>419 - Sesi Kedaluwarsa | Gayuhnet Central Ticketing</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="min-h-dvh flex items-center justify-center p-4">
    <main class="max-w-md w-full gn-surface p-6 sm:p-8 text-center space-y-5 relative overflow-hidden">
        <div class="absolute inset-x-0 top-0 h-1" style="background-color: var(--gn-orange);" aria-hidden="true"></div>
        <div class="w-14 h-14 rounded-xl gn-status-pending flex items-center justify-center mx-auto text-2xl">
            <i class="fa-solid fa-hourglass-end" aria-hidden="true"></i>
        </div>
        <div>
            <p class="text-xs font-mono font-bold gn-muted">Error 419</p>
            <h1 class="gn-page-title mt-1">Sesi Kedaluwarsa</h1>
            <p class="text-xs sm:text-sm gn-muted mt-2 leading-relaxed">
                Halaman terbuka terlalu lama sehingga token keamanan berakhir. Muat ulang halaman atau masuk kembali.
            </p>
        </div>
        <div class="pt-1 flex flex-col sm:flex-row gap-2.5 justify-center">
            <button type="button" onclick="location.reload()" class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary">
                Muat Ulang Halaman
            </button>
            <a href="{{ route('login') }}" class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                Halaman Masuk
            </a>
        </div>
    </main>
</body>
</html>
