@extends('layouts.app')

@section('title', 'Create Team Member')
@section('header_title', 'Create Booker or Closer Account')
@section('header_subtitle', 'New Closer accounts automatically receive a default Mon–Fri working schedule editable anytime')

@section('content')
<div class="max-w-3xl mx-auto animate-fade-up">
    <div class="crm-card p-6 sm:p-8">
        <div class="flex items-center justify-between pb-5 border-b crm-border mb-6">
            <div>
                <h2 class="font-display font-bold text-lg">New Team Account</h2>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">Assign role, country, and IANA timezone for accurate multi-region scheduling.</p>
            </div>
            <a href="{{ route('users.index') }}" class="btn-secondary text-xs">Back to Users</a>
        </div>

        <form action="{{ route('users.store') }}" method="POST" class="space-y-5">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="name" class="crm-label">Full Name <span class="text-rose-500">*</span></label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required class="crm-input">
                </div>
                <div>
                    <label for="email" class="crm-label">Work Email <span class="text-rose-500">*</span></label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required class="crm-input">
                </div>
                <div>
                    <label for="role_id" class="crm-label">CRM Role <span class="text-rose-500">*</span></label>
                    <select id="role_id" name="role_id" required class="crm-select">
                        @foreach($roles as $role)
                            <option value="{{ $role->id }}" {{ old('role_id') == $role->id ? 'selected' : '' }}>{{ $role->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="phone" class="crm-label">Phone Number</label>
                    <input type="text" id="phone" name="phone" value="{{ old('phone') }}" placeholder="+1 555-0199" class="crm-input">
                </div>
                <div>
                    <label for="country" class="crm-label">Country <span class="text-rose-500">*</span></label>
                    <input type="text" id="country" name="country" value="{{ old('country', 'United States') }}" required class="crm-input">
                </div>
                <div>
                    <label for="timezone" class="crm-label">IANA Timezone <span class="text-rose-500">*</span></label>
                    <select id="timezone" name="timezone" required class="crm-select">
                        @include('partials.timezone-options', ['selected' => old('timezone', 'America/New_York')])
                    </select>
                </div>
                <div>
                    <label for="password" class="crm-label">Initial Password <span class="text-rose-500">*</span></label>
                    <div class="relative">
                        <input type="password" id="password" name="password" autocomplete="new-password" required class="crm-input !pr-10" placeholder="Min 8 characters">
                        <button type="button" data-password-toggle="password" aria-label="Show password" aria-pressed="false" title="Show password"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                            <i data-lucide="eye" data-eye-show class="w-4 h-4"></i>
                            <i data-lucide="eye-off" data-eye-hide class="w-4 h-4 hidden"></i>
                        </button>
                    </div>
                </div>
                <div>
                    <label for="password_confirmation" class="crm-label">Confirm Password <span class="text-rose-500">*</span></label>
                    <div class="relative">
                        <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required class="crm-input !pr-10" placeholder="••••••••">
                        <button type="button" data-password-toggle="password_confirmation" aria-label="Show password" aria-pressed="false" title="Show password"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                            <i data-lucide="eye" data-eye-show class="w-4 h-4"></i>
                            <i data-lucide="eye-off" data-eye-hide class="w-4 h-4 hidden"></i>
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2.5 pt-4 border-t crm-border">
                <a href="{{ route('users.index') }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">
                    <i data-lucide="user-plus" class="w-4 h-4"></i> Create Account
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
