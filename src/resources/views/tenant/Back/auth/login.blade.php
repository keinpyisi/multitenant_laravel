<x-back-guest-layout>
  @php
    // Safe logo resolution (avoid optional([...]) array access)
    $settings = request()->input('settings', []);
    if (!is_array($settings)) {
        $settings = [];
    }
    $logoPath = $settings['logo'] ?? null;
    if (is_array($logoPath)) {
        $logoPath = null;
    }
    $logoName = is_string($logoPath) && !empty($logoPath) ? basename($logoPath) : null;
    $clientName = $settings['client_name'] ?? ($tenant_name ?? '');
    if (is_array($clientName)) {
        $clientName = (string) ($tenant_name ?? '');
    }

    // Cache-bust once per render
    $dt = now()->format('His');

    // Public logo URL (when present)
    $logoUrl = $logoName ? "/tenant/logo/{$tenant_name}/{$logoName}?dt={$dt}" : null;

    // --- Theme Variables ---
    $isDark = $theme['is_dark'] ?? false;
    $headingText = $neutral['textStrong'] ?? 'text-gray-900';
    $subtleText = $neutral['textSubtle'] ?? 'text-gray-700';
    $mutedText = $neutral['textMuted'] ?? 'text-gray-500';
    $panelBorder = $neutral['border'] ?? 'border-gray-200';
    $surfaceCard = $surface['card'] ?? 'bg-white';
    $bgSoft = $neutral['bgSoft'] ?? 'bg-gray-50';
    $focusRing = $theme['focus_ring'] ?? 'focus-visible:ring-emerald-500';
    $focusBorder = $border['500'] ?? 'focus:border-emerald-500';
    $focusRing200 = $ring['200'] ?? 'focus:ring-emerald-200';
    $brandText = $text['600'] ?? 'text-emerald-600';
    $brandBg = $bgClass ?? 'bg-emerald-600';
  @endphp

  <div class="sm:mx-auto sm:w-full sm:max-w-md">
    <!-- Logo / Client -->
    <div class="flex justify-center">
      <div class="overflow-hidden p-1">
        <div class="flex items-center justify-center p-2">
          @if ($logoUrl)
            <img alt="{{ $clientName }} Logo" class="max-h-28" src="{{ $logoUrl }}">
          @else
            <div class="{{ $headingText }} text-2xl font-bold">
              {{ $clientName }}
            </div>
          @endif
        </div>
      </div>
    </div>

    <h2 class="{{ $headingText }} mt-6 text-center text-2xl font-bold">{{ tenant_trans('login.login') }}</h2>
  </div>

  {{-- Upcoming Maintenance Warning --}}
  <div class="sm:mx-auto sm:w-full sm:max-w-md">
    <x-maintenance-warning />
  </div>

  <div class="mt-8">
    <!-- Session Status -->
    <x-auth-session-status :status="session('status')" class="mb-4" />

    <!-- Error summary (top) -->
    @if ($errors->any())
      <div
        class="{{ $rounded }} {{ $danger['border200'] ?? 'border-red-200' }} {{ $danger['bgSoft'] ?? 'bg-red-50' }} {{ $danger['text700'] ?? 'text-red-700' }} mb-4 border border-gray-200 p-3 text-sm">
        <p class="font-medium">{{ tenant_trans('login.text_007') }}</p>
        <ul class="mt-1 list-disc pl-5">
          @foreach ($errors->all() as $e)
            <li>{{ $e }}</li>
          @endforeach
        </ul>
      </div>
    @endif

    <!-- Login Form (NO Alpine) -->
    <form action="{{ route('tenant.users.check_login', ['tenant' => $tenant_name]) }}"
      class="envelope {{ $rounded }} {{ $panelBorder }} {{ $surfaceCard }} relative space-y-6 overflow-hidden border border-gray-200 p-8 shadow-xl"
      id="loginForm" method="POST" novalidate>
      @csrf
      <input id="tenant_name" name="tenant_name" type="hidden" value="{{ $tenant_name }}">

      <!-- top brand bar -->
      <div class="{{ $brandBg }} absolute left-0 top-0 h-1 w-full"></div>

      <!-- User ID -->
      <div class="space-y-2">
        <x-input-label class="{{ $subtleText }} text-sm font-medium" for="login_id"
          value="{{ tenant_trans('lang.login_id_label') }}" />
        <div class="relative">
          <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
            <svg class="{{ $mutedText }} h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" stroke-linecap="round"
                stroke-linejoin="round" stroke-width="2" />
            </svg>
          </div>

          <x-text-input autocomplete="username"
            class="{{ $panelBorder }} {{ $surfaceCard }} {{ $focusBorder }} {{ $focusRing200 }} focus:outline-hidden block w-full rounded-lg border-2 py-2.5 pl-10 text-base transition-all duration-200 focus:ring-2"
            id="login_id" inputmode="email" name="login_id" placeholder="{{ tenant_trans('login.text_004') }}"
            required tabindex="1" type="text"
            value="{{ is_array(old('login_id')) ? '' : old('login_id', '') }}" />
        </div>
      </div>

      <!-- Password -->
      <div class="space-y-2">
        <x-input-label class="{{ $subtleText }} text-sm font-medium" for="password"
          value="{{ tenant_trans('lang.password_label') }}" />
        <div class="relative">
          <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
            <svg class="{{ $mutedText }} h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path
                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
                stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
            </svg>
          </div>

          <!-- Toggle button (works without Alpine) -->
          <button aria-label="{{ tenant_trans('login.text_011') }}" aria-pressed="false"
            class="{{ $mutedText }} hover:{{ $subtleText }} absolute inset-y-0 right-0 flex items-center pr-3"
            id="togglePwdBtn" tabindex="3" type="button">
            <!-- Eye icon (show when hidden) -->
            <svg class="h-5 w-5" fill="none" id="eyeOpen" stroke="currentColor" viewBox="0 0 24 24">
              <path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" stroke-linecap="round" stroke-linejoin="round"
                stroke-width="2" />
              <path
                d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"
                stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
            </svg>

            <!-- Eye off icon (show when visible) -->
            <svg class="hidden h-5 w-5" fill="none" id="eyeClosed" stroke="currentColor" viewBox="0 0 24 24">
              <path d="M13.875 18.825A10.05 10.05 0 0112 19c-4.477 0-8.268-2.943-9.542-7a9.98 9.98 0 012.274-3.99"
                stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
              <path d="M6.1 6.1A9.96 9.96 0 0112 5c4.477 0 8.268 2.943 9.542 7a9.98 9.98 0 01-1.249 2.527"
                stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
              <path d="M15 12a3 3 0 00-3-3M3 3l18 18" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
            </svg>
          </button>

          <!-- Password input -->
          <x-text-input autocomplete="current-password"
            class="{{ $panelBorder }} {{ $surfaceCard }} {{ $focusBorder }} {{ $focusRing200 }} focus:outline-hidden block w-full rounded-lg border-2 py-2.5 pl-10 pr-10 text-base transition-all duration-200 focus:ring-2"
            id="password" name="password" placeholder="{{ tenant_trans('login.text_006') }}" required tabindex="2"
            type="password" />
        </div>

        <!-- CapsLock warning (optional UI) -->
        <p class="hidden text-xs text-amber-700" id="capsWarning">{{ tenant_trans('login.text_008') }}</p>
      </div>

      <!-- Remember + Forgot -->
      <div class="flex items-center justify-between">
        <label class="{{ $subtleText }} inline-flex select-none items-center gap-2 text-sm">
          <input
            class="{{ $brandText }} {{ $focusRing200 }} {{ $panelBorder }} {{ $surfaceCard }} h-4 w-4 rounded-sm border focus:ring-2"
            id="remember" name="remember" type="checkbox">
          <span>{{ tenant_trans('login.text_009') }}</span>
        </label>

        @if (Route::has('tenant.password.request'))
          <a class="{{ $brandText }} text-sm hover:underline"
            href="{{ route('tenant.password.request', ['tenant' => $tenant_name]) }}">
            {{ tenant_trans('lang.forgot_password') }}
          </a>
        @endif
      </div>

      <!-- Submit -->
      <div class="flex justify-center pt-2">
        <button
          class="{{ $btn ?? ($theme['btn'] ?? ($brandBg . ' inline-flex items-center justify-center gap-2 rounded-lg px-8 py-3 text-base font-semibold text-white shadow-lg transition-all duration-200 hover:brightness-105 hover:shadow-xl focus:outline-hidden focus:ring-2 focus:ring-offset-2 ' . $focusRing ?? 'inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-600 px-8 py-3 text-base font-semibold text-white shadow-lg transition-all duration-200 hover:brightness-105 hover:shadow-xl focus:outline-hidden focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2')) }} !w-auto min-w-[12rem]"
          id="submitBtn" type="submit">
          <!-- Spinner (hidden by default) -->
          <svg aria-hidden="true" class="hidden h-4 w-4 animate-spin" fill="none" id="spinner"
            viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke-width="3" stroke="currentColor">
            </circle>
            <path class="opacity-75" d="M4 12a8 8 0 018-8" stroke-width="3" stroke="currentColor"></path>
          </svg>

          <span id="submitText">{{ tenant_trans('login.login') }}</span>
        </button>
      </div>

      @if ($errors->get('login_lock_message'))
        <div
          class="{{ $rounded }} {{ $danger['border'] ?? 'border-red-200' }} {{ $danger['bgSoft'] ?? 'bg-red-50' }} {{ $danger['text']['700'] ?? 'text-red-700' }} border border-gray-200 p-3 text-sm">
          {{ implode(', ', $errors->get('login_lock_message')) }}
        </div>
      @endif
    </form>

    <script>
      (function() {
        // -----------------------------
        // Elements
        // -----------------------------
        const tenant = @json($tenant_name);
        const form = document.getElementById('loginForm');
        const loginIdEl = document.getElementById('login_id');
        const pwdEl = document.getElementById('password');
        const rememberEl = document.getElementById('remember');

        const toggleBtn = document.getElementById('togglePwdBtn');
        const eyeOpen = document.getElementById('eyeOpen');
        const eyeClosed = document.getElementById('eyeClosed');

        const capsWarning = document.getElementById('capsWarning');

        const submitBtn = document.getElementById('submitBtn');
        const spinner = document.getElementById('spinner');
        const submitText = document.getElementById('submitText');

        // -----------------------------
        // Password show/hide
        // -----------------------------
        let showPwd = false;

        function setPwdVisible(visible) {
          showPwd = !!visible;
          pwdEl.type = showPwd ? 'text' : 'password';

          // toggle icons
          if (showPwd) {
            eyeOpen.classList.add('hidden');
            eyeClosed.classList.remove('hidden');
            toggleBtn.setAttribute('aria-pressed', 'true');
          } else {
            eyeClosed.classList.add('hidden');
            eyeOpen.classList.remove('hidden');
            toggleBtn.setAttribute('aria-pressed', 'false');
          }
        }

        toggleBtn.addEventListener('click', function() {
          setPwdVisible(!showPwd);
          // keep focus for better UX
          pwdEl.focus({
            preventScroll: true
          });
        });

        // init state
        setPwdVisible(false);

        // -----------------------------
        // CapsLock warning (optional)
        // -----------------------------
        function updateCapsWarning(e) {
          try {
            const on = e && e.getModifierState ? e.getModifierState('CapsLock') : false;
            if (on) capsWarning.classList.remove('hidden');
            else capsWarning.classList.add('hidden');
          } catch (_) {
            capsWarning.classList.add('hidden');
          }
        }

        pwdEl.addEventListener('keydown', updateCapsWarning, true);
        pwdEl.addEventListener('keyup', updateCapsWarning, true);
        pwdEl.addEventListener('blur', function() {
          capsWarning.classList.add('hidden');
        });

        // -----------------------------
        // Submit loading state + optional stash
        // -----------------------------
        let submitting = false;
        const KEY = 'LOGIN_CREDS';

        function setSubmitting(on) {
          submitting = !!on;
          if (submitting) {
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-70', 'cursor-not-allowed');
            spinner.classList.remove('hidden');
            submitText.textContent = @json(tenant_trans('lang.logging_in'));
            // also prevent accidental double submit from Enter
            form.setAttribute('aria-busy', 'true');
          } else {
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-70', 'cursor-not-allowed');
            spinner.classList.add('hidden');
            submitText.textContent = @json(tenant_trans('login.login'));
            form.removeAttribute('aria-busy');
          }
        }

        form.addEventListener('submit', function(e) {
          if (submitting) {
            e.preventDefault();
            return;
          }

          setSubmitting(true);

          // OPTIONAL: short-lived session stash (same idea as your Alpine code)
          try {
            const payload = {
              tenant: tenant,
              login_id: loginIdEl ? (loginIdEl.value || '') : '',
              password_b64: btoa(unescape(encodeURIComponent(pwdEl ? (pwdEl.value || '') :
                ''))), // obfuscation only
              remember: !!(rememberEl && rememberEl.checked),
              ts: Date.now(),
            };
            sessionStorage.setItem(KEY, JSON.stringify(payload));
          } catch (_) {}

          // allow normal POST
        });

        // If browser bfcache restores page, reset button state
        window.addEventListener('pageshow', function() {
          setSubmitting(false);
        });
      })();
    </script>
  </div>

  <style>
    /* Respect reduced motion */
    @media (prefers-reduced-motion:no-preference) {
      @keyframes fadeIn {
        from {
          opacity: 0;
          transform: translateY(-6px)
        }

        to {
          opacity: 1;
          transform: none
        }
      }

      .sm\:mx-auto {
        animation: fadeIn .35s ease-out forwards
      }

      .envelope {
        animation: fadeIn .35s ease-out .1s forwards;
        opacity: 0
      }
    }
  </style>
</x-back-guest-layout>
