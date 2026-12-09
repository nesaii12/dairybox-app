<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Customer Register | DairyBox</title>
    <!-- Favicon Links -->
    <link rel="icon" type="image/png" href="{{ asset('favicon-96x96.png') }}" sizes="96x96" />
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}" />
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}" />
    <link rel="manifest" href="{{ asset('site.webmanifest') }}" />
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        body {
            font-family: 'Outfit', sans-serif;
            background-color: #0f172a;
        }

        .auth-glass-input {
            background-color: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.30);
            border-radius: 0.75rem;
            padding: 0.62rem 0.9rem;
            font-size: 0.9rem;
            color: #ffffff;
            width: 100%;
            outline: none;
            transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
        }

        .auth-glass-input:focus {
            border-color: rgba(125, 211, 252, 0.85);
            background-color: rgba(255, 255, 255, 0.22);
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.2);
        }

        .auth-glass-input::placeholder {
            color: rgba(255, 255, 255, 0.55);
            font-size: 0.86rem;
        }

        .auth-glass-input:-webkit-autofill,
        .auth-glass-input:-webkit-autofill:hover,
        .auth-glass-input:-webkit-autofill:focus {
            -webkit-text-fill-color: #ffffff;
            -webkit-box-shadow: 0 0 0 1000px rgba(15, 23, 42, 0.45) inset;
            transition: background-color 9999s ease-in-out 0s;
            caret-color: #ffffff;
        }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen text-white antialiased overflow-x-hidden relative">

    <!-- Full-Bleed Shuffled Background Image Slideshow (z-0, 10s interval, no arrows) -->
    <div id="registerSlideshowBackdrop" class="fixed inset-0 z-0 overflow-hidden pointer-events-none select-none bg-slate-950" aria-hidden="true">
        <div id="registerSlidesContainer" class="absolute inset-0 w-full h-full">
            <img src="{{ asset('images/hero/slide-03.jpg') }}" alt="DairyBox Farm & Community" class="absolute inset-0 w-full h-full object-cover object-center opacity-100 transition-opacity duration-700 ease-in-out">
        </div>
        <!-- Balanced Dark Contrast Overlay -->
        <div class="absolute inset-0 bg-gradient-to-b from-black/40 via-black/30 to-black/50"></div>
    </div>

    <div class="relative z-10 min-h-screen flex items-center justify-center py-8 px-4 sm:px-6">

        <!-- Centered See-Through Frosted Glass Create Account Card -->
        <div class="w-full max-w-md bg-black/30 backdrop-blur-md border border-white/25 rounded-3xl shadow-2xl p-6 sm:p-8">

            <!-- Top Area: Logo & Back Link (matching Login) -->
            <div class="flex items-center justify-between mb-6">
                <a href="{{ url('/') }}" class="inline-flex items-center gap-2.5 group transition-opacity hover:opacity-90" title="DairyBox Home">
                    <div class="w-10 h-10 rounded-xl bg-white/20 backdrop-blur-sm border border-white/35 flex items-center justify-center p-1.5 shadow-sm">
                        <img src="{{ asset('images/dairybox-icon.png') }}" alt="DairyBox Logo" class="w-full h-full object-contain">
                    </div>
                    <span class="text-xl font-bold tracking-tight text-white drop-shadow-xs">Dairy<span class="text-sky-300">Box</span></span>
                </a>

                <a href="{{ url('/') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-white/80 hover:text-white transition-colors py-1.5 px-3 rounded-lg bg-white/10 hover:bg-white/20 border border-white/20">
                    <i class="bi bi-arrow-left"></i>
                    <span>Back to Store</span>
                </a>
            </div>

            <!-- Heading -->
            <div class="mb-6">
                <h2 class="text-2xl sm:text-3xl font-bold text-white tracking-tight drop-shadow-sm">Create Account</h2>
                <p class="mt-1.5 text-sm text-white/80">
                    Join DairyBox to order fresh milk &amp; ice creams!
                </p>
            </div>

            <!-- Server Flash Alerts -->
            @if(session('success'))
            <div class="mb-4 bg-emerald-500/20 backdrop-blur-sm border border-emerald-300/40 text-emerald-100 px-4 py-2.5 rounded-xl flex items-center space-x-2 text-sm" role="alert">
                <i class="bi bi-check-circle-fill text-emerald-300"></i>
                <span class="font-medium">{{ session('success') }}</span>
            </div>
            @endif

            @if(session('error'))
            <div class="mb-4 bg-rose-500/20 backdrop-blur-sm border border-rose-300/40 text-rose-100 px-4 py-2.5 rounded-xl flex items-center space-x-2 text-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill text-rose-300"></i>
                <span class="font-medium">{{ session('error') }}</span>
            </div>
            @endif

            <!-- Dynamic Form Error Alert -->
            <div id="register-alert" class="hidden mb-4 bg-rose-500/20 backdrop-blur-sm border border-rose-300/40 text-rose-100 px-4 py-2.5 rounded-xl items-start space-x-2 text-xs" role="alert">
                <i class="bi bi-exclamation-triangle-fill text-rose-300 mt-0.5 shrink-0"></i>
                <span id="register-alert-text" class="font-medium leading-relaxed"></span>
            </div>

            <form id="register-form" class="space-y-4" action="{{ route('register') }}" method="POST">
                @csrf

                <!-- Full Name -->
                <div>
                    <label for="name" class="block text-xs font-semibold text-white/85 mb-1.5">Full Name</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                            <i class="bi bi-person text-white/60 text-sm"></i>
                        </div>
                        <input id="name" name="name" type="text" required autocomplete="name" value="{{ old('name') }}"
                            class="auth-glass-input !pl-10"
                            placeholder="Juan Dela Cruz">
                    </div>
                    <p data-field-error="name" class="hidden mt-1 text-xs text-rose-300 font-semibold"></p>
                    @error('name')
                        <p class="mt-1 text-xs text-rose-300 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Email Address -->
                <div>
                    <label for="email" class="block text-xs font-semibold text-white/85 mb-1.5">Email Address</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                            <i class="bi bi-envelope text-white/60 text-sm"></i>
                        </div>
                        <input id="email" name="email" type="email" autocomplete="email" required value="{{ old('email') }}"
                            class="auth-glass-input !pl-10"
                            placeholder="yourname@gmail.com">
                    </div>
                    <p data-field-error="email" class="hidden mt-1 text-xs text-rose-300 font-semibold"></p>
                    @error('email')
                        <p class="mt-1 text-xs text-rose-300 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Phone Number -->
                <div>
                    <label for="phone" class="block text-xs font-semibold text-white/85 mb-1.5">Contact Number</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                            <i class="bi bi-telephone text-white/60 text-sm"></i>
                        </div>
                        <input id="phone" name="phone" type="tel" inputmode="numeric" minlength="11" maxlength="11" pattern="09[0-9]{9}" required value="{{ old('phone') }}"
                            title="Invalid number"
                            class="auth-glass-input !pl-10 {{ $errors->has('phone') ? '!border-rose-400' : '' }}"
                            placeholder="09171234567">
                    </div>
                    <p id="phone-error" data-field-error="phone" class="hidden mt-1 text-xs text-rose-300 font-semibold" role="alert"></p>
                    @error('phone')
                        <p id="phone-server-error" class="mt-1 text-xs text-rose-300 font-semibold" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Password -->
                <div>
                    <label for="password" class="block text-xs font-semibold text-white/85 mb-1.5">Password</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                            <i class="bi bi-lock text-white/60 text-sm"></i>
                        </div>
                        <input id="password" name="password" type="password" required autocomplete="new-password"
                            class="auth-glass-input !pl-10 !pr-10"
                            placeholder="Create a strong password">
                        <button type="button" onclick="togglePasswordVisibility('password', 'toggle-pass-icon')" class="absolute inset-y-0 right-0 pr-3 flex items-center text-white/70 hover:text-white focus:outline-none cursor-pointer">
                            <i id="toggle-pass-icon" class="bi bi-eye text-sm"></i>
                        </button>
                    </div>
                    <p data-field-error="password" class="hidden mt-1 text-xs text-rose-300 font-semibold"></p>
                    @error('password')
                        <p class="mt-1 text-xs text-rose-300 font-semibold">{{ $message }}</p>
                    @enderror

                    <!-- Password Requirements Checklist (Frosted Glass) -->
                    <div class="mt-2.5 p-3 rounded-xl bg-white/10 border border-white/20">
                        <p class="text-[11px] font-semibold text-white/85 mb-1.5 flex items-center gap-1">
                            <i class="bi bi-shield-check text-sky-300"></i> Password Requirements:
                        </p>
                        <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                            <div id="rule-length" class="flex items-center gap-1.5 text-white/70 transition-colors">
                                <i class="bi bi-circle text-[9px] text-white/50"></i>
                                <span>8+ characters</span>
                            </div>
                            <div id="rule-case" class="flex items-center gap-1.5 text-white/70 transition-colors">
                                <i class="bi bi-circle text-[9px] text-white/50"></i>
                                <span>Upper &amp; lowercase</span>
                            </div>
                            <div id="rule-number" class="flex items-center gap-1.5 text-white/70 transition-colors">
                                <i class="bi bi-circle text-[9px] text-white/50"></i>
                                <span>At least 1 number</span>
                            </div>
                            <div id="rule-symbol" class="flex items-center gap-1.5 text-white/70 transition-colors">
                                <i class="bi bi-circle text-[9px] text-white/50"></i>
                                <span>At least 1 symbol</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Confirm Password -->
                <div>
                    <label for="password_confirmation" class="block text-xs font-semibold text-white/85 mb-1.5">Confirm Password</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                            <i class="bi bi-shield-check text-white/60 text-sm"></i>
                        </div>
                        <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                            class="auth-glass-input !pl-10 !pr-10"
                            placeholder="Re-type password">
                        <button type="button" onclick="togglePasswordVisibility('password_confirmation', 'toggle-confirm-icon')" class="absolute inset-y-0 right-0 pr-3 flex items-center text-white/70 hover:text-white focus:outline-none cursor-pointer">
                            <i id="toggle-confirm-icon" class="bi bi-eye text-sm"></i>
                        </button>
                    </div>
                    <p id="match-hint" class="hidden text-[11px] font-medium mt-1"></p>
                </div>

                <div class="pt-2">
                    <button type="submit" id="register-submit-btn"
                        class="w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl shadow-lg shadow-sky-950/30 text-sm font-semibold text-white bg-sky-600/90 hover:bg-sky-500 active:scale-[0.995] transition-all cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                        <span id="register-submit-spinner" class="hidden w-4 h-4 border-2 border-white/40 border-t-white rounded-full animate-spin"></span>
                        <span id="register-submit-label">Register Account</span>
                    </button>
                </div>
            </form>

            <div class="mt-6 text-center space-y-2">
                <p class="text-xs text-white/75">
                    Already have an account?
                    <a href="{{ route('login') }}" class="font-bold text-sky-300 hover:text-white ml-1 transition-colors">Log in here</a>
                </p>
                <p class="text-[11px] text-white/55">
                    &copy; {{ date('Y') }} DairyBox Management System. All rights reserved.
                </p>
            </div>
        </div>
    </div>

    <script>
        function togglePasswordVisibility(fieldId, iconId) {
            const input = document.getElementById(fieldId);
            const icon = document.getElementById(iconId);
            if (!input || !icon) return;

            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'bi bi-eye-slash text-sm text-sky-300';
            } else {
                input.type = 'password';
                icon.className = 'bi bi-eye text-sm text-white/70';
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            // Shuffled 10-second background slideshow matching Login & Home
            const heroSlides = [
                { src: @json(asset('images/hero/slide-01.jpg')), alt: 'DairyBox and Philippine Carabao Center team at launch' },
                { src: @json(asset('images/hero/slide-02.jpg')), alt: 'DairyBox Trinidad grand opening community celebration' },
                { src: @json(asset('images/hero/slide-03.jpg')), alt: 'DairyBox display chiller stocked with fresh carabao and flavored milk' },
                { src: @json(asset('images/hero/slide-04.jpg')), alt: 'DairyBox 150L pasteurizer machine and holding tank' },
                { src: @json(asset('images/hero/slide-05.jpg')), alt: 'DairyBox official ribbon-cutting ceremony' },
                { src: @json(asset('images/hero/slide-06.jpg')), alt: 'DairyBox storefront entrance opening with partners' },
                { src: @json(asset('images/hero/slide-07.jpg')), alt: 'DairyBox storefront blessing ceremony' },
                { src: @json(asset('images/hero/slide-08.jpg')), alt: 'DairyBox launch program remarks' },
                { src: @json(asset('images/hero/slide-09.jpg')), alt: 'DairyBox opening address in front of storefront sign' },
                { src: @json(asset('images/hero/slide-10.jpg')), alt: 'DairyBox Trinidad storefront team photo' },
            ];

            function shuffleSlides(list) {
                const shuffled = list.slice();
                for (let i = shuffled.length - 1; i > 0; i--) {
                    const j = Math.floor(Math.random() * (i + 1));
                    [shuffled[i], shuffled[j]] = [shuffled[j], shuffled[i]];
                }
                return shuffled;
            }

            const slidesContainer = document.getElementById('registerSlidesContainer');
            if (slidesContainer && heroSlides.length > 0) {
                const orderedSlides = shuffleSlides(heroSlides);
                let currentIndex = 0;
                const INTERVAL_MS = 10000;

                slidesContainer.innerHTML = '';
                const slideElements = orderedSlides.map((slide, idx) => {
                    const img = document.createElement('img');
                    img.src = slide.src;
                    img.alt = slide.alt;
                    img.decoding = 'async';
                    img.loading = idx === 0 ? 'eager' : 'lazy';
                    img.className = 'absolute inset-0 w-full h-full object-cover object-center transition-opacity duration-700 ease-in-out ' + (idx === 0 ? 'opacity-100' : 'opacity-0');
                    slidesContainer.appendChild(img);
                    return img;
                });

                setInterval(() => {
                    const nextIdx = (currentIndex + 1) % orderedSlides.length;
                    slideElements[currentIndex].classList.remove('opacity-100');
                    slideElements[currentIndex].classList.add('opacity-0');
                    currentIndex = nextIdx;
                    slideElements[currentIndex].classList.remove('opacity-0');
                    slideElements[currentIndex].classList.add('opacity-100');
                }, INTERVAL_MS);
            }

            const registerForm = document.getElementById('register-form');
            const phoneInput = document.getElementById('phone');
            const phoneErrorEl = document.getElementById('phone-error');
            const phoneServerErrorEl = document.getElementById('phone-server-error');
            const passwordInput = document.getElementById('password');
            const confirmInput = document.getElementById('password_confirmation');
            const matchHint = document.getElementById('match-hint');
            const registerSubmitBtn = document.getElementById('register-submit-btn');
            const registerSubmitSpinner = document.getElementById('register-submit-spinner');
            const registerSubmitLabel = document.getElementById('register-submit-label');

            const PH_MOBILE_REGEX = /^09\d{9}$/;
            const PH_MOBILE_ERROR = 'Invalid number';

            function validatePhoneField(showWhenEmpty = false) {
                if (!phoneInput || !phoneErrorEl) return true;
                const val = phoneInput.value.trim();

                if (phoneServerErrorEl) {
                    phoneServerErrorEl.classList.add('hidden');
                }

                if (!val) {
                    if (showWhenEmpty) {
                        phoneErrorEl.textContent = 'Contact number is required.';
                        phoneErrorEl.classList.remove('hidden');
                        phoneInput.classList.add('!border-rose-400');
                        return false;
                    }
                    phoneErrorEl.textContent = '';
                    phoneErrorEl.classList.add('hidden');
                    phoneInput.classList.remove('!border-rose-400');
                    return true;
                }

                if (!PH_MOBILE_REGEX.test(val)) {
                    phoneErrorEl.textContent = PH_MOBILE_ERROR;
                    phoneErrorEl.classList.remove('hidden');
                    phoneInput.classList.add('!border-rose-400');
                    return false;
                }

                phoneErrorEl.textContent = '';
                phoneErrorEl.classList.add('hidden');
                phoneInput.classList.remove('!border-rose-400');
                return true;
            }

            phoneInput?.addEventListener('input', () => validatePhoneField(false));
            phoneInput?.addEventListener('blur', () => validatePhoneField(false));

            // Live Password Requirements Checklist
            const rules = {
                length: { el: document.getElementById('rule-length'), test: (val) => val.length >= 8 },
                case: { el: document.getElementById('rule-case'), test: (val) => /[a-z]/.test(val) && /[A-Z]/.test(val) },
                number: { el: document.getElementById('rule-number'), test: (val) => /[0-9]/.test(val) },
                symbol: { el: document.getElementById('rule-symbol'), test: (val) => /[^A-Za-z0-9]/.test(val) },
            };

            function updatePasswordRules() {
                const val = passwordInput.value;
                for (const key in rules) {
                    const rule = rules[key];
                    if (!rule.el) continue;
                    const passed = rule.test(val);
                    const icon = rule.el.querySelector('i');
                    if (passed) {
                        rule.el.className = 'flex items-center gap-1.5 text-emerald-300 font-medium transition-colors';
                        if (icon) icon.className = 'bi bi-check-circle-fill text-[11px] text-emerald-300';
                    } else {
                        rule.el.className = 'flex items-center gap-1.5 text-white/70 transition-colors';
                        if (icon) icon.className = 'bi bi-circle text-[9px] text-white/50';
                    }
                }
                checkMatch();
            }

            function checkMatch() {
                if (!confirmInput || !matchHint) return;
                const passVal = passwordInput.value;
                const confirmVal = confirmInput.value;

                if (!confirmVal) {
                    matchHint.classList.add('hidden');
                    return;
                }

                matchHint.classList.remove('hidden');
                if (passVal === confirmVal) {
                    matchHint.className = 'text-[11px] font-semibold text-emerald-300 mt-1 flex items-center gap-1';
                    matchHint.innerHTML = '<i class="bi bi-check-circle-fill text-xs text-emerald-300"></i> Passwords match';
                } else {
                    matchHint.className = 'text-[11px] font-medium text-rose-300 mt-1 flex items-center gap-1';
                    matchHint.innerHTML = '<i class="bi bi-exclamation-circle text-xs text-rose-300"></i> Passwords do not match';
                }
            }

            passwordInput?.addEventListener('input', updatePasswordRules);
            confirmInput?.addEventListener('input', checkMatch);

            if (registerForm && registerSubmitBtn) {
                registerForm.addEventListener('submit', (e) => {
                    if (!validatePhoneField(true)) {
                        e.preventDefault();
                        phoneInput?.focus();
                        return;
                    }

                    registerSubmitBtn.disabled = true;
                    registerSubmitSpinner?.classList.remove('hidden');
                    if (registerSubmitLabel) {
                        registerSubmitLabel.textContent = 'Creating Account...';
                    }
                });
            }
        });
    </script>
</body>
</html>
