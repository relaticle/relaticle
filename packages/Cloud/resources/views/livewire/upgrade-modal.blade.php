@use(Illuminate\Support\Number)
@php
    $trialEndsAt = $workspace?->onGenericTrial() ? $workspace->trial_ends_at : null;
    $plans = collect([\App\Enums\Plan::Pro, \App\Enums\Plan::Scale])
        ->mapWithKeys(fn (\App\Enums\Plan $plan): array => [$plan->value => [
            'label' => $plan->marketingLabel(),
            'tagline' => __("cloud::billing.{$plan->value}_plan.tagline"),
            'rateYearly' => __('cloud::billing.upgrade.review.rate', ['price' => $plan->yearlyPricePerMonth()]),
            'rateMonthly' => __('cloud::billing.upgrade.review.rate', ['price' => $plan->monthlyPrice()]),
            'amountYearly' => __('cloud::billing.upgrade.review.amount', ['amount' => Number::format($plan->yearlyPrice())]),
            'amountMonthly' => __('cloud::billing.upgrade.review.amount', ['amount' => Number::format($plan->monthlyPrice())]),
            'save' => __('cloud::billing.yearly_save', ['percent' => $plan->yearlySavingPercent()]),
            'lineItem' => __('cloud::billing.upgrade.review.line_item', ['plan' => $plan->marketingLabel(), 'workspace' => $workspace?->name]),
            'credits' => __('cloud::billing.upgrade.review.credits', ['credits' => Number::format($plan->credits())]),
        ]]);
    $default = $plans->get('pro');
@endphp

<div>
    @if($this->canUpgrade())
        <x-filament::modal
            :id="\Relaticle\Cloud\Billing\Livewire\UpgradeModal::MODAL_ID"
            width="3xl"
            icon="lucide-zap"
            :heading="__('cloud::billing.upgrade.heading')"
            :description="__('cloud::billing.per_workspace')"
            :extra-modal-window-attribute-bag="new \Illuminate\View\ComponentAttributeBag(['class' => 'fi-modal-window-fills-phone'])"
        >
            <div
                x-data="{
                    plan: 'pro',
                    yearly: true,
                    plans: @js($plans),
                    get current() { return this.plans[this.plan] },
                    get amount() { return this.yearly ? this.current.amountYearly : this.current.amountMonthly },
                }"
                class="flex flex-col gap-6 md:grid md:grid-cols-2"
            >
                <div class="space-y-6">
                    <div>
                        <h3 id="upgrade-plan" class="flex items-center gap-2 text-sm font-semibold text-gray-950 dark:text-white">
                            <x-lucide-layers class="h-4 w-4 text-gray-500 dark:text-gray-400" />
                            {{ __('cloud::billing.upgrade.review.plan') }}
                        </h3>

                        <div class="mt-4 space-y-2.5" role="radiogroup" aria-labelledby="upgrade-plan">
                            @foreach($plans as $key => $option)
                                <label
                                    class="flex cursor-pointer items-start gap-3 rounded-xl border px-4 py-3.5 transition"
                                    :class="plan === @js($key)
                                        ? 'border-primary-500 bg-primary-50/60 ring-1 ring-primary-500 dark:border-primary-400 dark:bg-primary-400/10 dark:ring-primary-400'
                                        : 'border-gray-200 hover:border-gray-300 dark:border-white/10 dark:hover:border-white/20'"
                                >
                                    <input type="radio" name="upgrade-plan" class="mt-0.5 h-4 w-4 accent-primary-600" x-model="plan" value="{{ $key }}" @checked($key === 'pro')>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-medium text-gray-950 dark:text-white">{{ $option['label'] }}</span>
                                        <span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{{ $option['tagline'] }}</span>
                                    </span>
                                    <span class="rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700 dark:bg-white/[0.06] dark:text-gray-300"
                                        x-text="yearly ? @js($option['rateYearly']) : @js($option['rateMonthly'])">{{ $option['rateYearly'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <h3 id="upgrade-billing-period" class="flex items-center gap-2 text-sm font-semibold text-gray-950 dark:text-white">
                            <x-lucide-calendar class="h-4 w-4 text-gray-500 dark:text-gray-400" />
                            {{ __('cloud::billing.upgrade.review.billing_period') }}
                        </h3>

                        <div class="mt-4 space-y-2.5" role="radiogroup" aria-labelledby="upgrade-billing-period">
                            @foreach([true, false] as $isYearly)
                                <label
                                    class="flex cursor-pointer items-center gap-3 rounded-xl border px-4 py-3.5 transition"
                                    :class="yearly === @js($isYearly)
                                        ? 'border-primary-500 bg-primary-50/60 ring-1 ring-primary-500 dark:border-primary-400 dark:bg-primary-400/10 dark:ring-primary-400'
                                        : 'border-gray-200 hover:border-gray-300 dark:border-white/10 dark:hover:border-white/20'"
                                >
                                    <input type="radio" name="upgrade-interval" class="h-4 w-4 accent-primary-600" x-model.boolean="yearly" value="{{ $isYearly ? 'true' : 'false' }}" @checked($isYearly)>
                                    <span class="text-sm font-medium text-gray-950 dark:text-white">
                                        {{ $isYearly ? __('cloud::billing.yearly') : __('cloud::billing.monthly') }}
                                    </span>
                                    @if($isYearly)
                                        <span class="rounded-full bg-primary/[0.1] px-1.5 py-0.5 text-[11px] font-semibold leading-none text-primary-700 dark:bg-primary/[0.25] dark:text-primary-300" x-text="current.save">{{ $default['save'] }}</span>
                                    @endif
                                    <span class="ms-auto rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700 dark:bg-white/[0.06] dark:text-gray-300"
                                        x-text="{{ $isYearly ? 'current.rateYearly' : 'current.rateMonthly' }}">{{ $isYearly ? $default['rateYearly'] : $default['rateMonthly'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                <aside class="max-md:contents md:rounded-xl md:bg-gray-50 md:p-5 md:dark:bg-white/[0.03]">
                    <div class="max-md:rounded-xl max-md:bg-gray-50 max-md:p-5 max-md:dark:bg-white/[0.03]">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('cloud::billing.upgrade.review.summary') }}</h3>
                        <span class="rounded-md border border-gray-200 bg-white px-2 py-0.5 text-xs text-gray-600 dark:border-white/10 dark:bg-white/[0.04] dark:text-gray-300"
                            x-text="yearly ? @js(__('cloud::billing.upgrade.review.per_year')) : @js(__('cloud::billing.upgrade.review.per_month'))">{{ __('cloud::billing.upgrade.review.per_year') }}</span>
                    </div>

                    <dl class="mt-5 space-y-3 text-sm">
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-950 dark:text-white" x-text="current.lineItem">{{ $default['lineItem'] }}</dt>
                            <dd class="text-gray-700 tabular-nums dark:text-gray-300" x-text="amount">{{ $default['amountYearly'] }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-950 dark:text-white" x-text="current.credits">{{ $default['credits'] }}</dt>
                            <dd class="text-gray-700 dark:text-gray-300">{{ __('cloud::billing.upgrade.review.credits_included') }}</dd>
                        </div>

                        <div class="border-t border-gray-200 dark:border-white/10"></div>

                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-600 dark:text-gray-400">{{ __('cloud::billing.upgrade.review.subtotal') }}</dt>
                            <dd class="text-gray-700 tabular-nums dark:text-gray-300" x-text="amount">{{ $default['amountYearly'] }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-600 dark:text-gray-400">{{ __('cloud::billing.upgrade.review.tax') }}</dt>
                            <dd class="text-gray-500 dark:text-gray-400">{{ __('cloud::billing.upgrade.review.tax_at_checkout') }}</dd>
                        </div>

                        <div class="border-t border-gray-200 dark:border-white/10"></div>

                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-medium text-gray-950 dark:text-white" x-text="yearly ? @js(__('cloud::billing.upgrade.review.total_yearly')) : @js(__('cloud::billing.upgrade.review.total_monthly'))">{{ __('cloud::billing.upgrade.review.total_yearly') }}</dt>
                            <dd class="font-display text-2xl font-semibold tracking-tight text-gray-950 tabular-nums dark:text-white" x-text="amount">{{ $default['amountYearly'] }}</dd>
                        </div>
                    </dl>

                    @if($trialEndsAt !== null)
                        <p class="mt-4 rounded-lg bg-primary/[0.06] p-3 text-xs text-primary-700 dark:text-primary-300">
                            {{ __('cloud::billing.upgrade.trial_notice', ['date' => $trialEndsAt->isoFormat('ll')]) }}
                        </p>
                    @endif

                    </div>

                    <div class="max-md:sticky max-md:bottom-0 max-md:z-10 max-md:-mx-6 max-md:-mb-6 max-md:border-t max-md:border-gray-200 max-md:bg-white max-md:px-4 max-md:py-3 md:mt-6 max-md:dark:border-white/10 max-md:dark:bg-gray-900">
                        <x-filament::button size="lg" class="w-full justify-center max-md:min-h-12 max-md:rounded-xl max-md:text-base"
                            wire:loading.attr="disabled" wire:target="subscribe"
                            x-on:click="$wire.subscribe(plan, yearly ? 'yearly' : 'monthly')">
                            {{ __('cloud::billing.upgrade.review.proceed') }}
                            <span class="md:hidden" x-text="`· ${amount}`">· {{ $default['amountYearly'] }}</span>
                        </x-filament::button>

                        <p class="mt-3 flex items-center justify-center gap-1.5 text-xs text-gray-500 max-md:mt-2 dark:text-gray-400">
                            <x-lucide-lock class="h-3.5 w-3.5" />
                            {{ __('cloud::billing.upgrade.review.secure') }}
                        </p>
                    </div>
                </aside>
            </div>
        </x-filament::modal>
    @endif
</div>
