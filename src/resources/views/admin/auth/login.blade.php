<x-guest-layout>
  <div class="sm:mx-auto sm:w-full sm:max-w-md">
    <!-- Logo/Brand -->
    <div class="flex justify-center">
      <div class="h-20 w-20 overflow-hidden rounded-full bg-gradient-to-r from-blue-500 to-indigo-600 p-1 shadow-lg">
        <div class="flex h-full w-full items-center justify-center rounded-full bg-white">
          <svg class="h-12 w-12 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"
            xmlns="http://www.w3.org/2000/svg">
            <path
              d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"
              stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
          </svg>
        </div>
      </div>
    </div>

    <h2 class="mt-6 text-center text-2xl font-extrabold text-gray-900">{{ tenant_trans('login.text_001') }}</h2>
  </div>

  <div class="mt-8">
    <!-- Session Status -->
    <x-auth-session-status :status="session('status')" class="mb-4" />

    <!-- Login Form with enhanced styling -->
    <form action="{{ route('admin.users.check_login') }}" class="space-y-6" method="POST">
      @csrf

      <!-- User ID Field -->
      <div class="space-y-2">
        <x-input-label :value="__('ユーザーID')" class="text-sm font-medium text-gray-700" for="login_id" />
        <div class="shadow-xs relative rounded-md">
          <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
            <svg class="h-5 w-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"
              xmlns="http://www.w3.org/2000/svg">
              <path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" stroke-linecap="round"
                stroke-linejoin="round" stroke-width="2"></path>
            </svg>
          </div>
          <x-text-input :value="is_array(old('login_id')) ? '' : old('login_id')" autocomplete="login_id" autofocus
            class="block w-full rounded-lg border-gray-300 pl-10 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"
            id="login_id" name="login_id" placeholder="{{ __('ユーザーIDを入力してください') }}" required type="text" />
        </div>
        <x-input-error :messages="$errors->get('login_id')" class="mt-2" />
      </div>

      <!-- Password Field -->
      <div class="space-y-2">
        <x-input-label :value="__('パスワード')" class="text-sm font-medium text-gray-700" for="password" />
        <div class="shadow-xs relative rounded-md">
          <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
            <svg class="h-5 w-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"
              xmlns="http://www.w3.org/2000/svg">
              <path
                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
                stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
            </svg>
          </div>
          <x-text-input autocomplete="current-password"
            class="block w-full rounded-lg border-gray-300 pl-10 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"
            id="password" name="password" placeholder="{{ __('パスワードを入力してください') }}" required type="password" />
        </div>
        <x-input-error :messages="$errors->get('password')" class="mt-2" />
      </div>

      <!-- Login Button -->
      <div>
        <button
          class="focus:outline-hidden group relative flex w-full justify-center rounded-lg border border-transparent bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white transition-all duration-200 ease-in-out hover:bg-indigo-700 focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
          type="submit">
          <span class="absolute inset-y-0 left-0 flex items-center pl-3">
            <svg class="h-5 w-5 text-indigo-500 group-hover:text-indigo-400" fill="none" stroke="currentColor"
              viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
              <path d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"
                stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
            </svg>
          </span>{{ tenant_trans('login.login') }}</button>
      </div>
    </form>
  </div>

  <!-- Add subtle animation -->
  <style>
    @keyframes fadeIn {
      from {
        opacity: 0;
        transform: translateY(-10px);
      }

      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    .sm\:mx-auto {
      animation: fadeIn 0.5s ease-out forwards;
    }

    form {
      animation: fadeIn 0.5s ease-out 0.2s forwards;
      opacity: 0;
    }

    @keyframes pulse {

      0%,
      100% {
        box-shadow: 0 0 0 0 rgba(79, 70, 229, 0.2);
      }

      50% {
        box-shadow: 0 0 0 15px rgba(79, 70, 229, 0);
      }
    }

    .bg-gradient-to-r {
      animation: pulse 2s infinite;
    }
  </style>
</x-guest-layout>
