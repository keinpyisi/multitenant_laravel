<x-guest-layout>
  <!-- Session Status -->
  <x-auth-session-status :status="session('status')" class="mb-4" />

  <form action="{{ route('login') }}" method="POST">
    @csrf

    <!-- Email Address -->
    <div>
      <x-input-label :value="__('Email')" for="email" />
      <x-text-input :value="old('email')" autocomplete="username" autofocus class="mt-1 block w-full" id="email"
        name="email" required type="email" />
      <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>

    <!-- Password -->
    <div class="mt-4">
      <x-input-label :value="__('Password')" for="password" />

      <x-text-input autocomplete="current-password" class="mt-1 block w-full" id="password" name="password" required
        type="password" />

      <x-input-error :messages="$errors->get('password')" class="mt-2" />
    </div>

    <div class="mt-4 flex items-center justify-end">

      <x-primary-button class="ms-3">
        {{ __('Log in') }}
      </x-primary-button>
    </div>
  </form>
</x-guest-layout>
