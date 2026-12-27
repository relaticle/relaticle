<div role="status" class="fi-reset-sent flex flex-col items-center text-center lg:hidden">
    <div class="flex size-12 items-center justify-center rounded-full bg-primary-50 dark:bg-primary-500/10">
        <x-filament::icon icon="lucide-send" class="size-6 text-primary-600 dark:text-primary-400" />
    </div>

    <h2 class="mt-4 text-lg font-semibold text-gray-950 dark:text-white">{{ __('auth.verify_email.heading') }}</h2>
    <p class="mt-1 w-full text-sm break-words text-gray-600 dark:text-gray-300">{{ __('auth.reset_sent', ['email' => $email]) }}</p>
    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('auth.verify_email.spam_hint') }}</p>
</div>
