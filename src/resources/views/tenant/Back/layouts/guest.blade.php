<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  <meta charset="utf-8">
  <meta content="width=device-width, initial-scale=1" name="viewport">
  <meta content="{{ csrf_token() }}" name="csrf-token">

  <title>{{ config('app.name', 'Laravel') }}</title>

  {{-- Google Tag Manager --}}
  @php
    $gtm = request()->input('gtm', []);
    if (!is_array($gtm)) {
        $gtm = [];
    }
    $ga4Id = $gtm['GA4_ID'] ?? '';
    if (is_array($ga4Id)) {
        $ga4Id = '';
    }
  @endphp
  @if (!empty($ga4Id))
    <!-- Google tag (gtag.js) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga4Id }}"></script>
    <script>
      window.dataLayer = window.dataLayer || [];

      function gtag() {
        dataLayer.push(arguments);
      }
      gtag('js', new Date());
      gtag('config', '{{ $ga4Id }}');
    </script>
  @endif
  <script>
    window.Laravel = {
      success: @json(session('success')),
      error: @json(session('error')),
      lang: @json(app()->getLocale())
    };
    window.Lang = @json(__('lang')); // Assuming 'lang' is your language file
    window.langs = (jpOrKey, en) => {
      // 1. If only one arg, treat it as a key for window.Lang (e.g. lang.ok)
      if (en === undefined) {
        const key = jpOrKey.startsWith('lang.') ? jpOrKey.slice(5) : jpOrKey;
        return window.Lang?.[key] || jpOrKey;
      }
      // 2. Pick between JP/EN based on current locale
      return window.Laravel.lang === 'en' ? en : jpOrKey;
    };
  </script>

  <!-- Fonts -->
  <link href="https://fonts.bunny.net" rel="preconnect">
  <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

  @php
    use App\Http\Facades\TenantContext;
    $tenantParam = TenantContext::get('tenant_name') ?? 'admin'; // or however you capture {tenant}
  @endphp
  <link href="{{ route('tenant.favicon.svg', ['tenant' => $tenantParam]) }}?v={{ now()->timestamp }}" rel="icon"
    type="image/svg+xml">

  <!-- Scripts -->
  @vite(['resources/css/tenants/app.css', 'resources/js/app.js'])
  <!-- Include additional JS from child view if provided -->
  @if (isset($header_js_defines) && !empty($header_js_defines))
    @vite($header_js_defines)
  @endif
  @if (isset($header_css_defines) && !empty($header_css_defines))
    @vite($header_css_defines)
  @endif
  @if (isset($header_js_variables) && !empty($header_js_variables))
    <script>
      (function() {
        var jsVars = @json($header_js_variables);
        for (var key in jsVars) {
          if (jsVars.hasOwnProperty(key)) {
            window[key] = jsVars[key];
          }
        }
      })();
    </script>
  @endif
</head>

@php
  $isDark = $theme['is_dark'] ?? false;
  $headingText = $neutral['textStrong'] ?? 'text-gray-900';
  $surfaceBase = $surface['base'] ?? 'bg-gray-50';
  $surfaceCard = $surface['card'] ?? 'bg-white';
@endphp

<body class="{{ $headingText }} font-sans antialiased">
  {{-- Google Tag Manager (noscript) --}}
  @if (!empty($ga4Id))
    <noscript><iframe height="0" src="https://www.googletagmanager.com/ns.html?id={{ $ga4Id }}"
        style="display:none;visibility:hidden" width="0"></iframe></noscript>
  @endif
  <div class="{{ $surfaceBase }} flex min-h-screen flex-col items-center pt-6 sm:justify-center sm:pt-0">
    <div class="{{ $surfaceCard }} shadow-xs mt-6 w-full overflow-hidden px-6 py-4 sm:max-w-md sm:rounded-lg">
      {{ $slot }}
    </div>
  </div>
</body>

</html>
