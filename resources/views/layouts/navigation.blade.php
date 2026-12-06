<header x-data="bidPayMenu" class="relative z-40 print:hidden border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div class="mx-auto grid max-w-7xl grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 px-4 sm:px-6 lg:grid-cols-[auto_minmax(0,1fr)_auto] lg:gap-x-6 lg:px-8">
        <div class="col-start-1 row-start-1 flex min-h-14 min-w-0 items-center gap-2 lg:min-h-16">
            <img src="{{ asset('images/cc_logo_512px.png') }}" alt="" width="28" height="28" class="h-7 w-7 shrink-0 object-contain">
            <span class="text-sm font-bold text-[#1B365D] dark:text-slate-100">{{ __('Crew Compass') }}</span>
        </div>

        @if ($navigation->destinations !== [])
            <nav aria-label="{{ __('Pilot navigation') }}" data-primary-destinations
                class="col-span-2 col-start-1 row-start-2 min-w-0 border-t border-slate-100 dark:border-slate-800 lg:col-span-1 lg:col-start-2 lg:row-start-1 lg:justify-self-center lg:border-0">
                <ul class="flex items-stretch gap-1 pb-1 pt-1 lg:justify-center lg:py-0">
                    @foreach ($navigation->destinations as $destination)
                        <li class="min-w-0 flex-1 lg:flex-none">
                            <a href="{{ $destination['href'] }}" data-nav-destination="{{ $destination['key'] }}" aria-current="{{ $destination['active'] ? 'page' : 'false' }}"
                                @class([
                                    'flex min-h-11 flex-col items-center justify-center gap-0.5 rounded-md px-1 py-1.5 text-center text-[11px] font-semibold leading-tight transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059] lg:flex-row lg:gap-1.5 lg:whitespace-nowrap lg:px-2.5 lg:text-sm',
                                    'bg-[#E9F0F8] text-[#1B365D] dark:bg-slate-700 dark:text-slate-100' => $destination['active'],
                                    'text-slate-600 hover:bg-slate-100 hover:text-[#1B365D] dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' => ! $destination['active'],
                                ])>
                                <x-dynamic-component :component="$destination['icon']" class="h-4.5 w-4.5 shrink-0" />
                                <span class="lg:hidden">{{ __($destination['compactLabel']) }}</span>
                                <span class="hidden lg:inline">{{ __($destination['label']) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif

        <div class="col-start-2 row-start-1 flex items-center gap-1 justify-self-end lg:col-start-3 lg:gap-2">
            @if ($navigation->searchHref)
                <a href="{{ $navigation->searchHref }}" data-flight-search-link aria-current="{{ $navigation->searchActive ? 'page' : 'false' }}"
                    aria-label="{{ __('Search flights') }}"
                    @class([
                        'flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-md px-2 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059]',
                        'bg-[#E9F0F8] text-[#1B365D] dark:bg-slate-700 dark:text-slate-100' => $navigation->searchActive,
                        'text-slate-600 hover:bg-slate-100 hover:text-[#1B365D] dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' => ! $navigation->searchActive,
                    ])>
                    <x-heroicon-o-magnifying-glass class="h-5 w-5 shrink-0" />
                    <span class="hidden whitespace-nowrap xl:inline">{{ __('Search flights') }}</span>
                </a>
            @endif

            <div class="relative" @click.outside="open = false" @focusout="if (!$el.contains($event.relatedTarget)) open = false"
                @keydown.escape="if (open) { $event.stopPropagation(); open = false; $refs.userMenuTrigger.focus() }">
                <button type="button" x-ref="userMenuTrigger" data-pay-menu-trigger @click="open = ! open"
                    aria-label="{{ Auth::user()->name }}" aria-controls="pilot-account-menu" aria-expanded="false" x-bind:aria-expanded="open"
                    class="flex min-h-11 max-w-32 items-center gap-1.5 rounded-md px-2 text-start text-sm font-medium text-slate-600 transition-colors hover:bg-slate-100 hover:text-[#1B365D] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059] sm:max-w-40 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white">
                    <span class="flex min-w-0 flex-col">
                        <span class="truncate">{{ Auth::user()->name }}</span>
                        @if (Auth::user()->canUseCrewBids())
                            <span class="hidden truncate text-xs font-normal text-slate-500 sm:block dark:text-slate-400">{{ Auth::user()->crew_bid_seat_preference === 'CA' ? __('Captain') : __('First Officer') }}</span>
                        @endif
                    </span>
                    <x-heroicon-o-chevron-down class="h-4 w-4 shrink-0" />
                </button>

                <div id="pilot-account-menu" data-block-bid-refresh hidden x-bind:hidden="! open"
                    class="absolute end-0 top-full mt-2 max-h-[calc(100dvh_-_4.5rem)] w-64 max-w-[calc(100vw_-_2rem)] overflow-y-auto overscroll-contain rounded-lg border border-slate-200 bg-white py-1 shadow-lg dark:border-slate-700 dark:bg-slate-900 [&_a]:min-h-11 [&_a]:content-center [&_a:focus-visible]:outline-2 [&_a:focus-visible]:-outline-offset-2 [&_a:focus-visible]:outline-[#C5A059]">
                    <div class="border-b border-slate-100 px-4 py-3 dark:border-slate-800">
                        <p class="break-words text-sm font-semibold text-slate-900 dark:text-white">{{ Auth::user()->name }}</p>
                        <p class="break-words text-xs text-slate-600 dark:text-slate-400">{{ Auth::user()->email }}</p>
                        @if (Auth::user()->canUseCrewBids())
                            <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">{{ Auth::user()->crew_bid_seat_preference === 'CA' ? __('Captain') : __('First Officer') }}</p>
                        @endif
                    </div>

                    <div data-theme-menu class="border-b border-slate-100 px-4 py-3 dark:border-slate-800">
                        <x-theme-selector id="pilot-theme-selector" />
                    </div>

                    <x-dropdown-link :href="route('profile.edit')">
                        {{ __('Profile') }}
                    </x-dropdown-link>

                    @if (Auth::user()->canAccessPanel(filament()->getPanel('admin')))
                        <x-dropdown-link :href="route('filament.admin.pages.dashboard')">
                            {{ __('Admin Panel') }}
                        </x-dropdown-link>
                    @endif

                    @if (Auth::user()->canUseCrewBids())
                        <x-dropdown-link :href="route('profile.edit').'#k4-bids-preferences'">
                            {{ __('Bid preferences') }}
                        </x-dropdown-link>
                        <x-dropdown-link :href="route('profile.edit').'#k4-bids-preferences'"
                            @click="openPayAdjustments($event, $refs.userMenuTrigger)">
                            {{ __('Pay adjustments') }}
                        </x-dropdown-link>
                    @endif

                    <div class="border-t border-slate-100 dark:border-slate-800">
                        <x-dropdown-link :href="config('services.buy_me_a_coffee.url')" target="_blank" rel="noopener noreferrer">
                            {{ __('Buy me a coffee') }}
                        </x-dropdown-link>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                class="block min-h-11 w-full px-4 py-2 text-start text-sm text-slate-700 hover:bg-slate-100 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#C5A059] dark:text-slate-200 dark:hover:bg-slate-800">
                                {{ __('Log Out') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>
