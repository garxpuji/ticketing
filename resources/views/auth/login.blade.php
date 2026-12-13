<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - Gayuhnet Central Ticketing</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="min-h-dvh flex flex-col justify-between p-4 sm:p-6 transition-colors duration-150">
    <header class="w-full max-w-5xl mx-auto flex items-center justify-between">
        <div class="flex items-center gap-2.5">
            <img src="{{ asset('images/logo.png') }}" alt="Logo Gayuhnet" width="32" height="32" class="w-8 h-8 object-contain">
            <span class="text-sm font-bold tracking-tight">Gayuhnet Central Ticketing</span>
        </div>
        <button type="button"
            onclick="toggleTheme()"
            class="min-w-[44px] min-h-[44px] sm:min-w-[40px] sm:min-h-[40px] flex items-center justify-center gn-btn-secondary"
            title="Ganti tema terang atau gelap"
            aria-label="Ganti tema terang atau gelap">
            <i class="fa-solid fa-moon text-xs block dark:hidden" aria-hidden="true"></i>
            <i class="fa-solid fa-sun text-xs hidden dark:block" style="color: var(--gn-orange);" aria-hidden="true"></i>
        </button>
    </header>

    <main class="w-full max-w-[420px] mx-auto my-8">
        <div class="gn-surface p-6 sm:p-8 relative overflow-hidden">
            <div class="absolute inset-x-0 top-0 h-1" style="background-color: var(--gn-orange);" aria-hidden="true"></div>

            <div class="mb-6">
                <img src="{{ asset('images/logo.png') }}" alt="Gayuhnet" width="48" height="48" fetchpriority="high" class="w-12 h-12 object-contain mb-4">
                <h1 class="gn-page-title">Masuk ke Central Ticketing</h1>
                <p class="text-xs sm:text-sm gn-muted mt-1.5">Gunakan email atau nomor telepon akun operasional Anda.</p>
            </div>

            <div class="grid grid-cols-2 gap-2 mb-5" role="group" aria-label="Pilih metode masuk">
                <button type="button"
                    id="tabEmail"
                    aria-pressed="true"
                    onclick="switchLoginMode('email')"
                    class="period-segment-btn is-active min-h-[44px] sm:min-h-[40px] px-3 py-2 rounded-lg border flex items-center justify-center gap-2 text-xs font-semibold">
                    <i class="fa-solid fa-envelope text-xs" aria-hidden="true"></i>
                    <span>Email</span>
                </button>
                <button type="button"
                    id="tabPhone"
                    aria-pressed="false"
                    onclick="switchLoginMode('phone')"
                    class="period-segment-btn min-h-[44px] sm:min-h-[40px] px-3 py-2 rounded-lg border flex items-center justify-center gap-2 text-xs font-semibold">
                    <i class="fa-solid fa-phone text-xs" aria-hidden="true"></i>
                    <span>Nomor Telepon</span>
                </button>
            </div>

            @if($errors->any())
                <div role="alert" class="mb-5 p-3 rounded-lg border gn-status-danger text-xs font-medium flex items-start gap-2.5" style="border-color: currentColor;">
                    <i class="fa-solid fa-circle-exclamation text-sm mt-0.5 shrink-0" aria-hidden="true"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form action="{{ route('login') }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label for="loginInputField" id="loginInputLabel" class="block text-xs font-semibold mb-1.5">
                        Email atau nomor telepon
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 gn-muted pointer-events-none">
                            <i class="fa-solid fa-user text-xs" id="loginFieldIcon" aria-hidden="true"></i>
                        </span>
                        <input type="text"
                            name="email"
                            id="loginInputField"
                            value="{{ old('email') }}"
                            required
                            autofocus
                            autocomplete="username"
                            class="w-full pl-9 pr-3 py-2.5 min-h-[44px] gn-input text-sm"
                            placeholder="nama@gayuh.net.id">
                    </div>
                </div>

                <div>
                    <label for="passwordInput" class="block text-xs font-semibold mb-1.5">
                        Kata sandi
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 gn-muted pointer-events-none">
                            <i class="fa-solid fa-lock text-xs" aria-hidden="true"></i>
                        </span>
                        <input type="password"
                            name="password"
                            id="passwordInput"
                            required
                            autocomplete="current-password"
                            class="w-full pl-9 pr-11 py-2.5 min-h-[44px] gn-input text-sm"
                            placeholder="Masukkan kata sandi">
                        <button type="button"
                            onclick="togglePasswordVisibility()"
                            id="togglePasswordBtn"
                            class="absolute right-1 top-1/2 -translate-y-1/2 min-w-[40px] min-h-[40px] flex items-center justify-center rounded-md gn-muted"
                            title="Tampilkan kata sandi"
                            aria-label="Tampilkan atau sembunyikan kata sandi">
                            <i class="fa-regular fa-eye text-xs" id="passwordEyeIcon" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <div class="flex items-center gap-2.5 pt-1">
                    <input type="checkbox"
                        name="remember"
                        id="rememberMe"
                        value="1"
                        {{ old('remember') ? 'checked' : '' }}
                        class="w-4 h-4 rounded accent-[#1E2B7A] dark:accent-[#F59B42]">
                    <label for="rememberMe" class="text-xs font-medium gn-muted">
                        Tetap masuk di perangkat ini
                    </label>
                </div>

                <button type="submit"
                    data-loading-text="Memeriksa akun..."
                    class="gn-btn-primary w-full min-h-[46px] py-2.5 px-5 text-sm flex items-center justify-center mt-2">
                    Masuk ke Dashboard
                </button>
            </form>
        </div>
    </main>

    <footer class="w-full max-w-5xl mx-auto text-center text-xs gn-muted">
        &copy; {{ date('Y') }} Gayuhnet Central Ticketing.
    </footer>

    <script>
        function toggleTheme() {
            if (document.documentElement.classList.contains('dark')) {
                document.documentElement.classList.remove('dark');
                localStorage.setItem('theme', 'light');
            } else {
                document.documentElement.classList.add('dark');
                localStorage.setItem('theme', 'dark');
            }
        }

        function togglePasswordVisibility() {
            const passwordInput = document.getElementById('passwordInput');
            const eyeIcon = document.getElementById('passwordEyeIcon');
            const toggleBtn = document.getElementById('togglePasswordBtn');
            if (!passwordInput || !eyeIcon) return;

            const show = passwordInput.type === 'password';
            passwordInput.type = show ? 'text' : 'password';
            eyeIcon.classList.toggle('fa-eye', !show);
            eyeIcon.classList.toggle('fa-eye-slash', show);
            toggleBtn.setAttribute('title', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        }

        function switchLoginMode(mode) {
            const tabEmail = document.getElementById('tabEmail');
            const tabPhone = document.getElementById('tabPhone');
            const inputLabel = document.getElementById('loginInputLabel');
            const inputField = document.getElementById('loginInputField');
            const fieldIcon = document.getElementById('loginFieldIcon');

            const isPhone = mode === 'phone';
            tabPhone.classList.toggle('is-active', isPhone);
            tabEmail.classList.toggle('is-active', !isPhone);
            tabPhone.setAttribute('aria-pressed', isPhone ? 'true' : 'false');
            tabEmail.setAttribute('aria-pressed', isPhone ? 'false' : 'true');

            inputLabel.textContent = isPhone ? 'Nomor telepon' : 'Email atau nomor telepon';
            inputField.placeholder = isPhone ? '08xxxxxxxxxx' : 'nama@gayuh.net.id';
            inputField.type = isPhone ? 'tel' : 'text';
            fieldIcon.className = isPhone ? 'fa-solid fa-phone text-xs' : 'fa-solid fa-user text-xs';
            inputField.focus();
        }
    </script>
</body>
</html>
