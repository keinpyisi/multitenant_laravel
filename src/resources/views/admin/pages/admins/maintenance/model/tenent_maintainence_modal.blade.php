@php
  use App\Enums\ACCESS;
@endphp

<div class="container mx-auto bg-white p-6 text-gray-800">
  <h1 class="mb-6 text-2xl font-bold text-gray-900">{{ tenant_trans('tenent_maintainence_modal.text_001') }}</h1>

  <div class="space-y-6">
    <!-- 対象サイト -->
    <div class="shadow-xs rounded-lg border border-gray-200 bg-white p-6">
      <h2 class="mb-4 text-xl font-semibold text-gray-900">{{ tenant_trans('tenent_maintainence_modal.text_002') }}</h2>

      <div class="mb-6 flex flex-wrap gap-6">
        <x-admin::checkbox :value="ACCESS::FRONTEND->value" checked class="text-blue-600 focus:ring-blue-500" label="フロントサイト"
          name="front_site_modal" />
        <x-admin::checkbox :value="ACCESS::BACKEND->value" checked class="text-blue-600 focus:ring-blue-500" label="管理サイト"
          name="back_site_modal" />
      </div>

      @php
        // ラジオボタンは radio_btn の仕様に合わせて1グループ配列にします
        $maintenanceOptions = [
            [
                'on' => 'ON',
                'scheduled' => '設定期間中のみON',
                'off' => 'OFF',
            ],
        ];
        // 既定は off（必要に応じてサーバ値に置換）
        $selected = ['off'];
      @endphp

      <!-- メンテナンス設定（radio） -->
      <x-admin::radio_btn :options="$maintenanceOptions" :selected="$selected" class="space-y-2" name="maintenance_modal"
        title="{{ tenant_trans('tenent_maintainence_modal.text_004') }}" />

      <!-- メンテナンス期間（datepicker） -->
      <div class="mt-6">
        <h3 class="mb-2 text-lg font-semibold text-gray-900">{{ tenant_trans('tenent_maintainence_modal.text_003') }}
        </h3>
        <x-admin::datepicker class="w-[15.5rem] font-medium" data-end="2024-11-25 15:49:00"
          data-start="2024-11-01 16:00:00" id="maintenance_term_modal" name="maintenance_term_modal" />
      </div>

      <!-- 許可IP -->
      <div class="mt-6">
        <x-admin::textareas
          class="w-full rounded-lg border border-gray-200 px-4 py-2.5 focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
          id="allow_ip" label="{{ tenant_trans('tenent_maintainence_modal.text_005') }}" name="allow_ip_modal"
          placeholder="{{ tenant_trans('tenent_maintainence_modal.text_006') }}" rows="6" />
        <p class="mt-2 flex items-center text-sm text-gray-600">
          <span class="mr-2 font-medium">あなたのIPアドレス:</span>
          <span class="rounded-sm border border-gray-200 bg-white px-3 py-1 text-gray-700">
            {{ request()->ip() }}
          </span>
        </p>
      </div>
    </div>

    <!-- フロント側メンテナンス文言 -->
    <div class="shadow-xs rounded-lg border border-gray-200 bg-white p-6">
      <x-admin::textareas class="w-full rounded-lg border border-gray-200 focus:border-blue-500" id="front_main_message"
        label="{{ tenant_trans('tenent_maintainence_modal.text_007') }}" name="front_main_message_modal"
        placeholder="{{ tenant_trans('tenent_maintainence_modal.text_008') }}" rows="6" />
    </div>

    <!-- バックエンド側メンテナンス文言 -->
    <div class="shadow-xs rounded-lg border border-gray-200 bg-white p-6">
      <x-admin::textareas class="w-full rounded-lg border border-gray-200 focus:border-blue-500" id="back_main_message"
        label="{{ tenant_trans('tenent_maintainence_modal.text_009') }}" name="back_main_message_modal"
        placeholder="{{ tenant_trans('tenent_maintainence_modal.text_010') }}" rows="6" />
    </div>
  </div>
</div>
