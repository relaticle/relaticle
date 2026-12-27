{{-- A phone has no sidebar footer, so its checklist and plan notice sit on Home. The checklist loads when seen,
     which a wide screen never does. --}}
@php
    $workspace = \Filament\Facades\Filament::getTenant();
    $canInviteMembers = $workspace instanceof \App\Models\Workspace && auth()->user()?->can('manageMembers', $workspace);
@endphp

<div class="fi-phone-home-setup sm:hidden">
    @if ($canInviteMembers)
        @livewire(\App\Livewire\App\Onboarding\ActivationChecklist::class, ['lazy' => true], key('phone-activation'))
    @endif

    {{ \Filament\Support\Facades\FilamentView::renderHook(\App\Providers\Filament\AppPanelProvider::SIDEBAR_FOOTER_ACTIONS) }}
</div>
