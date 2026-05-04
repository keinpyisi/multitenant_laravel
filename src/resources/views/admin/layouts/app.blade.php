<!DOCTYPE html>
<html class="h-full scroll-smooth" lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  <meta charset="utf-8" />
  <meta content="width=device-width, initial-scale=1" name="viewport" />
  <meta content="{{ csrf_token() }}" name="csrf-token" />
  <meta content="light" name="color-scheme" />
  <meta content="#ffffff" name="theme-color" />

  <title>{{ $title ?? config('app.name', 'Laravel') }}</title>

  {{-- Fonts --}}
  <link href="https://fonts.bunny.net" rel="preconnect" />
  <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

  @php
    use App\Enums\ACCESS;
    $accessEnums = collect(ACCESS::cases())->mapWithKeys(fn($case) => [$case->name => $case->value]);
  @endphp
  <script>
    window.Laravel = {
      success: @json(session('success')),
      error: @json(session('error')),
      access: @json($accessEnums),
    };
    window.Lang = @json(__('lang'));
    window.APP_DEBUG = @js(config('app.debug'));
  </script>

  {{-- Core assets --}}
  @vite(['resources/css/app.css', 'resources/js/app.js'])

  {{-- Optional per-page assets --}}
  @isset($header_js_defines)
    @vite($header_js_defines)
  @endisset
  @isset($header_css_defines)
    @vite($header_css_defines)
  @endisset

  {{-- Optional per-page JS variables --}}
  @if (!empty($header_js_variables ?? null))
    <script>
      (function(vars) {
        for (const k in vars) {
          if (Object.hasOwn(vars, k)) window[k] = vars[k];
        }
      })(@json($header_js_variables));
    </script>
  @endif

  {{-- Focus styles + reduced-motion --}}
  <style>
    :root {
      --ring: 2px;
      --ring-offset: 2px;
    }

    :focus-visible {
      outline: none;
      box-shadow:
        0 0 0 var(--ring-offset) rgba(0, 0, 0, 0),
        0 0 0 calc(var(--ring)) rgb(16 185 129);
      /* emerald-500 */
    }

    @media (prefers-reduced-motion: reduce) {
      * {
        animation-duration: .001ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .001ms !important;
        scroll-behavior: auto !important;
      }
    }
  </style>
</head>

<body class="font-inter h-full bg-white text-gray-800 antialiased" x-data="{ sidebarOpen: false, sidebarExpanded: JSON.parse(localStorage.getItem('sidebar-expanded') ?? 'true') }" x-init="$watch('sidebarExpanded', v => {
    localStorage.setItem('sidebar-expanded', JSON.stringify(v));
    document.documentElement.toggleAttribute('data-sidebar-expanded', v);
});
document.documentElement.toggleAttribute('data-sidebar-expanded', sidebarExpanded);">
  <!-- Skip link -->
  <a class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-[100000] focus:rounded-lg focus:bg-black focus:px-3 focus:py-2 focus:text-white"
    href="#main">{{ tenant_trans('app.text_001') }}</a>

  <!-- Page wrapper -->
  <div class="flex min-h-screen overflow-hidden">
    <x-admin::app.sidebar :variant="$attributes['sidebarVariant'] ?? null" />

    <!-- Content area -->
    <div class="relative flex flex-1 flex-col overflow-y-auto overflow-x-hidden">
      <x-admin::app.header :variant="$attributes['headerVariant'] ?? null" />

      <main class="grow" id="main">
        {{ $slot }}
      </main>

      <!-- Footer -->
      <footer class="mt-auto border-t border-gray-200 bg-gray-50">
        <div class="mx-auto flex max-w-screen-2xl items-center justify-between gap-3 px-4 py-4 text-sm text-gray-600">
          <div class="flex items-center gap-2">
            <span>&copy; 2025</span>
            <a class="font-medium text-blue-600 hover:underline" href="https://ascon.co.jp/">
              ASCON Co.,Ltd. All Rights Reserved.
            </a>
          </div>
          @isset($currentTenant)
            <span
              class="inline-flex items-center gap-2 rounded-full border border-emerald-300/60 bg-emerald-50 px-3 py-1 text-xs text-emerald-700">
              <i class="fa fa-building"></i> {{ $currentTenant->client_name ?? ($currentTenant->domain ?? 'Tenant') }}
            </span>
          @endisset
        </div>
      </footer>
    </div>
  </div>

  <!-- Portals -->
  <div id="portal-root"></div>
  <div id="tooltip-root"></div>

  <noscript>
    <div class="fixed inset-x-0 top-0 z-[100000] bg-red-600 py-2 text-center text-white">
      {{ tenant_trans('app.text_002') }}</div>
  </noscript>
</body>

</html>
