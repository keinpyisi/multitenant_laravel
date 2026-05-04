<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>

  <meta charset="utf-8">
  <meta content="width=device-width, initial-scale=1.0" name="viewport">
  <meta content="{{ csrf_token() }}" name="csrf-token">

  <title>{{ config('app.name', 'Laravel') }}</title>

  {{-- Google Tag Manager --}}
  @php
    $gtm = request()->input('gtm', []);
    $ga4Id = $gtm['GA4_ID'] ?? '';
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

  @php
    use App\Http\Facades\TenantContext;
    $tenantParam = TenantContext::get('tenant_name'); // or however you capture {tenant}
  @endphp
  <link href="{{ route('tenant.favicon.svg', ['tenant' => $tenantParam]) }}?v={{ now()->timestamp }}" rel="icon"
    type="image/svg+xml">

  <!-- Fonts -->
  @php

    use App\Enums\ACCESS;
    $accessEnums = collect(ACCESS::cases())->mapWithKeys(fn($case) => [$case->name => $case->value]);

    // --- Theme fallbacks (shared via theme_vars.php) ---
    // If for some reason sharing failed, keep safe defaults.
    $surface = $surface ?? [
        'base' => 'bg-gray-50',
        'muted' => 'bg-gray-50',
        'panel' => 'bg-white/90',
        'card' => 'bg-white',
    ];
    $rounded = $rounded ?? 'rounded-md';
    // Get tenant's button color as fallback instead of hardcoded emerald
$tenantBtnColor =
    \App\Http\Facades\TenantContext::get(\App\Enums\TenantContextKey::BRAND_PRIMARY->value) ??
    (\App\Http\Facades\TenantContext::get(\App\Enums\TenantContextKey::BUTTON_COLOR->value) ?? 'bg-emerald-600');
$btn = $btn ?? "{$tenantBtnColor} text-white px-3.5 py-2 rounded-md";
$btnGhost = $btnGhost ?? 'border border-gray-300 bg-white text-gray-800 px-3.5 py-2 rounded-md';
$accent = $accent ?? ['btn' => $btn, 'btnGhost' => $btnGhost];
$success = $success ?? ['btn' => $btn, 'btnGhost' => $btnGhost];
$warning = $warning ?? ['btn' => $btn, 'btnGhost' => $btnGhost];
$danger = $danger ?? ['btn' => $btn, 'btnGhost' => $btnGhost];
$info = $info ?? ['btn' => $btn, 'btnGhost' => $btnGhost];
$theme = $theme ?? ['bg_base' => $tenantBtnColor, 'focus_ring' => 'focus-visible:ring-emerald-500'];
$userStores = [];

if (function_exists('current_user') && ($user = current_user())) {
    $userStores = $user
        ->stores()
        ->with([
            'store' => function ($q) {
                $q->select(['store_id', 'store_name', 'store_cd', 'del_flag'])->with([
                    'storeMainCategoryPrices' => function ($sq) {
                        // Only load necessary columns for budget check
                        $sq->select([
                            'id',
                            'store_store_id',
                            'product_main_category_id',
                            'year_month',
                            'price',
                            'used_monthly_price',
                            ]);
                        },
                    ]);
                },
            ])
            ->get();
    }
  @endphp

  <script>
    @php
      $tenantEnums = collect(\App\Enums\Tenant::cases())->mapWithKeys(fn($case) => [$case->name => $case->value]);
    @endphp
    window.Laravel = {
      success: @json(session('success')),
      error: @json(session('error')),
      access: @json($accessEnums),
      tenants: @json($tenantEnums),
      lang: @json(app()->getLocale())
    };
    window.Lang = @json(__('lang'));
    window.IndexLang = @json(__('index'));
    window.tenant_trans = function(key) {
      if (typeof key === 'string' && key.startsWith('index.') && window.IndexLang) {
        const subKey = key.slice(6);
        return window.IndexLang[subKey] != null ? window.IndexLang[subKey] : key;
      }
      return window.Lang?.[key] != null ? window.Lang[key] : key;
    };
    window.tenant = Object.assign(
      @json(request()->query(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), {
        tenant_name: @json(request()->input('tenant_name', $tenantParam ?? ''))
      }
    );
    window.langs = (jpOrKey, en) => {
      // 1. If only one arg, treat it as a key for window.Lang (e.g. lang.ok)
      if (en === undefined) {
        const key = jpOrKey.startsWith('lang.') ? jpOrKey.slice(5) : jpOrKey;
        return window.Lang?.[key] || jpOrKey;
      }
      // 2. Pick between JP/EN based on current locale
      return window.Laravel.lang === 'en' ? en : jpOrKey;
    };
    window.authUserId = @json(auth('tenants')->id());
    window.shouldEnableEcho = @json(env('WEBSOCKETS_ENABLED', false));
    window.now_path = @json(ACCESS::BACKEND->value);
    window.sidebars = @json(trans('sidebar'));
    window.TenantLang = @json(request()->input('translations')[app()->getLocale()] ?? []);
    window.userStores = @json($userStores);
    window.userStoreIds = @json(collect($userStores)->map(fn($s) => (int) ($s->store?->store_id ?? 0))->filter()->values());

    window.onerror = function(message, source, lineno, colno, error) {
      console.error("Alpine JS Error", {
        message,
        source,
        lineno,
        colno,
        error
      });
    };
    window.UserPermissions = @json(request()->input('UserPermissions') ?? []);
    window.APP_DEBUG = @js(config('app.debug'));
    // ---------- THEME to JS ----------
    // Everything below comes from theme_vars.php (already View::share'd)
    window.Theme = {
      // primary palette (back-compat bundles also at root)
      theme: @json($theme ?? []),
      bg: @json($bg ?? []),
      text: @json($text ?? []),
      ring: @json($ring ?? []),
      border: @json($border ?? []),

      // primary quick bundles
      btn: @json($btn ?? ''),
      btnGhost: @json($btnGhost ?? ''),
      chipSoft: @json($chipSoft ?? ''),
      badgeSoft: @json($badgeSoft ?? ''),

      // statuses & accent palettes (each has same structure as primary build)
      accent: @json($accent ?? []),
      success: @json($success ?? []),
      warning: @json($warning ?? []),
      danger: @json($danger ?? []),
      info: @json($info ?? []),

      // quick buttons per palette
      btnAccent: @json($btnAccent ?? ($accent['btn'] ?? '')),
      btnAccentGhost: @json($btnAccentGhost ?? ($accent['btnGhost'] ?? '')),
      btnSuccess: @json($btnSuccess ?? ($success['btn'] ?? '')),
      btnSuccessGhost: @json($btnSuccessGhost ?? ($success['btnGhost'] ?? '')),
      btnWarning: @json($btnWarning ?? ($warning['btn'] ?? '')),
      btnWarningGhost: @json($btnWarningGhost ?? ($warning['btnGhost'] ?? '')),
      btnDanger: @json($btnDanger ?? ($danger['btn'] ?? '')),
      btnDangerGhost: @json($btnDangerGhost ?? ($danger['btnGhost'] ?? '')),
      btnInfo: @json($btnInfo ?? ($info['btn'] ?? '')),
      btnInfoGhost: @json($btnInfoGhost ?? ($info['btnGhost'] ?? '')),

      // neutral / surface / radius
      neutral: @json($neutral ?? []),
      surface: @json($surface ?? []),
      rounded: @json($rounded ?? 'rounded-md'),

      // for debugging/telemetry
      config: @json($config ?? []),
    };

    window.makePager = function(cp, lp, W = 2) {
      cp = parseInt(cp, 10) || 1;
      lp = parseInt(lp, 10) || 1;

      let keep = new Set();
      keep.add(1);
      keep.add(lp);

      // Always show page 2 if possible (optional, but matches previous logic if expected)
      if (lp >= 2) keep.add(2);
      // Always show 2nd to last if possible
      if (lp > 1) keep.add(lp - 1);

      // Add window around current page
      for (let p = cp - W; p <= cp + W; p++) {
        if (p > 0 && p <= lp) keep.add(p);
      }

      // Convert to a sorted array of unique numbers
      const pages = Array.from(keep)
        .filter(p => Number.isInteger(p) && p >= 1 && p <= lp)
        .sort((a, b) => a - b);

      const out = [];
      for (let i = 0; i < pages.length; i++) {
        // Add ellipsis if there is a gap > 1
        if (i > 0) {
          const prev = pages[i - 1];
          const curr = pages[i];
          if (curr - prev > 1) {
            out.push('…');
          }
        }
        out.push(pages[i]);
      }
      return out;
    };
  </script>

  <!-- Scripts -->
  @vite(['resources/css/tenants/app.css', 'resources/js/tenants/app.js'])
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
  @stack('styles')
</head>

{{-- Use themed surface + keep any utility you like --}}

<body class="{{ $surface['base'] ?? 'bg-gray-50' }} h-screen overflow-hidden antialiased">
  {{-- Google Tag Manager (noscript) --}}
  @if (!empty($ga4Id))
    <noscript><iframe height="0" src="https://www.googletagmanager.com/ns.html?id={{ $ga4Id }}"
        style="display:none;visibility:hidden" width="0"></iframe></noscript>
  @endif
  <div @back:close-mobile-sidebar.window="mobileSidebarOpen = false"
    @back:toggle-mobile-sidebar.window="mobileSidebarOpen = !mobileSidebarOpen" class="flex h-screen"
    x-data="{ mobileSidebarOpen: false }">
    <div class="hidden lg:flex">
      <x-back-sidebar />
    </div>

    <div class="fixed inset-0 z-[12200] lg:hidden" style="z-index: 12200;" x-cloak x-show="mobileSidebarOpen">
      <div @click="mobileSidebarOpen = false" class="absolute inset-0 z-[12200] bg-black/60" style="z-index: 12200;">
      </div>
      <div class="relative z-[12210] h-full max-w-[18rem] bg-white shadow-2xl" style="z-index: 12210;">
        <x-back-sidebar />
      </div>
    </div>
    <!-- メインコンテンツ -->
    <div class="relative z-0 flex min-h-0 flex-1 flex-col overflow-hidden">
      <x-back-header />
      <!-- メインコンテンツエリア -->
      <main class="relative z-0 min-h-0 flex-1 overflow-y-auto bg-inherit">
        @yield('content')
      </main>
    </div>
  </div>
  <x-back::global_loading />
  @stack('scripts')
</body>

</html>
