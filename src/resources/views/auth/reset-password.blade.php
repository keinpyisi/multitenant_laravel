<x-guest-layout>
  <form action="{{ route('password.store') }}" method="POST">
    @csrf

    <!-- Password Reset Token -->
    <input name="token" type="hidden" value="{{ $request->route('token') }}">

    <!-- Email Address -->
    <div>
      <x-input-label :value="__('Email')" for="email" />
      <x-text-input :value="old('email', $request->email)" autocomplete="username" autofocus class="mt-1 block w-full" id="email"
        name="email" required type="email" />
      <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>

    <!-- Password -->
    <div class="mt-4">
      <x-input-label :value="__('Password')" for="password" />
      <x-text-input autocomplete="new-password" class="mt-1 block w-full" id="password" name="password" required
        type="password" />
      <x-input-error :messages="$errors->get('password')" class="mt-2" />
    </div>

    <!-- Confirm Password -->
    <div class="mt-4">
      <x-input-label :value="__('Confirm Password')" for="password_confirmation" />

      <x-text-input autocomplete="new-password" class="mt-1 block w-full" id="password_confirmation"
        name="password_confirmation" required type="password" />

      <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
    </div>

    <div class="mt-4 flex items-center justify-end">
      <x-primary-button>
        {{ __('Reset Password') }}
      </x-primary-button>
    </div>
  </form>
</x-guest-layout>
