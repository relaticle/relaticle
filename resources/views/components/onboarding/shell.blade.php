<div class="flex min-h-full flex-col">
    <div class="flex justify-center py-6 max-sm:justify-start max-sm:py-4">
        <x-brand.logo-lockup size="md" class="text-gray-900 dark:text-white" />
    </div>

    <div class="fi-onboarding-card mx-auto w-full max-w-[960px] flex-1 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        {{ $slot }}
    </div>

    <div class="space-y-3 px-4 py-6">
        <form method="POST" action="{{ filament()->getLogoutUrl() }}" class="flex flex-wrap items-center justify-center gap-x-2 text-sm text-gray-500 dark:text-gray-400">
            @csrf
            <span class="min-w-0 break-words">{{ __('auth.signed_in_as', ['email' => filament()->auth()->user()?->email]) }}</span>
            <button type="submit" class="fi-onboarding-link font-medium text-gray-700 underline underline-offset-2 hover:text-gray-950 dark:text-gray-200 dark:hover:text-white">{{ __('auth.verify_email.sign_out') }}</button>
        </form>

        <div class="flex items-center justify-center gap-x-1 text-xs text-gray-400 dark:text-gray-500">
            <span>&copy; {{ date('Y') }} Relaticle</span>
            <x-legal-links class="hover:text-gray-600 dark:hover:text-gray-300" />
        </div>
    </div>
</div>
