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
    <div class="animate-pulse-slow shadow-xs h-16 w-16 rounded-full bg-gradient-to-r from-gray-400 to-gray-600 p-1">
      <div class="flex h-full w-full items-center justify-center rounded-full bg-white">
        <svg class="h-8 w-8 text-gray-500" fill="none" stroke-width="2" stroke="currentColor" viewBox="0 0 24 24">
          <path d="M19 14l-7 7m0 0l-7-7m7 7V3" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
      </div>
    </div>
  </div>

  <!-- Title -->
  <h1 class="mb-2 text-center text-lg font-semibold text-gray-900">{{ tenant_trans('503.text_001') }}</h1>

  <!-- Message -->
  <p class="mb-4 text-center text-sm text-gray-600">
    {{ tenant_trans('503.text_002') }}<br>{{ tenant_trans('503.text_003') }}</p>

  <!-- Error Code -->
  <p class="mb-6 text-center text-xs text-gray-500">エラーコード: 503</p>

  <!-- Buttons -->
  <div class="flex flex-col justify-center gap-2 sm:flex-row">
    <a class="rounded-md bg-gray-600 px-4 py-2 text-center text-sm text-white transition hover:bg-gray-700"
      href="{{ route('tenant.users.login', ['tenant' => $tenant_name]) }}">
      再度確認する
    </a>
    <a class="rounded-md border border-gray-300 px-4 py-2 text-center text-sm text-gray-600 transition hover:bg-gray-100"
      href="{{ url()->previous() }}">
      前のページへ
    </a>
  </div>

  <style>
    @keyframes pulse-slow {

      0%,
      100% {
        box-shadow: 0 0 0 0 rgba(107, 114, 128, 0.4);
      }

      50% {
        box-shadow: 0 0 0 10px rgba(107, 114, 128, 0);
      }
    }

    .animate-pulse-slow {
      animation: pulse-slow 2s infinite;
    }
  </style>
</x-guest-layout>
