@php use App\Enums\ACCESS; @endphp

<x-guest-layout>
  @php
    // Determine tenant name from request path
    $tenant_name = ACCESS::ADMIN->value;
    try {
        $segments = explode('/', request()->path());
        if (count($segments) >= 2) {
            if ($segments[0] === ACCESS::BACKEND->value && $segments[1] === ACCESS::ADMIN->value) {
                $tenant_name = ACCESS::ADMIN->value;
            } elseif ($segments[0] === ACCESS::BACKEND->value || $segments[0] === ACCESS::FRONTEND->value) {
                $tenant_name = $segments[1];
            }
        }
    } catch (\Throwable $e) {
        $tenant_name = ACCESS::ADMIN->value;
    }
  @endphp
  <!-- Icon -->
  <div class="mb-4 flex justify-center">
    <div class="animate-pulse-slow shadow-xs h-16 w-16 rounded-full bg-gradient-to-r from-yellow-400 to-yellow-600 p-1">
      <div class="flex h-full w-full items-center justify-center rounded-full bg-white">
        <svg class="h-8 w-8 text-yellow-500" fill="none" stroke-width="2" stroke="currentColor" viewBox="0 0 24 24">
          <path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
            stroke-linecap="round" stroke-linejoin="round" />
        </svg>
      </div>
    </div>
  </div>

  <!-- Title -->
  <h1 class="mb-2 text-center text-lg font-semibold text-gray-900">{{ tenant_trans('401.text_001') }}</h1>

  <!-- Message -->
  <p class="mb-4 text-center text-sm text-gray-600">
    {{ tenant_trans('401.text_002') }}<br>{{ tenant_trans('401.text_003') }}</p>

  <!-- Error Code -->
  <p class="mb-6 text-center text-xs text-gray-500">エラーコード: 401</p>

  <!-- Buttons -->
  <div class="flex flex-col justify-center gap-2 sm:flex-row">
    <a class="rounded-md bg-yellow-600 px-4 py-2 text-center text-sm text-white transition hover:bg-yellow-700"
      href="{{ route('tenant.users.login', ['tenant' => $tenant_name]) }}">
      ログインする
    </a>
    <a class="rounded-md border border-gray-300 px-4 py-2 text-center text-sm text-yellow-600 transition hover:bg-gray-100"
      href="{{ url()->previous() }}">
      前のページへ
    </a>
  </div>

  <style>
    @keyframes pulse-slow {

      0%,
      100% {
        box-shadow: 0 0 0 0 rgba(251, 191, 36, 0.4);
      }

      50% {
        box-shadow: 0 0 0 10px rgba(251, 191, 36, 0);
      }
    }

    .animate-pulse-slow {
      animation: pulse-slow 2s infinite;
    }
  </style>
</x-guest-layout>
