<x-guest-layout>
    <div class="flex flex-col gap-4 py-2" data-unsubscribe-page>
        @if ($unsubscribed)
            <h1 class="text-lg font-semibold text-[#1B365D] dark:text-slate-100">{{ __('You’re unsubscribed') }}</h1>
            <p role="status" class="text-sm text-gray-600 dark:text-gray-400">
                {{ __(':email won’t receive K4 Extractor product update emails. Account and security messages, such as sign-in codes, still arrive.', ['email' => $user->email]) }}
            </p>
            <p class="text-sm text-gray-600 dark:text-gray-400">
                {{ __('Changed your mind? Turn product updates back on from') }}
                <a href="{{ route('profile.edit') }}#email-preferences" class="rounded font-semibold text-[#1B365D] underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059] dark:text-slate-200">{{ __('your profile') }}</a>.
            </p>
        @else
            <h1 class="text-lg font-semibold text-[#1B365D] dark:text-slate-100">{{ __('Unsubscribe from product updates?') }}</h1>
            <p class="text-sm text-gray-600 dark:text-gray-400">
                {{ __(':email will stop receiving K4 Extractor product update emails. Account and security messages, such as sign-in codes, still arrive.', ['email' => $user->email]) }}
            </p>
            <form method="POST" action="{{ $confirmUrl }}">
                <x-primary-button class="min-h-11">{{ __('Unsubscribe') }}</x-primary-button>
            </form>
        @endif
    </div>
</x-guest-layout>
