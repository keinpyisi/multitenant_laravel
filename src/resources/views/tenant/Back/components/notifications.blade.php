@props([
    'roundedCls' => $rounded ?? 'rounded-md',
    'focusRing' => $theme['focus_ring'] ?? 'focus-visible:ring-indigo-500',
    'btn' => $btn ?? ($theme['btn'] ?? 'bg-indigo-600 text-white px-3.5 py-2 rounded-md'),
    'headerTextOnBrand' => $headerTextOnBrand ?? 'text-white',
])

@php
  $items = $items ?? [];
  $unreadCount = collect($items)->where('read', false)->count();

  $themeColor = $theme['color'] ?? 'emerald';
  // --- Theme Variables ---
  $isDark = $theme['is_dark'] ?? false;
  $headingText = $neutral['textStrong'] ?? 'text-gray-900';
  $subtleText = $neutral['textSubtle'] ?? 'text-gray-700';
  $mutedText = $neutral['textMuted'] ?? 'text-gray-500';
  $faintText = $neutral['textFaint'] ?? 'text-gray-400';
  $panelBorder = $neutral['border'] ?? 'border-black/50 dark:border-white/30';
  $bgSoft = $neutral['bgSoft'] ?? 'bg-gray-50';
  $surfaceCard = $surface['card'] ?? 'bg-white';
  $surfacePanel = $surface['panel'] ?? 'bg-white/90';

  $dPal = $danger ?? [];
  $sPal = $success ?? [];
  $wPal = $warning ?? [];
  $iPal = $info ?? [];
  $pPal = $primary ?? [];

  $iconMap = [
      'success' => ['fa-check-circle', $sPal['text700'] ?? ($theme['text700'] ?? 'text-indigo-600')],
      'warning' => ['fa-exclamation-triangle', $wPal['text700'] ?? 'text-amber-600'],
      'info' => ['fa-info-circle', $iPal['text700'] ?? 'text-sky-600'],
      'error' => ['fa-times-circle', $dPal['text700'] ?? 'text-rose-600'],
  ];
@endphp

<style>
  details#notif summary::-webkit-details-marker {
    display: none;
  }

  details#notif summary::marker {
    content: "";
  }

  [x-cloak] {
    display: none !important;
  }
</style>

<script>
  function parseTime(t) {
    if (!t) return new Date();
    if (typeof t === 'number') return new Date(t);
    const isoish = /\d{4}-\d{2}-\d{2} /.test(t) ? t.replace(' ', 'T') : t;
    const d = new Date(isoish);
    return isNaN(d) ? new Date() : d;
  }

  document.addEventListener('alpine:init', () => {
    Alpine.data('notifMenu', (opts = {}) => ({
      connected: false,
      loading: false, // keep, but don't force on open
      items: opts.initial ?? [],
      iconMap: {
        success: ['fa-check-circle', '{{ $sPal['text700'] ?? ($theme['text700'] ?? 'text-indigo-600') }}'],
        warning: ['fa-exclamation-triangle', '{{ $wPal['text700'] ?? 'text-amber-600' }}'],
        info: ['fa-info-circle', '{{ $iPal['text700'] ?? 'text-sky-600' }}'],
        error: ['fa-times-circle', '{{ $dPal['text700'] ?? 'text-rose-600' }}'],
      },

      get unreadCount() {
        return (this.items || []).filter(n => !n.read && !n.read_at).length;
      },
      badgeText() {
        const n = this.unreadCount;
        return n > 99 ? '99+' : (n || '');
      },
      iconClass(n) {
        const key = (n.type || 'info').toLowerCase();
        const [fa, color] = this.iconMap[key] || this.iconMap.info;
        return ['fas', fa, (n.read || n.read_at) ? 'text-gray-400' : color].join(' ');
      },
      formatTime(t) {
        try {
          return parseTime(t).toLocaleString('ja-JP', {
            hour12: false
          });
        } catch {
          return '';
        }
      },
      rowClass(n) {
        return (n?.clickable && n?.link) ?
          'cursor-pointer hover:{{ $bgSoft }}/40' :
          'hover:{{ $bgSoft }}/40';
      },
      openNotification(n) {
        if (!n?.clickable || !n?.link) return;
        try {
          this.markRead(n.id);
        } catch {}
        window.location.assign(n.link);
      },

      refreshFromNotify(list) {
        const src = Array.isArray(list) ? list : (window.notify?.getList?.() || []);
        this.items = src.map(n => {
          const meta = n.meta || {};
          const clickable = (meta?.type || '').toLowerCase() === 'clickable' && !!meta?.link;

          let link = null;
          if (clickable) {
            try {
              link = new URL(meta.link, window.location.origin).href;
            } catch {
              link = null;
            }
          }

          return {
            id: n.id,
            type: (n.type || 'info'),
            title: n.title ?? '',
            body: n.message ?? n.body ?? '',
            created_at: n.created_at ?? n.createdAt ?? new Date().toISOString(),
            read: !!n.read_at,
            read_at: n.read_at ?? null,
            meta,
            clickable: !!link,
            link,
          };
        });
      },

      async markRead(id) {
        if (!id) return;
        try {
          await window.notify?.markRead?.([id]);
        } catch {}
        const it = this.items.find(x => x.id === id);
        if (it) {
          it.read = true;
          it.read_at = new Date().toISOString();
        }
      },
      async markAll() {
        const ids = this.items.filter(i => !i.read && !i.read_at).map(i => i.id).filter(Boolean);
        if (ids.length) {
          try {
            await window.notify?.markRead?.(ids);
          } catch {}
          this.items = this.items.map(i => ({
            ...i,
            read: true,
            read_at: i.read_at ?? new Date().toISOString()
          }));
        }
      },

      init() {
        // DO NOT force loading on open.
        // Only react to backend push events.
        const p = location.pathname.replace(/\/+$/, '').split('/').filter(Boolean);
        const tenant = p[1];
        const EVENT = `notify:update:${tenant}`;

        window.addEventListener(EVENT, (ev) => {
          this.connected = true;
          this.loading = false; // instant like first
          this.refreshFromNotify(ev?.detail?.list);
        });
      }
    }));
  });
</script>

{{-- FIX: single <details> only --}}
<details
  @toggle="
 if ($el.open) {
 if (!connected) {
 loading = true;
 setTimeout(() => { if ($el.open && loading) loading = false }, 800);
 }
 } else {
 loading = false;
 }
 "
  class="relative z-[12200]" id="notif" x-data='notifMenu({ initial: @json($items) })'>
  <summary aria-label="Notifications"
    class="{{ $focusRing }} outline-hidden group relative cursor-pointer select-none rounded-lg p-2 hover:bg-white/10 focus-visible:ring-2"
    role="button">
    @include('tenant.Back.components.ui-petit-label', [
        'kind' => '通知',
        'class' =>
            'pointer-events-none absolute -bottom-4 left-1/2 z-10 -translate-x-1/2 whitespace-nowrap rounded bg-gray-100/95 px-1 text-[10px] font-normal leading-tight text-gray-500 ring-1 ring-gray-200/90',
    ])
    <i class="fas fa-bell {{ $headerTextOnBrand }}"></i>

    {{-- Live badge (Alpine) --}}
    <span
      class="{{ $dPal['bg']['600'] ?? 'bg-red-600' }} shadow-xs absolute -right-1 -top-1 h-[18px] min-w-[18px] rounded-full px-1 text-center text-[11px] leading-[18px] text-white ring-1 ring-white/20"
      x-cloak x-show="unreadCount > 0" x-text="badgeText()"></span>

    {{-- Server fallback badge (if JS disabled) --}}
    @if ($unreadCount > 0)
      <noscript>
        <span
          class="{{ $dPal['bg']['600'] ?? 'bg-red-600' }} absolute -right-1 -top-1 h-[18px] min-w-[18px] rounded-full px-1 text-center text-[11px] leading-[18px] text-white ring-1 ring-white/20">
          {{ $unreadCount > 99 ? '99+' : $unreadCount }}
        </span>
      </noscript>
    @endif
  </summary>

  {{-- Panel --}}
  <div
    class="{{ $roundedCls }} {{ $surfaceCard }} {{ $panelBorder }} ms:right-minus-40 absolute right-0 z-[12200] mt-2 max-w-[95vw] overflow-hidden shadow-2xl ring-1 backdrop-blur-md sm:w-[38rem]">
    <!-- Loading state (skeleton) -->
    <div class="p-4" x-cloak x-show="loading">
      <div class="{{ $mutedText }} flex items-center gap-2 text-sm">
        <svg class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke-width="4" stroke="currentColor">
          </circle>
          <path class="opacity-75" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" fill="currentColor"></path>
        </svg>{{ tenant_trans('notifications.text_001') }}
      </div>

      <!-- skeleton rows -->
      <div class="mt-4 space-y-3">
        <template :key="i" x-for="i in [1,2,3,4]">
          <div
            class="{{ $panelBorder }} {{ $surfaceCard }} flex items-start gap-3 rounded-lg border border-gray-200 px-3 py-3">
            <div class="{{ $bgSoft }} h-6 w-6 shrink-0 animate-pulse rounded-full"></div>

            <div class="min-w-0 flex-1 space-y-2">
              <div class="{{ $bgSoft }} h-3 w-2/5 animate-pulse rounded-sm"></div>
              <div class="{{ $bgSoft }} h-3 w-4/5 animate-pulse rounded-sm"></div>
            </div>

            <div class="{{ $bgSoft }} h-3 w-16 shrink-0 animate-pulse rounded-sm"></div>
          </div>
        </template>
      </div>

      <p class="{{ $mutedText }} mt-3 text-[11px]">{{ tenant_trans('notifications.text_002') }}</p>

    </div>

    {{-- Scroll area (this is what makes scrolling reliable) --}}
    <div class="max-h-80 overflow-y-auto" x-show="!loading">

      {{-- Live list (Alpine) --}}
      <template x-if="connected && items.length">
        <ul>
          <template x-for="n in items" x-key="n.id">
            <li>
              <div :class="rowClass(n)" :role="(n.clickable ? 'link' : null)" :tabindex="(n.clickable ? 0 : null)"
                @click="openNotification(n)" @keydown.enter.prevent="openNotification(n)"
                @keydown.space.prevent="openNotification(n)" class="flex items-start gap-3 px-4 py-3">
                <div class="mt-0.5 shrink-0">
                  <i :class="iconClass(n)"></i>
                </div>

                <div class="min-w-0 flex-1">
                  <p class="{{ $headingText }} truncate text-sm font-medium" x-text="n.title"></p>
                  <p :class="n.clickable ? 'underline decoration-dotted' : ''" class="{{ $subtleText }} text-xs/5"
                    x-text="n.body"></p>
                </div>

                <div class="flex shrink-0 items-start gap-3">
                  <button @click.stop="markRead(n.id)"
                    class="{{ $sPal['text700'] ?? ($theme['text700'] ?? 'text-emerald-600') }} mt-0.5 text-[10px] underline hover:brightness-110"
                    x-show="!n.read && !n.read_at">{{ tenant_trans('notifications.text_003') }}</button>
                  <time class="{{ $mutedText }} text-xs" x-text="formatTime(n.created_at)"></time>
                </div>
              </div>
            </li>
          </template>
        </ul>
      </template>

      {{-- Empty state for live mode --}}
      {{-- Empty state (Live) --}}
      <template x-if="connected && !loading && (!items || !items.length)">
        <div class="p-8">
          <div class="flex flex-col items-center text-center">
            <div
              class="{{ $bgSoft }} {{ $panelBorder }} mb-3 flex h-12 w-12 items-center justify-center rounded-full ring-1">
              <i class="fas fa-bell-slash {{ $mutedText }}"></i>
            </div>

            <p class="{{ $headingText }} text-sm font-semibold">{{ tenant_trans('notifications.text_004') }}</p>
            <p class="{{ $mutedText }} mt-1 max-w-sm text-xs">{{ tenant_trans('notifications.text_005') }}<span
                class="hidden sm:inline">{{ tenant_trans('notifications.text_006') }}</span>
            </p>

            <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
              <button @click="refreshFromNotify(window.notify?.getList?.() || []);"
                class="{{ $panelBorder }} {{ $surfaceCard }} {{ $subtleText }} hover:{{ $bgSoft }} inline-flex items-center gap-2 rounded-md border border-gray-200 px-3 py-1.5 text-xs font-semibold"
                type="button">
                <i
                  class="fas fa-rotate-right {{ $mutedText }}"></i>{{ tenant_trans('notifications.text_007') }}</button>
            </div>

            <div
              class="{{ $bgSoft }} {{ $subtleText }} {{ $panelBorder }} mt-4 w-full rounded-lg px-4 py-3 text-left text-[11px] ring-1">
              <div class="flex items-start gap-2">
                <i class="fas fa-circle-info {{ $mutedText }} mt-0.5"></i>
                <div>
                  <div class="{{ $headingText }} font-semibold">{{ tenant_trans('notifications.text_008') }}</div>
                  <ul class="mt-1 list-disc space-y-0.5 pl-4">
                    <li>{{ tenant_trans('notifications.text_009') }}</li>
                    <li>{{ tenant_trans('notifications.text_010') }}</li>
                  </ul>
                </div>
              </div>
            </div>
          </div>
        </div>
      </template>

      {{-- Server-rendered fallback (NO Alpine "n" references here) --}}
      <template x-if="!connected">
        <ul>
          @if (empty($items))
            <li>
              <div class="p-6 text-center">
                <p class="text-sm text-gray-500">{{ tenant_trans('notifications.text_011') }}</p>
              </div>
            </li>
          @else
            @foreach ($items as $n)
              @php
                [$icon, $iconColor] = $iconMap[$n['type']] ?? ['fa-info-circle', 'text-sky-600'];

                $meta = $n['meta'] ?? null;
                $isClickable =
                    is_array($meta) &&
                    strtolower((string) ($meta['type'] ?? '')) === 'clickable' &&
                    !empty($meta['link']);

                $href = $isClickable ? $meta['link'] : null;
                $rowCls = $isClickable ? 'cursor-pointer hover:' . $bgSoft . '/40' : 'hover:' . $bgSoft . '/40';
              @endphp

              <li>
                @if ($isClickable)
                  <a class="{{ $rowCls }} flex items-start gap-3 px-4 py-3 no-underline"
                    href="{{ $href }}">
                    <div class="mt-0.5 shrink-0">
                      <i class="fas {{ $icon }} {{ $n['read'] ? 'text-gray-400' : $iconColor }}"></i>
                    </div>

                    <div class="min-w-0 flex-1">
                      <p class="{{ $headingText }} truncate text-sm font-medium">{{ $n['title'] }}</p>
                      <p class="{{ $subtleText }} truncate text-xs underline decoration-dotted">{{ $n['body'] }}
                      </p>
                    </div>

                    <div class="flex shrink-0 items-start gap-2">
                      @unless ($n['read'])
                        <span class="bg-{{ $themeColor }}-600 mt-1 h-2 w-2 rounded-full"></span>
                      @endunless
                      <time class="text-xs text-gray-400">
                        {{ \Illuminate\Support\Carbon::parse($n['created_at'])->diffForHumans() }}
                      </time>
                    </div>
                  </a>
                @else
                  <div class="{{ $rowCls }} flex items-start gap-3 px-4 py-3">
                    <div class="mt-0.5 shrink-0">
                      <i class="fas {{ $icon }} {{ $n['read'] ? 'text-gray-400' : $iconColor }}"></i>
                    </div>

                    <div class="min-w-0 flex-1">
                      <p class="{{ $headingText }} truncate text-sm font-medium">{{ $n['title'] }}</p>
                      <p class="{{ $subtleText }} truncate text-xs">{{ $n['body'] }}</p>
                    </div>

                    <div class="flex shrink-0 items-start gap-2">
                      @unless ($n['read'])
                        <span
                          class="{{ $pPal['bg']['600'] ?? ($theme['bg600'] ?? 'bg-indigo-600') }} mt-1 h-2 w-2 rounded-full"></span>
                      @endunless
                      <time class="text-xs text-gray-400">
                        {{ \Illuminate\Support\Carbon::parse($n['created_at'])->diffForHumans() }}
                      </time>
                    </div>
                  </div>
                @endif
              </li>
            @endforeach
          @endif
        </ul>
      </template>
    </div>

    {{-- Footer --}}
    <div class="{{ $panelBorder }} {{ $bgSoft }} flex items-center justify-between border-t px-4 py-2">
      <button @click="markAll()"
        class="{{ $sPal['btn'] ?? ($theme['btn'] ?? 'bg-emerald-600 text-white') }} !py-1 text-xs" x-cloak
        x-show="connected && unreadCount">{{ tenant_trans('notifications.text_012') }}</button>
    </div>
  </div>
</details>
