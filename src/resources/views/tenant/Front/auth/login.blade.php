<x-guest-layout>
  <!-- Session Status -->
  <x-auth-session-status :status="session('status')" class="mb-4" />
  {{-- Upcoming Maintenance Warning --}}
  <x-maintenance-warning />

  <h2 class="mb-6 text-center text-2xl font-semibold">{{ $tenant_name }} ログイン</h2>
  <form action="{{ route('tenant.front.users.check_login', ['tenant' => $tenant_name]) }}" method="POST">
    @csrf
    <input hidden id="tenant_name" name="tenant_name" type="text" value="{{ $tenant_name }}">
    <!-- Email Address -->
    <div>
      <x-input-label :value="__('ログインID')" for="login_id" />
      <x-text-input :value="is_array(old('login_id')) ? '' : old('login_id')" autocomplete="login_id" autofocus class="mt-1 block w-full" id="text"
        name="login_id" placeholder="{{ __('ログインID(半角英数)') }}" required type="text" />
      <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>

    <!-- Password -->
    <div class="mt-4">
      <x-input-label :value="__('パスワード')" for="password" />

      <x-text-input autocomplete="current-password" class="mt-1 block w-full" id="password" name="password"
        placeholder="{{ __('パスワード(半角英数)') }}" required type="password" />

      <x-input-error :messages="$errors->get('password')" class="mt-2" />
    </div>

    <div class="mt-4 flex items-center justify-end">

      <x-primary-button class="ms-3">
        {{ __('Log in') }}
      </x-primary-button>
    </div>
  </form>
</x-guest-layout>
