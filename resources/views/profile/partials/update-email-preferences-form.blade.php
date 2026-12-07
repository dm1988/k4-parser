<section id="email-preferences">
    <header>
        <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
            {{ __('Email Preferences') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            {{ __('Account and security messages, such as sign-in codes, are always sent.') }}
        </p>
    </header>

    <form method="post" action="{{ route('profile.email-preferences.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        <div>
            <input type="hidden" name="marketing_emails" value="0">
            <label for="marketing_emails" class="flex min-h-11 items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                <input id="marketing_emails" name="marketing_emails" type="checkbox" value="1" @checked(old('marketing_emails', $user->receivesMarketingEmails())) aria-describedby="marketing-emails-help" class="rounded border-gray-300 text-[#1B365D] checked:bg-current focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900">
                {{ __('Product updates') }}
            </label>
            <p id="marketing-emails-help" class="mt-2 text-sm text-gray-600 dark:text-gray-400">{{ __('Occasional emails about new features and improvements to K4 Extractor.') }}</p>
            <x-input-error class="mt-2" :messages="$errors->get('marketing_emails')" />
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            @if (session('status') === 'email-preferences-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-gray-600 dark:text-gray-400"
                >{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>
