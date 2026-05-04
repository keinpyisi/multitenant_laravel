<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  <meta charset="utf-8">
  <meta content="width=device-width, initial-scale=1" name="viewport">
  <meta content="{{ csrf_token() }}" name="csrf-token">

  <title>{{ config('app.name', 'Laravel') }}</title>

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
    window.shouldEnableEcho = @json(env('WEBSOCKETS_ENABLED', false));
  </script>
  <!-- Scripts -->
  @vite(['resources/css/tenants/app.css', 'resources/js/tenants/app.js'])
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

<body>

</body>

</html>
