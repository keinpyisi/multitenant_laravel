{{-- Upcoming Maintenance Warning Banner --}}
@php
  use App\Enums\DISK;
  use Illuminate\Support\Facades\Storage;
  use Carbon\Carbon;

  $showWarning = false;
  $warningData = [];

  try {
      // Determine which maintenance.json to check based on context
      $tenant = $tenant_name ?? (request()->route('tenant') ?? null);

      if ($tenant) {
          // Check tenant-specific maintenance
          $path = "{$tenant}/files/_settings/maintenance.json";
      } else {
          // Check global maintenance
          $path = 'admins/files/_settings/maintenance.json';
      }

      if (Storage::disk(DISK::BACKEND->value)->exists($path)) {
          $json = Storage::disk(DISK::BACKEND->value)->get($path);
          $config = json_decode($json, true);

          if ($config && is_array($config)) {
              $maintenanceMode = $config['maintenance'] ?? ($config['maintenance_0'] ?? 'off');

              // Only show warning for scheduled maintenance
              if ($maintenanceMode === 'scheduled') {
                  $term = $config['maintenance_term'] ?? [];

                  // Support both legacy and new key names
                  $startStr =
                      $term['maintenance_term_start'] ?? ($term['maintanance_term_start'] ?? ($term['start'] ?? null));

                  $endStr = $term['maintenance_term_end'] ?? ($term['maintanance_term_end'] ?? ($term['end'] ?? null));

                  if ($startStr && $endStr) {
                      try {
                          // Parse dates - handle both ISO and Japanese formats, explicitly in JST
                          $startDate = Carbon::parse(str_replace(' ', 'T', $startStr), 'Asia/Tokyo');
                          $endDate = Carbon::parse(str_replace(' ', 'T', $endStr), 'Asia/Tokyo');
                          $now = Carbon::now('Asia/Tokyo');

                          // Show warning if:
                          // 1. Maintenance is in the future (not started yet)
                          // 2. Maintenance starts within the next 48 hours
                          if ($startDate->isFuture() && $startDate->diffInHours($now) <= 48) {
                              $showWarning = true;
                              $warningData = [
                                  'start' => $startDate,
                                  'end' => $endDate,
                                  'message' => $config['front_main_message'] ?? ($config['back_main_message'] ?? null),
                              ];
                          }
                      } catch (Exception $e) {
                          // Silently fail if date parsing fails
                      }
                  }
              }
          }
      }
  } catch (Exception $e) {
      // Silently fail - don't break login page
  }
@endphp

@if ($showWarning)
  <div
    class="mb-4 overflow-hidden rounded-xl border border-yellow-400 bg-gradient-to-br from-yellow-50 via-orange-50 to-yellow-50 shadow-lg">
    <div class="border-l-4 border-yellow-500 p-5">
      <div class="flex items-start gap-4">
        {{-- Icon --}}
        <div class="shrink-0">
          <div class="flex h-10 w-10 items-center justify-center rounded-full bg-yellow-500 shadow-md">
            <svg class="h-6 w-6 text-white" fill="none" stroke-width="2.5" stroke="currentColor" viewBox="0 0 24 24">
              <path
                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"
                stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </div>
        </div>

        {{-- Content --}}
        <div class="min-w-0 flex-1">
          <div class="mb-3 flex items-center gap-2">
            <h3 class="text-base font-bold text-yellow-900">
              予定メンテナンスのお知らせ
            </h3>
            <span
              class="inline-flex items-center rounded-full bg-yellow-200 px-2.5 py-0.5 text-xs font-semibold text-yellow-800">
              重要
            </span>
          </div>

          <p class="mb-4 text-sm leading-relaxed text-yellow-800">
            まもなくメンテナンスを実施いたします。<br>
            メンテナンス期間中はシステムをご利用いただけません。
          </p>

          {{-- Maintenance Period --}}
          <div class="shadow-xs mb-3 overflow-hidden rounded-lg bg-white">
            <div class="sm: sm: grid grid-cols-1 gap-0 sm:grid-cols-2">
              <div class="p-3">
                <div class="mb-1 flex items-center gap-1.5">
                  <svg class="h-4 w-4 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"
                      stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
                  </svg>
                  <p class="text-xs font-semibold text-gray-600">開始予定</p>
                </div>
                <p class="font-mono text-sm font-bold text-gray-900">
                  {{ $warningData['start']->format('Y/m/d H:i') }}
                </p>
              </div>
              <div class="p-3">
                <div class="mb-1 flex items-center gap-1.5">
                  <svg class="h-4 w-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round"
                      stroke-linejoin="round" stroke-width="2" />
                  </svg>
                  <p class="text-xs font-semibold text-gray-600">終了予定</p>
                </div>
                <p class="font-mono text-sm font-bold text-gray-900">
                  {{ $warningData['end']->format('Y/m/d H:i') }}
                </p>
              </div>
            </div>
          </div>

          {{-- Time Until Maintenance --}}
          @php
            $now = Carbon::now('Asia/Tokyo');
            $totalMinutes = abs($warningData['start']->diffInMinutes($now));
            $hoursUntil = floor($totalMinutes / 60);
            $minutesUntil = $totalMinutes % 60;
          @endphp

          <div
            class="shadow-xs flex items-center gap-2 rounded-lg bg-gradient-to-r from-yellow-100 to-orange-100 px-4 py-2.5">
            <svg class="h-5 w-5 shrink-0 text-yellow-700" fill="none" stroke-width="2" stroke="currentColor"
              viewBox="0 0 24 24">
              <path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <p class="text-sm font-semibold text-yellow-900">
              開始まで:
              @if ($hoursUntil > 0)
                <span class="font-mono text-base font-bold text-yellow-800">{{ $hoursUntil }}</span><span
                  class="text-xs">時間</span>
                <span class="font-mono text-base font-bold text-yellow-800">{{ $minutesUntil }}</span><span
                  class="text-xs">分</span>
              @else
                <span class="font-mono text-base font-bold text-yellow-800">{{ $minutesUntil }}</span><span
                  class="text-xs">分</span>
              @endif
            </p>
          </div>

          {{-- Custom Message (if provided) --}}
          @if (!empty($warningData['message']))
            <div class="mt-3 rounded-lg border-l-2 border-yellow-400 bg-white/50 px-3 py-2">
              <p class="text-xs leading-relaxed text-yellow-800">
                <svg class="mr-1 inline-block h-3 w-3" fill="currentColor" viewBox="0 0 20 20">
                  <path clip-rule="evenodd"
                    d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z"
                    fill-rule="evenodd" />
                </svg>
                {{ strip_tags($warningData['message']) }}
              </p>
            </div>
          @endif
        </div>
      </div>
    </div>
  </div>
@endif
