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
            @if ($navigation->searchAction)
                <div data-flight-search class="lg:relative"
                    x-data="flightSearchField({ url: @js($navigation->searchSuggestionsUrl), query: @js($navigation->searchQuery), expanded: @js($navigation->searchActive) })"
                    @click.outside="close()" @focusout="if (! $el.contains($event.relatedTarget)) close()">
                    <button type="button" data-flight-search-toggle aria-label="{{ __('Search flights') }}" aria-controls="flight-search-form"
                        aria-expanded="{{ $navigation->searchActive ? 'true' : 'false' }}" x-bind:aria-expanded="expanded"
                        @click="expanded = ! expanded; if (expanded) $nextTick(() => $refs.input.focus())"
                        @class([
                            'flex min-h-11 min-w-11 items-center justify-center rounded-md transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059] lg:hidden',
                            'bg-[#E9F0F8] text-[#1B365D] dark:bg-slate-700 dark:text-slate-100' => $navigation->searchActive,
                            'text-slate-600 hover:bg-slate-100 hover:text-[#1B365D] dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' => ! $navigation->searchActive,
                        ])>
                        <x-heroicon-o-magnifying-glass class="h-5 w-5 shrink-0" />
                    </button>

                    <form id="flight-search-form" method="GET" action="{{ $navigation->searchAction }}" role="search" aria-label="{{ __('Search flights') }}"
                        @class([
                            'hidden border-slate-200 bg-white max-lg:absolute max-lg:inset-x-0 max-lg:top-full max-lg:border-b max-lg:px-4 max-lg:py-3 max-lg:shadow-sm sm:max-lg:px-6 lg:block dark:border-slate-800 dark:bg-slate-900',
                            'max-lg:block' => $navigation->searchActive,
                        ])
                        x-bind:class="{ 'max-lg:block': expanded }">
                        <label for="flight-search-input" class="sr-only">{{ __('Search flights') }}</label>
                        <div class="relative">
                            <x-heroicon-o-magnifying-glass class="pointer-events-none absolute start-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            <input id="flight-search-input" x-ref="input" type="search" name="q" value="{{ $navigation->searchQuery }}" maxlength="40"
                                placeholder="{{ __('Search flights') }}" autocomplete="off" spellcheck="false" enterkeyhint="search"
                                role="combobox" aria-autocomplete="list" aria-controls="flight-search-listbox" aria-expanded="false" aria-describedby="flight-search-help"
                                x-model="query" @input="changed()" @focus="reopen()"
                                @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter="choose($event)" @keydown.escape.stop="escape($el)"
                                x-bind:aria-expanded="open" x-bind:aria-activedescendant="optionId(active)"
                                class="block min-h-11 w-full rounded-md border border-slate-200 bg-slate-50 py-2 ps-8 pe-3 text-sm text-[#0B0E14] placeholder:text-slate-500 focus:border-[#1B365D] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#C5A059]/40 lg:min-h-10 lg:w-40 xl:w-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder:text-slate-400 dark:focus:bg-slate-900 [&::-webkit-search-cancel-button]:cursor-pointer">
                            <span id="flight-search-help" class="sr-only">{{ __('Flight number, airport, tail number, or date. Press Enter for all results and advanced search.') }}</span>
                        </div>

                        <div id="flight-search-listbox" role="listbox" aria-label="{{ __('Matching flights') }}" hidden x-bind:hidden="! open"
                            class="absolute inset-x-4 top-full z-50 mt-1 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-lg sm:inset-x-6 lg:inset-x-auto lg:end-0 lg:mt-2 lg:w-96 dark:border-slate-700 dark:bg-slate-900">
                            <template x-for="(result, index) in results" :key="result.id">
                                <a x-bind:id="optionId(index)" x-bind:href="result.href" role="option" tabindex="-1" x-bind:aria-selected="active === index"
                                    @mouseenter="active = index"
                                    x-bind:class="active === index ? 'bg-[#E9F0F8] dark:bg-slate-800' : ''"
                                    class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 border-b border-slate-100 px-3 py-2 text-sm last:border-0 dark:border-slate-800">
                                    <span class="flex min-w-0 items-baseline gap-2">
                                        <span class="font-mono font-bold text-[#1B365D] dark:text-slate-100" x-text="result.designator"></span>
                                        <span class="truncate font-mono text-[#0B0E14] dark:text-slate-200" x-text="result.route"></span>
                                    </span>
                                    <span class="font-mono text-xs text-[#4A5568] dark:text-slate-400" x-text="result.date"></span>
                                    <span class="col-span-2 truncate text-xs text-[#4A5568] dark:text-slate-400" x-text="result.source + (result.matchedOn ? ' · Matched on ' + result.matchedOn : '')"></span>
                                </a>
                            </template>
                            <a x-show="total > 0" x-bind:id="optionId(results.length)" x-bind:href="href" role="option" tabindex="-1" x-bind:aria-selected="active === results.length"
                                @mouseenter="active = results.length"
                                x-bind:class="active === results.length ? 'bg-[#E9F0F8] dark:bg-slate-800' : ''"
                                class="flex items-center justify-between gap-2 px-3 py-2 text-sm font-semibold text-[#1B365D] dark:text-slate-100">
                                <span x-text="total === 1 ? 'See the match and advanced search' : 'See all ' + total + ' matches'"></span>
                                <x-heroicon-o-arrow-right class="h-4 w-4 shrink-0" aria-hidden="true" />
                            </a>
                            <p x-show="hint !== ''" x-text="hint" class="px-3 py-2 text-sm text-[#4A5568] dark:text-slate-300"></p>
                        </div>
                        <p class="sr-only" role="status" aria-live="polite" x-text="open ? (total > 0 ? total + ' matching flights' : hint) : ''"></p>
                    </form>
                </div>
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
