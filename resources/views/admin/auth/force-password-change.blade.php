<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-900">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Default Password | DairyBox Admin</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon-96x96.png') }}" sizes="96x96" />
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { font-family: 'Outfit', sans-serif; }
    </style>
</head>
<body class="min-h-full bg-slate-900 text-slate-100 flex items-center justify-center p-4 sm:p-6">
    <div class="w-full max-w-md bg-white text-slate-900 rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
        <div class="px-6 py-5 bg-slate-950 text-white flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-500/20 border border-amber-400/40 text-amber-300 flex items-center justify-center shrink-0">
                    <i class="bi bi-shield-lock-fill text-lg"></i>
                </div>
                <div>
                    <h1 class="text-base font-extrabold leading-tight">Update Default Password</h1>
                    <p class="text-[11px] text-slate-400 mt-0.5">First-login administrator security check</p>
                </div>
            </div>
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="text-xs font-semibold text-slate-300 hover:text-white px-2.5 py-1 rounded-lg hover:bg-slate-800 transition cursor-pointer">
                    Sign Out
                </button>
            </form>
        </div>

        <div class="p-6 space-y-5">
            @if(session('warning'))
                <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-start gap-2.5">
                    <i class="bi bi-exclamation-triangle-fill text-amber-600 mt-0.5 shrink-0"></i>
                    <span>{{ session('warning') }}</span>
                </div>
            @endif

            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600 space-y-1">
                <p class="font-bold text-slate-900">{{ auth()->user()->name }}</p>
                <p class="font-mono text-[11px] text-slate-500">{{ auth()->user()->email }}</p>
                <p class="text-[11px] text-slate-500 pt-1">For security, you must replace the predefined default password before accessing any Admin features.</p>
            </div>

            <form action="{{ route('admin.password.forceChange.update') }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label for="current_password" class="block text-xs font-bold text-slate-700 mb-1">Current Default Password <span class="text-rose-500">*</span></label>
                    <input type="password" name="current_password" id="current_password" required autofocus
                        class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border {{ $errors->has('current_password') ? 'border-rose-500' : 'border-slate-200' }} rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                    @error('current_password')
                        <p class="mt-1 text-xs text-rose-600 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-xs font-bold text-slate-700 mb-1">New Password <span class="text-rose-500">*</span></label>
                    <input type="password" name="password" id="password" required
                        class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border {{ $errors->has('password') ? 'border-rose-500' : 'border-slate-200' }} rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                    <p class="mt-1 text-[11px] text-slate-500">Minimum 8 characters with uppercase, lowercase, number, and symbol.</p>
                    @error('password')
                        <p class="mt-1 text-xs text-rose-600 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="block text-xs font-bold text-slate-700 mb-1">Confirm New Password <span class="text-rose-500">*</span></label>
                    <input type="password" name="password_confirmation" id="password_confirmation" required
                        class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                </div>

                <button type="submit" class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-xl text-sm font-bold text-white bg-sky-600 hover:bg-sky-700 transition shadow-sm cursor-pointer">
                    <i class="bi bi-check2-circle"></i>
                    <span>Save New Password &amp; Continue</span>
                </button>
            </form>
        </div>
    </div>
</body>
</html>
