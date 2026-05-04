<x-app-layout>
  {{-- Vite entry for this page --}}
  <div class="mx-auto max-w-screen-2xl p-4 md:p-6 2xl:p-10" x-data="AdminTenantsPage()" x-init="init()">
    <!-- Header / actions -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
      <div class="min-w-0">
        <h1 class="text-2xl font-bold tracking-tight text-gray-900">{{ tenant_trans('list.client') }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ tenant_trans('list.text_002') }}</p>
      </div>

      <div class="flex items-center gap-3">
        <form action="{{ route('admin.tenants.create') }}" class="inline" method="GET">
          <x-admin::button :action="[
              'label' => '新規',
              'which_type' => 'button',
              'class' =>
                  'inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white shadow-xs transition hover:bg-emerald-700 focus:outline-hidden focus:ring-2 focus:ring-emerald-500',
          ]" x-on:click="$el.closest('form').submit()">
            <i class="fa fa-plus text-[12px]"></i>
          </x-admin::button>
        </form>
      </div>
    </div>

    <!-- Table -->
    <div class="flex flex-col gap-8">
      @php
        $headers = ['#', 'クライアント名', 'ロゴ', '備考', '操作'];
        $rows = [];
        foreach ($tenants as $key => $tenant) {
            $logoPath = $tenant->logo;
            $domain = explode('/', $logoPath)[0];
            $file = basename($logoPath);
            if ($domain && $file) {
                $rows[] = [
                    $key + 1,
                    $tenant->client_name,
                    "<img src='" .
                    route('tenant.logo', ['domain' => $domain, 'file' => $file]) .
                    "' alt='Logo' class='h-25 w-12 object-cover'>",
                    $tenant->note,
                    [
                        [
                            'label' => 'リンク',
                            'class' =>
                                'link_btn transition duration-150 ease-in-out px-4 py-2 bg-blue-500 text-white rounded-md hover:bg-blue-700 focus:outline-hidden focus:ring-2 focus:ring-blue-500',
                            'type' => 'link',
                            'id' => 'link_btn',
                            'url' => route('tenant.users.login', ['tenant' => $tenant->domain]),
                            'method' => 'GET',
                            'which_type' => 'submit',
                            'target' => 'new',
                            'data-id' => $tenant->id,
                            'data-name' => $tenant->client_name,
                        ],
                        [
                            'label' => '詳細',
                            'class' =>
                                'detail_btn transition duration-150 ease-in-out px-4 py-2 bg-green-500 text-white rounded-md hover:bg-green-700 focus:outline-hidden focus:ring-2 focus:ring-green-500',
                            'id' => 'detail_btn',
                            'url' => route('admin.tenants.show', [$tenant]),
                            'type' => 'submit',
                            'which_type' => 'submit',
                            'data-id' => $tenant->id,
                            'data-name' => $tenant->client_name,
                        ],
                        [
                            'label' => '削除',
                            'class' =>
                                'delete_btn transition duration-150 ease-in-out px-4 py-2 bg-red-500 text-white rounded-md hover:bg-red-700 focus:outline-hidden focus:ring-2 focus:ring-red-500',
                            'id' => 'delete_btn',
                            'url' => route('admin.tenants.destroy', [$tenant->id]),
                            'method' => 'DELETE',
                            'type' => 'button',
                            'which_type' => 'submit',
                            'data-id' => $tenant->id,
                            'data-name' => $tenant->client_name,
                        ],
                    ],
                ];
            }
        }
      @endphp

      <x-admin::tables :headers="$headers" :rows="$rows" />

      @if ($tenants->isEmpty())
        <div class="rounded-xl border border-dashed border-gray-300 p-10 text-center">
          <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-gray-100">
            <i class="fa fa-building text-gray-500"></i>
          </div>
          <h3 class="text-base font-semibold">{{ tenant_trans('list.text_003') }}</h3>
          <p class="mt-1 text-sm text-gray-600">{{ tenant_trans('list.text_004') }}</p>
          <div class="mt-4">
            <a class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700"
              href="{{ route('admin.tenants.create') }}">
              <i class="fa fa-plus text-[12px]"></i>{{ tenant_trans('list.text_005') }}</a>
          </div>
        </div>
      @endif

      <div class="mt-2">
        <x-admin::app.paginations :paginator="$tenants" />
      </div>
    </div>
  </div>
</x-app-layout>
