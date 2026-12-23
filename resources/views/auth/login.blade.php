<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ session('theme', 'light') === 'dark' ? 'dark' : '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @php
        $brandName = \App\Models\SystemSetting::get('company_name', config('app.name', 'Sales CRM'));
    @endphp
    <title>{{ $brandName }} — Sign In</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <script>
        (function() {
            const savedTheme = "{{ session('theme', 'light') }}";
            if (savedTheme === 'dark') document.documentElement.classList.add('dark');
            else document.documentElement.classList.remove('dark');
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen antialiased flex">
    <div class="w-full min-h-screen grid grid-cols-1 lg:grid-cols-12">
        <!-- Left Premium Brand Showcase Panel -->
        <div class="hidden lg:flex lg:col-span-6 xl:col-span-7 relative overflow-hidden p-12 flex-col justify-between text-white"
             style="background: radial-gradient(circle at 18% 20%, rgba(54, 92, 245, 0.45), transparent 45%), radial-gradient(circle at 85% 80%, rgba(124, 92, 252, 0.4), transparent 50%), linear-gradient(155deg, #0D1630 0%, #172554 55%, #1E2E68 100%);">
            <!-- Brand -->
            <div class="flex items-center gap-3.5 relative z-10">
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#365CF5] to-[#7C5CFC] flex items-center justify-center shadow-xl shadow-blue-600/30">
                    <i data-lucide="layers" class="w-6 h-6 text-white"></i>
                </div>
                <div>
                    <div class="font-display font-extrabold text-xl tracking-tight">{{ $brandName }}</div>
                    <div class="text-xs text-blue-200/80 font-medium">Enterprise Revenue & Sales Performance Platform</div>
                </div>
            </div>

            <!-- Headline & Feature Pills -->
            <div class="max-w-xl relative z-10 my-auto py-10">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-xs font-semibold text-blue-200 mb-6">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5 text-teal-300"></i>
                    Built for High-Velocity Sales Teams
                </span>
                <h1 class="font-display font-extrabold text-4xl xl:text-5xl leading-[1.12] tracking-tight text-white">
                    Turn every prospect into verified revenue.
                </h1>
                <p class="mt-5 text-base text-slate-300 leading-relaxed">
                    Unify lead ownership protection, smart spreadsheet imports, multi-timezone closer scheduling, Zoom & Google Calendar automation, deal closure governance, live targets, and team leaderboards in one workspace.
                </p>

                <div class="grid grid-cols-2 gap-4 mt-10">
                    <div class="p-4 rounded-2xl bg-white/[0.06] border border-white/10 backdrop-blur-xs">
                        <div class="w-9 h-9 rounded-xl bg-[#365CF5]/25 text-blue-300 flex items-center justify-center mb-3">
                            <i data-lucide="shield-check" class="w-5 h-5"></i>
                        </div>
                        <div class="font-display font-bold text-sm text-white">Ownership & Compliance</div>
                        <p class="text-xs text-slate-300/85 mt-1">Global DNC, Already Clients, and 2-month protection rules enforced automatically.</p>
                    </div>
                    <div class="p-4 rounded-2xl bg-white/[0.06] border border-white/10 backdrop-blur-xs">
                        <div class="w-9 h-9 rounded-xl bg-[#13B8A6]/25 text-teal-300 flex items-center justify-center mb-3">
                            <i data-lucide="trophy" class="w-5 h-5"></i>
                        </div>
                        <div class="font-display font-bold text-sm text-white">Verified Performance</div>
                        <p class="text-xs text-slate-300/85 mt-1">Live targets, role-normalized leaderboards, and automated achievement badges.</p>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="flex items-center justify-between text-xs text-slate-400 relative z-10 border-t border-white/10 pt-5">
                <span>Role-Based Security · Audit Logged · Real-Time Analytics</span>
                <span>&copy; {{ date('Y') }} {{ $brandName }}</span>
            </div>
        </div>

        <!-- Right Login Form Panel -->
        <div class="lg:col-span-6 xl:col-span-5 flex flex-col justify-center items-center p-4 sm:p-8 lg:p-10 relative" style="background-color: var(--bg-page);">
            <!-- Top Right Theme Toggle (Desktop) -->
            <div class="hidden lg:block absolute top-5 right-5">
                <button type="button" data-theme-toggle data-theme-url="{{ route('theme.toggle') }}"
                        class="p-2.5 rounded-xl border crm-border bg-white dark:bg-[#111A2E] hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors shadow-xs"
                        title="Toggle Light / Dark Mode">
                    <i data-lucide="sun" class="w-4 h-4 hidden dark:block text-amber-400"></i>
                    <i data-lucide="moon" class="w-4 h-4 block dark:hidden text-slate-600"></i>
                </button>
            </div>

            <div class="w-full max-w-md animate-fade-up">
                <!-- Mobile Brand + Theme Toggle Bar -->
                <div class="lg:hidden flex items-center justify-between gap-3 mb-6">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-[#365CF5] to-[#7C5CFC] flex items-center justify-center text-white shadow-lg flex-shrink-0">
                            <i data-lucide="layers" class="w-5 h-5"></i>
                        </div>
                        <span class="font-display font-extrabold text-lg sm:text-xl truncate" style="color: var(--text-primary);">{{ $brandName }}</span>
                    </div>
                    <button type="button" data-theme-toggle data-theme-url="{{ route('theme.toggle') }}"
                            class="p-2.5 rounded-xl border crm-border bg-white dark:bg-[#111A2E] hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors shadow-xs flex-shrink-0"
                            title="Toggle Light / Dark Mode">
                        <i data-lucide="sun" class="w-4 h-4 hidden dark:block text-amber-400"></i>
                        <i data-lucide="moon" class="w-4 h-4 block dark:hidden text-slate-600"></i>
                    </button>
                </div>

                <div class="crm-card p-5 sm:p-8">
                    <div class="mb-6">
                        <h2 class="font-display font-extrabold text-2xl tracking-tight" style="color: var(--text-primary);">Welcome back</h2>
                        <p class="text-sm mt-1" style="color: var(--text-muted);">Sign in to your CRM workspace with your role credentials.</p>
                    </div>

                    @if($errors->any())
                        <div class="mb-5 p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-200 text-sm flex items-start gap-2.5">
                            <i data-lucide="alert-circle" class="w-4 h-4 mt-0.5 flex-shrink-0 text-rose-500"></i>
                            <span>{{ $errors->first() }}</span>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('login.post') }}" class="space-y-4">
                        @csrf

                        <div>
                            <label for="email" class="crm-label">Work Email Address</label>
                            <div class="relative">
                                <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                    <i data-lucide="mail" class="w-4 h-4"></i>
                                </span>
                                <input type="email" name="email" id="email" value="{{ old('email') }}" required autofocus
                                       placeholder="name@company.com"
                                       class="crm-input !pl-10">
                            </div>
                        </div>

                        <div>
                            <label for="password" class="crm-label">Password</label>
                            <div class="relative">
                                <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                    <i data-lucide="lock" class="w-4 h-4"></i>
                                </span>
                                <input type="password" name="password" id="password" required
                                       placeholder="••••••••••••"
                                       class="crm-input !pl-10 !pr-10">
                                <button type="button" data-password-toggle="password" aria-label="Show password" aria-pressed="false" title="Show password"
                                        class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                                    <i data-lucide="eye" data-eye-show class="w-4 h-4"></i>
                                    <i data-lucide="eye-off" data-eye-hide class="w-4 h-4 hidden"></i>
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                <input type="checkbox" name="remember" class="rounded border-slate-300 text-[#365CF5] focus:ring-[#365CF5]">
                                <span class="text-xs font-medium" style="color: var(--text-secondary);">Keep me signed in</span>
                            </label>
                            <span class="text-xs font-medium" style="color: var(--text-muted);">Protected Session</span>
                        </div>

                        <button type="submit" class="btn-primary w-full py-2.5 text-sm mt-2">
                            <span>Sign In to Workspace</span>
                            <i data-lucide="arrow-right" class="w-4 h-4"></i>
                        </button>
                    </form>

                    @if(app()->environment('local') && config('app.debug'))
                    <!-- Quick Role Autofill for Local Development Only -->
                    <div class="mt-6 pt-5 border-t crm-border">
                        <p class="text-[11px] font-bold uppercase tracking-wider mb-2.5 flex items-center gap-1.5" style="color: var(--text-muted);">
                            <i data-lucide="key-round" class="w-3.5 h-3.5"></i> Quick Workspace Credentials (Local Dev)
                        </p>
                        <div class="grid grid-cols-1 min-[360px]:grid-cols-3 gap-2">
                            <button type="button" onclick="fillLogin('admin@crm.test')"
                                    class="px-2.5 py-2 rounded-xl border crm-border hover:border-[#365CF5] hover:bg-[#365CF5]/5 transition-all text-center group">
                                <span class="block text-xs font-bold group-hover:text-[#365CF5]" style="color: var(--text-primary);">Admin</span>
                                <span class="block text-[10px]" style="color: var(--text-muted);">Sales Head</span>
                            </button>
                            <button type="button" onclick="fillLogin('booker@crm.test')"
                                    class="px-2.5 py-2 rounded-xl border crm-border hover:border-[#13B8A6] hover:bg-[#13B8A6]/5 transition-all text-center group">
                                <span class="block text-xs font-bold group-hover:text-[#13B8A6]" style="color: var(--text-primary);">Booker</span>
                                <span class="block text-[10px]" style="color: var(--text-muted);">Outreach</span>
                            </button>
                            <button type="button" onclick="fillLogin('closer@crm.test')"
                                    class="px-2.5 py-2 rounded-xl border crm-border hover:border-[#7C5CFC] hover:bg-[#7C5CFC]/5 transition-all text-center group">
                                <span class="block text-xs font-bold group-hover:text-[#7C5CFC]" style="color: var(--text-primary);">Closer</span>
                                <span class="block text-[10px]" style="color: var(--text-muted);">Deals</span>
                            </button>
                        </div>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if(app()->environment('local') && config('app.debug'))
    <script>
        function fillLogin(email) {
            document.getElementById('email').value = email;
            document.getElementById('password').value = 'Password123!';
            document.getElementById('email').focus();
        }
    </script>
    @endif
</body>
</html>
