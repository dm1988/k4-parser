<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
            {{ __('Profile') }}
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="bg-white p-4 shadow dark:bg-gray-900 dark:shadow-black/20 sm:rounded-lg sm:p-6">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="bg-white p-4 shadow dark:bg-gray-900 dark:shadow-black/20 sm:rounded-lg sm:p-6">
                <div class="max-w-xl">
                    @include('profile.partials.update-email-preferences-form')
                </div>
            </div>

            <div class="bg-white p-4 shadow dark:bg-gray-900 dark:shadow-black/20 sm:rounded-lg sm:p-6">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            <div class="bg-white p-4 shadow dark:bg-gray-900 dark:shadow-black/20 sm:rounded-lg sm:p-6">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
