<nav x-data="bidPayMenu" class="border-b border-gray-100 bg-white dark:border-gray-800 dark:bg-gray-900">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex min-h-16 justify-between gap-4">
            <div class="flex min-w-0">
                <!-- Navigation Links: Plan → Fly → Review -->
                <div class="hidden items-stretch gap-1 sm:flex" data-primary-sections>
                    @foreach ($navigation->sections as $section)
                    <x-nav-link :href="$section['href']" :active="$section['active']" data-nav-section="{{ $section['key'] }}" :aria-current="$section['active'] ? 'true' : null">
                        <span class="flex items-center gap-2">
                            {{ __($section['label']) }}
                            @if (in_array(true, array_column($section['destinations'], 'demo'), true))
                                <x-demo-badge data-demo-badge />
                            @endif
                        </span>
                    </x-nav-link>
                    @endforeach
                    <a href="{{ config('services.buy_me_a_coffee.url') }}"
                        class="inline-flex items-center self-center gap-2 rounded-md border border-amber-600/40 bg-amber-50 px-4 py-2.5 text-sm font-semibold text-amber-800 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-amber-100 hover:shadow-md focus:outline-hidden focus:ring-2 focus:ring-amber-500 focus:ring-offset-2 active:translate-y-0 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300 dark:hover:bg-amber-500/20 dark:focus:ring-amber-400 dark:focus:ring-offset-gray-900"
                        target="_blank" rel="noopener noreferrer">
                        <span class="text-base" aria-hidden="true">☕</span>
                        <span>Buy me a coffee</span>
                    </a>
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden gap-3 sm:ms-6 sm:flex sm:items-center">
                @if ($navigation->searchHref)
                <a href="{{ $navigation->searchHref }}" data-flight-search-link @if ($navigation->searchActive) aria-current="page" @endif
                    @class(['inline-flex min-h-10 items-center gap-2 rounded-full border px-3 text-sm font-medium transition focus:outline-hidden focus-visible:ring-2 focus-visible:ring-[#C5A059]',
                        'border-[#1B365D] bg-[#1B365D] text-white dark:border-[#C5A059] dark:bg-[#C5A059] dark:text-[#0B0E14]' => $navigation->searchActive,
                        'border-gray-200 text-gray-600 hover:border-[#1B365D]/40 hover:text-[#1B365D] dark:border-gray-700 dark:text-gray-300 dark:hover:text-white' => ! $navigation->searchActive])>
                    <x-heroicon-o-magnifying-glass class="h-4 w-4" aria-hidden="true" />
                    <span class="sr-only lg:not-sr-only">{{ __('Search flights') }}</span>
                </a>
                @endif
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button
                            type="button" x-ref="userMenuTrigger" data-pay-menu-trigger
                            class="inline-flex items-center rounded-md border border-transparent bg-white px-3 py-2 text-sm font-medium leading-4 text-gray-500 transition duration-150 ease-in-out hover:text-gray-700 focus:outline-hidden dark:bg-gray-900 dark:text-gray-300 dark:hover:text-white">
                            <span class="flex flex-col gap-1 text-start">
                                <span>{{ Auth::user()->name }}</span>
                                @if (Auth::user()->canUseCrewBids())
                                    <span class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ Auth::user()->crew_bid_seat_preference === 'CA' ? __('Captain') : __('First Officer') }}</span>
                                @endif
                            </span>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg"
                                    viewBox="0 0 20 20">
                                    <path fill-rule="evenodd"
                                        d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                        clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <div data-theme-menu class="border-b border-gray-100 px-4 py-3 dark:border-gray-800" @click.stop>
                            <p class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                {{ __('Color theme') }}
                            </p>
                            <x-theme-selector id="desktop-theme-selector" />
                        </div>

                        <x-dropdown-link :href="route('profile.edit')">
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        @if (Auth::user()->canAccessPanel(filament()->getPanel('admin')))
                        <x-dropdown-link :href="route('filament.admin.pages.dashboard')">
                            {{ __('Admin Panel') }}
                        </x-dropdown-link>
                        @endif

                        @if (Auth::user()?->canUseCrewBids())
                        <x-dropdown-link :href="route('profile.edit').'#k4-bids-preferences'">
                            {{ __('Bid preferences') }}
                        </x-dropdown-link>
                        <x-dropdown-link :href="route('profile.edit').'#k4-bids-preferences'"
                            @click="openPayAdjustments($event, $refs.userMenuTrigger)"
                            class="min-h-11 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-amber-500">
                            {{ __('Pay adjustments') }}
                        </x-dropdown-link>
                        @endif

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <button type="submit"
                                class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 transition duration-150 ease-in-out hover:bg-gray-100 focus:bg-gray-100 focus:outline-hidden dark:text-gray-300 dark:hover:bg-gray-800 dark:focus:bg-gray-800">
                                {{ __('Log Out') }}
                            </button>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" x-ref="mobileMenuTrigger"
                    aria-controls="mobile-navigation"
                    x-bind:aria-expanded="open"
                    class="inline-flex items-center justify-center rounded-md p-2 text-gray-400 transition duration-150 ease-in-out hover:bg-gray-100 hover:text-gray-500 focus:bg-gray-100 focus:text-gray-500 focus:outline-hidden dark:hover:bg-gray-800 dark:hover:text-gray-200 dark:focus:bg-gray-800 dark:focus:text-gray-200">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex"
                            stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round"
                            stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    @php($currentSection = $navigation->currentSection())
    @if ($currentSection !== null)
    <div class="hidden border-t border-gray-100 bg-[#F8F9FA] dark:border-gray-800 dark:bg-gray-950 sm:block" data-section-destinations="{{ $currentSection['key'] }}">
        <ul class="mx-auto flex max-w-7xl items-center gap-1 px-4 py-1.5 sm:px-6 lg:px-8" aria-label="{{ __($currentSection['label']) }}">
            @foreach ($currentSection['destinations'] as $destination)
            <li>
                <a href="{{ $destination['href'] }}" @if ($destination['active']) aria-current="page" @endif
                    @class(['inline-flex min-h-9 items-center rounded-full px-3 text-sm transition focus:outline-hidden focus-visible:ring-2 focus-visible:ring-[#C5A059]',
                        'bg-white font-semibold text-[#1B365D] shadow-sm ring-1 ring-[#1B365D]/15 dark:bg-gray-900 dark:text-white dark:ring-gray-700' => $destination['active'],
                        'text-[#4A5568] hover:text-[#1B365D] dark:text-gray-400 dark:hover:text-white' => ! $destination['active']])>
                    {{ __($destination['label']) }}
                </a>
            </li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Responsive Navigation Menu -->
    <div id="mobile-navigation" :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="pt-2 pb-3 space-y-1">
            @foreach ($navigation->sections as $section)
            <p class="px-4 pt-3 text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-gray-400" id="mobile-section-{{ $section['key'] }}">{{ __($section['label']) }}</p>
            <div role="group" aria-labelledby="mobile-section-{{ $section['key'] }}">
                @foreach ($section['destinations'] as $destination)
                <x-responsive-nav-link :href="$destination['href']" :active="$destination['active']" :aria-current="$destination['active'] ? 'page' : null">
                    <span class="flex items-center gap-2">
                        {{ __($destination['label']) }}
                        @if ($destination['demo'])
                            <x-demo-badge data-demo-badge />
                        @endif
                    </span>
                </x-responsive-nav-link>
                @endforeach
            </div>
            @endforeach
            @if ($navigation->searchHref)
            <x-responsive-nav-link :href="$navigation->searchHref" :active="$navigation->searchActive">
                {{ __('Search flights') }}
            </x-responsive-nav-link>
            @endif
            <x-responsive-nav-link href="{{ config('services.buy_me_a_coffee.url') }}" :active="false" target="_blank"
                rel="noopener noreferrer">
                Buy Me a Coffee
            </x-responsive-nav-link>
        </div>

        <!-- Responsive Settings Options -->
        <div class="border-t border-gray-200 pb-1 pt-4 dark:border-gray-700">
            <div class="px-4">
                <div class="text-base font-medium text-gray-800 dark:text-gray-100">{{ Auth::user()->name }}</div>
                @if (Auth::user()->canUseCrewBids())
                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ Auth::user()->crew_bid_seat_preference === 'CA' ? __('Captain') : __('First Officer') }}</div>
                @endif
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <div class="px-4 py-2">
                    <x-theme-selector id="mobile-theme-selector" />
                </div>

                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                @if (Auth::user()->canAccessPanel(filament()->getPanel('admin')))
                <x-responsive-nav-link :href="route('filament.admin.pages.dashboard')"
                    :active="request()->routeIs('filament.admin.*')">
                    {{ __('Admin Panel') }}
                </x-responsive-nav-link>
                @endif

                @if (Auth::user()?->canUseCrewBids())
                <x-responsive-nav-link :href="route('profile.edit').'#k4-bids-preferences'">
                    {{ __('Bid preferences') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link :href="route('profile.edit').'#k4-bids-preferences'"
                    @click="openPayAdjustments($event, $refs.mobileMenuTrigger)"
                    class="min-h-11 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-amber-500">
                    {{ __('Pay adjustments') }}
                </x-responsive-nav-link>
                @endif

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <button type="submit"
                        class="block w-full border-l-4 border-transparent py-2 pe-4 ps-3 text-start text-base font-medium text-gray-600 transition duration-150 ease-in-out hover:border-gray-300 hover:bg-gray-50 hover:text-gray-800 focus:border-gray-300 focus:bg-gray-50 focus:text-gray-800 focus:outline-hidden dark:text-gray-300 dark:hover:border-gray-600 dark:hover:bg-gray-800 dark:hover:text-white dark:focus:border-gray-600 dark:focus:bg-gray-800 dark:focus:text-white">
                        {{ __('Log Out') }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</nav>
