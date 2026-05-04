<x-guest-layout>
  @php
    $tenantName = optional($config)->tenant_name ?? 'System';
    $message = optional($config)->text ?? 'ただいまシステムメンテナンス中です。ご不便をおかけして申し訳ございません。';
    $maintenanceMode = optional($config)->maintenance ?? 'on';
    $term = optional($config)->maintenance_term ?? [];
    $startTime = $term['start'] ?? ($term['maintenance_term_start'] ?? ($term['maintanance_term_start'] ?? null));
    $endTime = $term['end'] ?? ($term['maintenance_term_end'] ?? ($term['maintanance_term_end'] ?? null));
  @endphp

  {{-- Tenant Badge at the top --}}
  <div class="mb-8 text-center">
    <div class="inline-flex items-center justify-center">
      <span class="relative inline-block">
        <div
          class="absolute -inset-1 animate-pulse rounded-full bg-gradient-to-r from-indigo-400 via-purple-500 to-pink-500 opacity-75 blur-sm">
        </div>
        <div class="relative rounded-full bg-white px-6 py-2.5 text-lg font-semibold text-gray-800 shadow-lg">
          {{ $tenantName }}
        </div>
      </span>
    </div>
  </div>

  {{-- Maintenance Content --}}
  <div class="text-center">
    {{-- Animated Maintenance Icon --}}
    <div class="relative mb-8">
      <div class="absolute inset-0 rounded-full bg-gradient-to-r from-orange-400 to-red-500 opacity-20 blur-2xl"></div>
      <svg class="relative mx-auto h-24 w-24 text-gray-600" fill="none" id="maintenance-icon" stroke="currentColor"
        viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
        <path
          d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"
          stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
        <path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2">
        </path>
      </svg>
    </div>

    {{-- Title --}}
    <h2 class="mb-3 text-3xl font-bold text-gray-900">
      @if ($maintenanceMode === 'scheduled')
        予定メンテナンス中
      @else
        メンテナンス中
      @endif
    </h2>

    {{-- Subtitle --}}
    <p class="mb-6 text-sm text-gray-600">
      申し訳ございませんが、現在システムメンテナンスを実施しております。
    </p>

    {{-- Message --}}
    <div class="mb-8 rounded-xl bg-gradient-to-br from-gray-50 to-white p-6 shadow-inner">
      <div class="prose prose-sm mx-auto max-w-md text-gray-700">
        {!! nl2br(e($message)) !!}
      </div>
    </div>

    {{-- Maintenance Period --}}
    @if ($startTime && $endTime)
      <div
        class="mb-8 overflow-hidden rounded-xl bg-gradient-to-r from-blue-50 via-indigo-50 to-purple-50 p-1 shadow-md">
        <div class="rounded-lg bg-white p-5">
          <div class="mb-3 flex items-center justify-center gap-2">
            <svg class="h-5 w-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"
                stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
            </svg>
            <p class="text-sm font-semibold text-indigo-700">メンテナンス期間</p>
          </div>

          <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            <div class="rounded-lg bg-gray-50 p-3">
              <p class="mb-1 text-xs text-gray-500">開始</p>
              <p class="font-mono text-sm font-medium text-gray-900">{{ $startTime }}</p>
            </div>
            <div class="rounded-lg bg-gray-50 p-3">
              <p class="mb-1 text-xs text-gray-500">終了予定</p>
              <p class="font-mono text-sm font-medium text-gray-900">{{ $endTime }}</p>
            </div>
          </div>

          {{-- Countdown Timer (if scheduled and ongoing) --}}
          @if ($maintenanceMode === 'scheduled' && $endTime)
            <div class="mt-4 rounded-lg border border-indigo-100 bg-indigo-50 p-3" id="countdown-container">
              <p class="mb-1 text-xs text-indigo-600">終了まで</p>
              <p class="font-mono text-xl font-bold text-indigo-700" id="countdown-timer">計算中...</p>
            </div>
          @endif
        </div>
      </div>
    @endif

    {{-- Styled divider --}}
    <div class="relative my-8">
      <div class="absolute inset-0 flex items-center">
        <div class="w-full border-t border-gray-200"></div>
      </div>
      <div class="relative flex justify-center">
        <span class="bg-white px-4 text-sm text-gray-400">{{ $tenantName }}</span>
      </div>
    </div>

    {{-- Footer --}}
    <div class="mt-8 text-sm text-gray-500">
      <p class="mb-2">メンテナンス終了後、改めてアクセスしてください。</p>
      <p class="text-xs">ご理解とご協力をお願い申し上げます。</p>
    </div>
  </div>

  {{-- Styles --}}
  <style>
    @keyframes spin-slow {
      from {
        transform: rotate(0deg);
      }

      to {
        transform: rotate(360deg);
      }
    }

    #maintenance-icon {
      animation: spin-slow 20s linear infinite;
    }

    @keyframes pulse-scale {

      0%,
      100% {
        transform: scale(1);
        opacity: 0.6;
      }

      50% {
        transform: scale(1.05);
        opacity: 0.9;
      }
    }

    .animate-pulse {
      animation: pulse-scale 3s ease-in-out infinite;
    }
  </style>

  {{-- Countdown Timer Script --}}
  @if ($maintenanceMode === 'scheduled' && $endTime)
    <script>
      (function() {
        const endTimeStr = @json($endTime);
        const timerElement = document.getElementById('countdown-timer');
        const containerElement = document.getElementById('countdown-container');

        if (!timerElement || !endTimeStr) return;

        // Parse end time
        let endDate;
        try {
          // Try ISO format first (Y-m-d H:i:s)
          endDate = new Date(endTimeStr.replace(' ', 'T'));

          // If invalid, try parsing manually
          if (isNaN(endDate.getTime())) {
            // Try Japanese format: YYYY年MM月DD日 HH:MM
            const match = endTimeStr.match(/(\d{4})年(\d{1,2})月(\d{1,2})日\s+(\d{1,2}):(\d{2})/);
            if (match) {
              endDate = new Date(match[1], match[2] - 1, match[3], match[4], match[5]);
            }
          }
        } catch (e) {
          console.error('Failed to parse end time:', e);
          timerElement.textContent = '不明';
          return;
        }

        if (isNaN(endDate.getTime())) {
          timerElement.textContent = '不明';
          return;
        }

        function updateCountdown() {
          const now = new Date();
          const diff = endDate - now;

          if (diff <= 0) {
            timerElement.textContent = 'まもなく終了';
            containerElement.classList.add('border-green-200', 'bg-green-50');
            containerElement.classList.remove('border-indigo-100', 'bg-indigo-50');
            timerElement.classList.add('text-green-700');
            timerElement.classList.remove('text-indigo-700');
            clearInterval(countdownInterval);

            // Refresh page after 1 minute to check if maintenance ended
            setTimeout(() => window.location.reload(), 60000);
            return;
          }

          const days = Math.floor(diff / (1000 * 60 * 60 * 24));
          const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
          const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
          const seconds = Math.floor((diff % (1000 * 60)) / 1000);

          let parts = [];
          if (days > 0) parts.push(`${days}日`);
          if (hours > 0 || days > 0) parts.push(`${hours}時間`);
          parts.push(`${minutes}分`);
          parts.push(`${seconds}秒`);

          timerElement.textContent = parts.join(' ');
        }

        // Update immediately and then every second
        updateCountdown();
        const countdownInterval = setInterval(updateCountdown, 1000);
      })();
    </script>
  @endif
</x-guest-layout>
