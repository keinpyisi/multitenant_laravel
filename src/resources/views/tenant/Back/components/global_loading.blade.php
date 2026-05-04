@php
  // ===== Theme tokens with safe fallbacks =====
  $surface = $surface ?? [];
  $neutral = $neutral ?? [];
  $bg = $bg ?? [];
  $text = $text ?? [];

  $isDark = $theme['is_dark'] ?? false;
  $surfacePanel = 'bg-transparent';
  $surfaceCard = $surface['modal'] ?? ($isDark ? 'bg-gray-900' : 'bg-white');
  $panelBorder = $neutral['border'] ?? 'border-gray-100';

  // Use gradient-aware theme variables
  $brandBg = $bgClass ?? ($theme['bg_base'] ?? 'bg-emerald-600');
  $brandText = $theme['text_base'] ?? ($isDark ? 'text-emerald-400' : 'text-emerald-600');

  $spinnerColor = $text['600'] ?? $brandText;
  $accentColor = $brandBg; // Use the full gradient-aware brand background
  $accentText = $text['600'] ?? $brandText;

  $textStrong = $neutral['textStrong'] ?? 'text-gray-800';
  $textMuted = $neutral['textMuted'] ?? 'text-gray-500';
  $textFaint = $neutral['textFaint'] ?? 'text-gray-400';
  $bgMuted = $neutral['bgMuted'] ?? 'bg-gray-100';
@endphp

<!-- Global Loading Overlay -->
<div @keydown.escape.stop.prevent aria-label="{{ tenant_trans('global_loading.text_003') }}" aria-live="polite"
  aria-modal="true" class="{{ $surfacePanel }} fixed inset-0 z-[9999] flex items-center justify-center" role="dialog"
  x-data="{
      get isActive() { return Alpine.store('loading').active || (this.activeModal === 'global_loading') },
      get displayMessage() { return Alpine.store('loading').message || this.loadingMessage || '{{ tenant_trans('global_loading.data_loading') }}' },
      get displayProgress() { return Alpine.store('loading').progress || this.loadingProgress || 0 },
      get displayShowProgress() { return Alpine.store('loading').showProgress || (this.showProgress === true) },
      loadingTime: 0,
      timer: null,
      startTimer() {
          if (this.timer) return;
          this.timer = setInterval(() => { this.loadingTime++ }, 1000);
          document.documentElement.classList.add('overflow-y-hidden');
      },
      stopTimer() {
          clearInterval(this.timer);
          this.timer = null;
          this.loadingTime = 0;
          document.documentElement.classList.remove('overflow-y-hidden');
      }
  }" x-effect="isActive ? startTimer() : stopTimer()" x-show="isActive"
  x-transition:enter-end="opacity-100" x-transition:enter-start="opacity-0"
  x-transition:enter="transition ease-out duration-300" x-transition:leave-end="opacity-0"
  x-transition:leave-start="opacity-100" x-transition:leave="transition ease-in duration-200"
  x-trap.inert.noscroll="isActive">
  @include('tenant.Back.components.ui-petit-label', [
      'kind' => '全画面ローディング',
      'class' =>
          'pointer-events-none absolute left-4 top-4 rounded bg-gray-100/95 px-1 text-[10px] font-normal leading-tight text-gray-500 ring-1 ring-gray-200/90',
  ])
  <!-- motion-reduce: アニメ最小化 -->
  <div
    class="{{ $panelBorder }} {{ $surfaceCard }} flex w-[22rem] max-w-[90vw] flex-col items-center space-y-5 rounded-xl border border-gray-200 p-8 shadow-xl motion-reduce:space-y-3 motion-reduce:p-6">
    <!-- Spinner + optional logo -->
    <div aria-hidden="true" class="relative">
      <!-- Simple spinning dots that work perfectly with gradients -->
      <div class="relative h-12 w-12 animate-spin motion-reduce:hidden">
        <!-- 4 dots positioned in circle, each using gradient -->
        <div class="{{ $accentColor }} absolute left-1/2 top-0 h-2 w-2 -translate-x-1/2 transform rounded-full"></div>
        <div
          class="{{ $accentColor }} absolute right-0 top-1/2 h-2 w-2 -translate-y-1/2 transform rounded-full opacity-75">
        </div>
        <div
          class="{{ $accentColor }} absolute bottom-0 left-1/2 h-2 w-2 -translate-x-1/2 transform rounded-full opacity-50">
        </div>
        <div
          class="{{ $accentColor }} absolute left-0 top-1/2 h-2 w-2 -translate-y-1/2 transform rounded-full opacity-25">
        </div>
      </div>

      <!-- reduced-motion 用の静止アイコン -->
      <div class="{{ $accentColor }} hidden h-12 w-12 items-center justify-center rounded-full motion-reduce:flex">
        <svg class="h-6 w-6 text-white" fill="none" stroke-width="2" stroke="currentColor" viewBox="0 0 24 24">
          <path d="M12 6v6l3 3" stroke-linecap="round" stroke-linejoin="round" />
          <circle cx="12" cy="12" r="9"></circle>
        </svg>
      </div>

      <!-- ロゴを中央に置きたい場合は解放 -->
      {{-- <div class="absolute inset-0 flex items-center justify-center">
 <img src="/path-to-logo.svg" alt="" class="h-6 w-6" />
 </div> --}}
    </div>

    <!-- Dynamic message -->
    <div class="text-center">
      <p class="{{ $textStrong }} text-base font-medium" x-text="displayMessage"></p>
      <p class="{{ $textMuted }} mt-1.5 text-sm" x-show="loadingTime > 5">
        <span class="inline-flex items-center">
          <svg class="{{ $textFaint }} mr-1.5 h-3.5 w-3.5" fill="none" stroke-width="2" stroke="currentColor"
            viewBox="0 0 24 24">
            <path d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0z" stroke-linecap="round" stroke-linejoin="round" />
          </svg>{{ tenant_trans('global_loading.text_001') }}</span>
      </p>
    </div>

    <!-- Progress -->
    <div class="mt-1 w-72 max-w-full" x-show="displayShowProgress">
      <div class="{{ $bgMuted }} h-2 overflow-hidden rounded-full">
        <div :style="`width: ${Math.min(Math.max(displayProgress, 0), 100)}%`"
          class="{{ $accentColor }} shadow-xs h-full transition-all duration-300 ease-out"></div>
      </div>
      <div class="mt-1.5 flex justify-between text-xs">
        <span class="{{ $textMuted }}">{{ tenant_trans('global_loading.text_002') }}</span>
        <span class="{{ $accentText }} font-medium"
          x-text="`${Math.min(Math.max(displayProgress, 0), 100)}% {{ tenant_trans('global_loading.complete') }}`"></span>
      </div>
    </div>
  </div>
</div>
