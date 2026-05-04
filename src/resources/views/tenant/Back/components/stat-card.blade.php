@props([
    'label' => '',
    'statKey' => '',
    'url' => null,
    'type' => 'default',
])

@php
  // Use tenant settings.json brand_primary (e.g. fuji: "bg-red-600") for stat card color
  $brandPrimary = \App\Http\Facades\TenantContext::get(\App\Enums\TenantContextKey::BRAND_PRIMARY->value);

  // Handle gradient values - extract colors for stats and create gradient bars
  if (is_string($brandPrimary) && str_contains($brandPrimary, 'gradient')) {
      // Extract first color from gradient (e.g., "from-sky-400" -> "sky-400")
      if (preg_match('/from-([a-z0-9-]+)-(\d{2,3})/i', $brandPrimary, $m)) {
          $statHue = $m[1];
          $statShade = (int) $m[2];
          $statCardText = "text-{$statHue}-600";
          $statCardBg100 = "bg-{$statHue}-100";
          $statCardBg500 = "bg-{$statHue}-500";
          $statCardText700 = "text-{$statHue}-700";

          // Create gradient for progress bars based on header gradient
          if (preg_match('/from-([a-z0-9-]+)-(\d{2,3}).*?to-([a-z0-9-]+)-(\d{2,3})/i', $brandPrimary, $gm)) {
              $fromHue = $gm[1];
              $fromShade = (int) $gm[2];
              $toHue = $gm[3];
              $toShade = (int) $gm[4];
              $statProgressGradient = "bg-gradient-to-r from-{$fromHue}-{$fromShade} to-{$toHue}-{$toShade}";
          } else {
              $statProgressGradient = "bg-gradient-to-r from-{$statHue}-400 to-{$statHue}-600";
          }
      } else {
          // Fallback for unparseable gradients
          $statCardText = 'text-emerald-600';
          $statCardBg100 = 'bg-emerald-100';
          $statCardBg500 = 'bg-emerald-500';
          $statCardText700 = 'text-emerald-700';
          $statProgressGradient = 'bg-gradient-to-r from-emerald-400 to-emerald-600';
      }
  } elseif (is_string($brandPrimary) && preg_match('/^bg-([a-z0-9-]+)-(\d{2,3})$/i', $brandPrimary, $m)) {
      // Handle solid colors
      $statHue = $m[1];
      $statShade = (int) $m[2];
      $statCardText = "text-{$statHue}-600";
      $statCardBg100 = "bg-{$statHue}-100";
      $statCardBg500 = "bg-{$statHue}-500";
      $statCardText700 = "text-{$statHue}-700";

      // Create subtle gradient from solid color
      $statProgressGradient = "bg-gradient-to-r from-{$statHue}-400 to-{$statHue}-600";
  } else {
      // Safe fallback colors with gradient
      $statCardText = 'text-emerald-600';
      $statCardBg100 = 'bg-emerald-100';
      $statCardBg500 = 'bg-emerald-500';
      $statCardText700 = 'text-emerald-700';
      $statProgressGradient = 'bg-gradient-to-r from-emerald-400 to-emerald-600';
  }

  $designs = [
      'default' => [
          'wrapper' =>
              'p-5 rounded-xl shadow-sm border bg-white/80 backdrop-blur-sm ' .
              ($neutral['border'] ?? 'border-gray-200/50') .
              ' hover:shadow-md transition-all duration-300',
          'layout' => 'horizontal',
          'icon' => 'text-2xl',
          'value' => 'text-3xl font-bold tracking-tight ' . ($neutral['textStrong'] ?? 'text-gray-900'),
          'diff' => 'text-xs',
          'gap' => 'pb-3',
          'animations' => true,
      ],
      'compact' => [
          'wrapper' => 'p-3 rounded-sm border bg-white ' . ($neutral['border'] ?? 'border-gray-200'),
          'layout' => 'horizontal',
          'icon' => 'text-lg',
          'value' => 'text-xl font-semibold ' . ($neutral['textMuted'] ?? 'text-gray-900'),
          'diff' => 'text-[11px]',
          'gap' => 'pb-1',
          'animations' => false,
      ],
      'large' => [
          'wrapper' => 'p-6 rounded-lg shadow-md border bg-white ' . ($neutral['border'] ?? 'border-gray-200'),
          'layout' => 'vertical',
          'icon' => 'text-3xl mb-3',
          'value' => 'text-4xl font-extrabold tracking-tight ' . ($neutral['textMuted'] ?? 'text-gray-900'),
          'diff' => 'text-sm font-medium',
          'gap' => 'pb-3',
          'animations' => true,
      ],
      'minimal' => [
          'wrapper' =>
              'p-4 rounded-sm ' .
              ($neutral['border'] ?? 'border-gray-100') .
              ' ' .
              ($neutral['bgSoft'] ?? 'bg-gray-50'),
          'layout' => 'vertical',
          'icon' => 'text-xl opacity-70',
          'value' => 'text-2xl font-bold ' . ($neutral['textMuted'] ?? 'text-gray-800'),
          'diff' => null,
          'gap' => 'pb-2',
          'animations' => false,
      ],
      'monthly-category' => [
          'wrapper' =>
              'p-5 rounded-xl shadow-sm border bg-white/80 backdrop-blur-sm ' .
              ($neutral['border'] ?? 'border-gray-200/50') .
              ' hover:shadow-md transition-all duration-300',
          'layout' => 'vertical',
          'icon' => 'text-2xl mb-1',
          'value' => 'text-3xl font-bold tracking-tight ' . ($neutral['textStrong'] ?? 'text-gray-900'),
          'diff' => 'text-xs font-medium',
          'gap' => 'pb-2',
          'animations' => true,
      ],
  ];

  $ui = $designs[$type] ?? $designs['default'];

  $textLabel = $neutral['textMuted'] ?? 'text-gray-800';
  $textMuted = $neutral['textMuted'] ?? 'text-gray-500';
  $textMeta = $neutral['textFaint'] ?? 'text-gray-500';
  $iconChevron = $neutral['textFaint'] ?? 'text-gray-400';
@endphp

<style>
  @keyframes blink {

    0%,
    100% {
      opacity: 1
    }

    50% {
      opacity: 0
    }
  }

  .blinking-arrow {
    animation: blink 1s infinite;
  }
</style>

<div :class="canClick() ?
    'cursor-pointer hover:shadow-md active:scale-[0.98]' :
    'cursor-default'"
  @click="canClick() && goToStatus()" @keydown.enter.prevent="canClick() && goToStatus()"
  @keydown.space.prevent="canClick() && goToStatus()" class="{{ $ui['wrapper'] }} relative transition" tabindex="0"
  x-data="{
      // keep original label, but render displayLabel
      label: @js($label),
      displayLabel: @js($label),
  
      statKey: @js($statKey),
      url: @js($url),
  
      value: '',
      diff: '',
      arrow: '',
      iconClass: '',
      colorClass: 'text-gray-400',
      show: false,
      showDiff: true,
  
      monthThis: '', // YYYY年MM月分
      monthLast: '', // YYYY年MM月分
      monthLabelThis: '', // YYYY年MM月利用 (for budget card)
      monthLabelLast: '', // YYYY年MM月利用
  
      // ✅ monthly state
      isMonthly: false,
      diffValue: 0,
      diffAbs: 0,
      budget: 50000,
      remaining: 0,
      budgetFormatted: '',
      remainingFormatted: '',
      lastMonthFormatted: '',
      usedPercent: 0,
      remainingPercent: 100,
  
      init() {
          const toNumber = (v) => {
              if (v == null) return 0;
              if (typeof v === 'number') return v;
              const n = Number(String(v).replace(/,/g, ''));
              return Number.isFinite(n) ? n : 0;
          };
  
          const ymFromDate = (dateStr) => {
              if (!dateStr) return '';
              const parts = String(dateStr).split('-');
              if (parts.length < 2) return '';
              return `${parts[0]}年${parts[1]}月分`;
          };
          const ymFromDateUse = (dateStr) => {
              if (!dateStr) return '';
              const parts = String(dateStr).split('-');
              if (parts.length < 2) return '';
              return `${parts[0]}年${parts[1]}月利用`;
          };
  
  
          const stripThisMonthPrefix = (s) => {
              const t = String(s ?? '').trim();
              const hasSuffixParen = /\(.+\)$/.test(t) || /（.+）$/.test(t);
              return hasSuffixParen ? t.replace(/今月の/g, '').trim() : t;
          };
  
          const formatJPY = (n) => `${Number(n || 0).toLocaleString()}円`;
  
          const apply = (stats) => {
              const widgetKey = String(this.statKey ?? '');
              if (!widgetKey) return;
  
              const d = stats?.[widgetKey];
              if (!d) return;
  
              const isMonthlyCategory = widgetKey.startsWith('monthly_usage_main_category_');
              const isStatusWidget = widgetKey.startsWith('status_');
  
              this.isMonthly = !!isMonthlyCategory;
  
              // status_* diff hidden
              this.showDiff = !isStatusWidget;
  
              if (isMonthlyCategory) {
                  this.displayLabel = stripThisMonthPrefix(this.label);
  
                  // 利用月ラベルは「期間の終了日」ベースで表示する
                  const thisStart = ymFromDate(d.this?.[1] ?? d.this?.[0] ?? '');
                  const lastStart = ymFromDate(d.last?.[1] ?? d.last?.[0] ?? '');
                  this.monthThis = thisStart;
                  this.monthLast = lastStart;
                  this.monthLabelThis = ymFromDateUse(d.this?.[1] ?? d.this?.[0] ?? '');
                  this.monthLabelLast = ymFromDateUse(d.last?.[1] ?? d.last?.[0] ?? '');
  
                  const thisMonth = toNumber(d.this_month ?? 0);
                  const lastMonth = toNumber(d.last_month ?? 0);
                  const budgetVal = toNumber(d.budget ?? 50000);
                  this.budget = budgetVal;
                  this.remaining = Math.max(0, budgetVal - thisMonth);
                  this.value = formatJPY(thisMonth);
                  this.budgetFormatted = formatJPY(budgetVal);
                  this.remainingFormatted = formatJPY(this.remaining);
                  this.lastMonthFormatted = formatJPY(lastMonth);
                  const total = budgetVal > 0 ? budgetVal : 1;
                  this.usedPercent = Math.min(100, Math.round((thisMonth / total) * 100));
                  this.remainingPercent = Math.max(0, 100 - this.usedPercent);
  
                  this.diffValue = thisMonth - lastMonth;
                  this.diffAbs = Math.abs(this.diffValue);
                  if (this.diffValue > 0) {
                      this.arrow = '▲';
                      this.colorClass = '{{ $success['text']['600'] ?? 'text-emerald-600' }}';
                  } else if (this.diffValue < 0) {
                      this.arrow = '▼';
                      this.colorClass = '{{ $danger['text']['600'] ?? 'text-rose-600' }}';
                  } else {
                      this.arrow = '';
                      this.colorClass = 'text-gray-400';
                  }
                  this.diff = `${lastStart} ${formatJPY(lastMonth)}`;
                  this.iconClass = d.icon || 'fa-solid fa-layer-group';
              } else {
                  this.monthThis = '';
                  this.monthLast = '';
                  this.monthLabelThis = '';
                  this.monthLabelLast = '';
                  this.isMonthly = false;
                  this.diffValue = 0;
                  this.diffAbs = 0;
                  this.budget = 50000;
                  this.remaining = 0;
                  this.budgetFormatted = '';
                  this.remainingFormatted = '';
                  this.lastMonthFormatted = '';
                  this.usedPercent = 0;
                  this.remainingPercent = 100;
                  this.displayLabel = this.label;
  
                  const unit = d.unit ?? '';
                  const countRaw = d.count ?? 0;
  
                  this.value = `${String(countRaw)}${String(unit)}`;
                  this.iconClass = d.icon || 'fa-solid fa-chart-bar';
  
                  // non-monthly default diff (keep yours disabled)
                  this.arrow = '';
                  this.colorClass = 'text-gray-400';
                  this.diff = '';
              }
  
              this.show = false;
              requestAnimationFrame(() => (this.show = true));
          };
  
          apply(this.dashboardStats);
          this.$watch('dashboardStats', apply);
      },
  
      canClick() {
          return !!this.url || !!this.statKey;
      },
  
      goToStatus() {
          if (this.url) {
              window.location.href = this.url;
              return;
          }
          const baseUrl = '/backend/{{ current_tenant() }}/order/list';
          window.location.href = `${baseUrl}?status_key=${encodeURIComponent(this.statKey)}`;
      }
  }">
  @include('tenant.Back.components.ui-petit-label', [
      'kind' => '指標カード',
      'class' =>
          'pointer-events-none absolute right-1 top-1 z-10 rounded bg-gray-100/95 px-1 text-[10px] font-normal leading-tight text-gray-500 ring-1 ring-gray-200/90',
  ])
  @if ($type === 'monthly-category')
    <template x-if="show">
      <div class="space-y-0" x-transition.opacity>
        {{-- Title only: icon + full label (no budget here so title can breathe) --}}
        <div class="flex items-start gap-2">
          <div class="{{ $statCardBg100 }} flex h-8 w-8 shrink-0 items-center justify-center rounded-sm">
            <i class="fa-solid fa-layer-group {{ $statCardText }} text-sm"></i>
          </div>
          <span class="{{ $textLabel }} min-w-0 flex-1 text-sm font-medium leading-snug"
            x-text="displayLabel"></span>
        </div>
        {{-- Main row: left = period + amount used; right = 予算 above 残り --}}
        <div class="mt-3 flex items-start justify-between gap-4">
          <div class="min-w-0 flex-1">
            <p class="{{ $textMeta }} text-xs" x-text="monthLabelThis"></p>
            <p class="{{ $textStrong ?? 'text-gray-900' }} mt-0.5 text-xl font-semibold" x-text="value"></p>
          </div>
          <div class="shrink-0 text-right">
            <p class="{{ $textMeta }} text-xs">予算 <span x-text="budgetFormatted"></span></p>
            <p class="{{ $textMeta }} mt-0.5 text-lg">残り <span class="{{ $statCardText }} font-bold"
                x-text="remainingFormatted"></span></p>
          </div>
        </div>
        <div class="mt-2 flex h-2.5 w-full overflow-hidden rounded-full bg-gray-200">
          <div :style="'width:' + usedPercent + '%'"
            class="h-full bg-gradient-to-r from-gray-400 to-gray-600 transition-all"></div>
          <div :style="'width:' + remainingPercent + '%'" class="{{ $statProgressGradient }} h-full transition-all">
          </div>
        </div>
        <p class="{{ $textMeta }} mt-2 text-xs" x-text="monthLabelLast + ' ' + lastMonthFormatted"></p>
      </div>
    </template>
  @else
    {{-- Header --}}
    @if ($ui['layout'] === 'horizontal')
      <div class="{{ $ui['gap'] }} flex items-start justify-between">
        <div class="flex min-w-0 items-start gap-2">
          <i :class="iconClass + ' {{ $ui['icon'] }} {{ $statCardText }} mt-[2px]'"></i>

          <div class="min-w-0">
            {{-- label --}}
            <div class="flex min-w-0 items-center gap-2">
              <span class="{{ $textLabel }} truncate text-sm font-medium" x-text="displayLabel"></span>
            </div>

            {{-- subtle helper line for monthly only (optional) --}}
            <template x-if="isMonthly && monthLast">
              <p class="{{ $textMeta }} mt-1 text-[11px]">{{ tenant_trans('stat_card.text_001') }}<span
                  x-text="monthThis">
              </p>
            </template>
          </div>
        </div>

        <button @click.stop="goToStatus()" class="{{ $iconChevron }} mt-[2px] hover:text-gray-600"
          x-show="canClick()">
          <i class="fa-solid fa-chevron-right"></i>
        </button>
      </div>
    @else
      <div class="{{ $ui['gap'] }} flex flex-col items-start">
        <div class="flex items-center gap-1 pl-[2px]">
          <i :class="iconClass + ' {{ $ui['icon'] }} {{ $statCardText }}'"></i>
          <span class="{{ $textLabel }} text-sm font-medium" x-text="displayLabel"></span>
        </div>

        <template x-if="isMonthly && monthThis">
          <p class="mt-2 flex items-center justify-between text-[12px]">
            <span x-text="monthThis"></span>
          </p>
        </template>
      </div>
    @endif

    {{-- VALUE (hero) --}}
    <p class="{{ $ui['value'] }} mt-1" x-text="value" x-transition.opacity></p>

    {{-- DIFF --}}
    @if ($ui['diff'])
      <template x-if="show && showDiff && isMonthly">
        <div class="mt-2 flex items-center justify-between text-[12px]">
          <div class="flex items-center gap-1 pl-[2px]">
            {{-- arrow (no blinking for monthly = calmer UX) --}}
            <span :class="colorClass" x-text="arrow"></span>
            <span class="{{ $textMuted }} leading-tight" x-text="diff"></span>
          </div>

          {{-- tiny badge for direction --}}
          {{-- <template x-if="diffValue !== 0">
 <span
 :class="diffValue > 0 ?
 'border-emerald-200 bg-emerald-50 text-emerald-700' :
 'border-rose-200 bg-rose-50 text-rose-700'"
 class="rounded-full border border-gray-200 px-2 py-[2px] text-[11px]">
 <span x-text="diffValue > 0 ? '増加' : '減少'"></span>
 </span>
 </template>

 <template x-if="diffValue === 0">
 <span class="rounded-full border border-gray-200 bg-gray-50 px-2 py-[2px] text-[11px] text-gray-600">{{ tenant_trans('stat_card.text_002') }}</span>
 </template> --}}
        </div>
      </template>

      {{-- keep non-monthly diff behavior (if you later enable) --}}
      <template x-if="show && showDiff && !isMonthly && diff">
        <p :class="colorClass + ' {{ $ui['diff'] }} mt-1 flex items-center gap-1'" x-transition.opacity>
          <span :class="arrow ? 'blinking-arrow' : ''" x-text="arrow"></span>
          <span x-text="diff"></span>
        </p>
      </template>
    @endif
  @endif
</div>
