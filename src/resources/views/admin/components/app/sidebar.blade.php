{{-- Light-mode only --}}
<div class="min-w-fit" x-data="sidebar()" x-init="init()">
  <!-- Backdrop (mobile) -->
  <div :class="sidebarOpen ? 'opacity-100' : 'opacity-0 pointer-events-none'" @click="sidebarOpen = false"
    aria-hidden="true" class="fixed inset-0 z-40 bg-gray-900/30 transition-opacity duration-200 lg:z-auto lg:hidden"
    x-cloak></div>

  <!-- Sidebar -->
  <aside
    :class="{
        'translate-x-0': sidebarOpen,
        '-translate-x-64': !sidebarOpen,
        'lg:w-64': sidebarExpanded,
        'lg:w-20': !sidebarExpanded
    }"
    @click.outside="sidebarOpen = false" @keydown.escape.window="sidebarOpen = false" aria-label="Main"
    class="no-scrollbar shadow-xs absolute left-0 top-0 z-40 flex h-[100dvh] w-64 shrink-0 flex-col overflow-y-auto rounded-r-2xl bg-white p-4 transition-all duration-200 ease-in-out lg:static lg:left-auto lg:top-auto lg:w-20 lg:translate-x-0 2xl:!w-64"
    id="sidebar" role="navigation">
    <!-- Header -->
    <div class="mb-6 flex items-center justify-between pr-3 sm:px-2">
      <!-- Toggle (mobile) -->
      <button :aria-expanded="sidebarOpen" @click.stop="sidebarOpen = !sidebarOpen" aria-controls="sidebar"
        class="focus:outline-hidden text-gray-600 hover:text-gray-900 focus:ring-2 focus:ring-emerald-500 lg:hidden"
        type="button">
        <span class="sr-only">{{ tenant_trans('sidebar.text_036') }}</span>
        <svg aria-hidden="true" class="h-6 w-6" fill="currentColor" viewBox="0 0 24 24">
          <path d="M10.7 18.7l1.4-1.4L7.8 13H20v-2H7.8l4.3-4.3-1.4-1.4L4 12z" />
        </svg>
      </button>

      <!-- Logo -->
      <a class="focus:outline-hidden block rounded-sm focus:ring-2 focus:ring-emerald-500"
        href="/backend/admin/tenants">
        <svg class="op_ascon_logo is-done" height="32" id="op_ascon_logo" viewBox="-1 0 303 99" width="66"
          xmlns="http://www.w3.org/2000/svg">
          <path class="st0" d="M117.3,27.3l-0.3,2.8h-12.3l0.5-2.8c1.3-7.7-3.1-13.5-10.2-13.8c-7.7,0-14.1,6.1-14.6,13.8c-0.5,8.2,5.6,11.8,12.3,14.3
 c13.8,5.1,22,17.4,19,31.9c-2.6,12.5-12,24.8-29.2,23.2c-13.6-1-23.1-13.3-20.5-28.4c0-1.5,0.3-3.1,0.8-4.9h11.8
 c-0.5,1.5-0.8,3.1-1,4.6c-1,8.2,3.1,13.3,10,14.3c7.4,0.5,14.1-4.9,15.1-12.3c1.5-8.7-6.1-12.8-13.8-16.6c-11-5.1-19-12.8-16.6-27.8
 C69.9,11.5,81.9,0.5,96.3,0C109.8,0,119.8,12.3,117.3,27.3 M178,27.3l-1.8,10.7h-12.3l1.8-10.7c1.3-7.7-3.3-13.8-10.2-13.8
 c-7.7,0.3-14.1,6.1-14.9,13.8l-6.7,41.1c-1.3,7.7,3.3,14.3,10.2,14.3c7.4,0,13.3-5.1,15.1-15.3l1.5-9.7h12.3l-1.8,10.7
 c-3.6,23.8-19.2,29.6-29.5,28.4c-13.6-1.5-22.5-13.3-20-28.4l6.4-41.1C131.6,8.9,143.9,0,157.5,0C171,0,180.3,12.3,178,27.3
 M232,68.7c-3.6,23.8-19.2,29.4-29.5,28.1c-13.6-1.5-22.5-13.3-20-28.4l6.7-41.1C192.3,8.9,204.6,0,218.2,0
 c13.6,0,22.8,12.3,20.2,27.3L232,68.7 M216.1,13.5c-7.7,0.3-14.1,6.1-14.6,13.8l-6.7,41.1c-1.3,7.7,3.1,14.3,10.2,14.3
 c7.4,0,13.3-5.1,15.1-15.3l6.4-40.4c1.5-5.9-2-12-8.2-13.3c0,0,0,0-0.3,0l0,0C217.7,13.5,216.9,13.5,216.1,13.5 M57.1,27.3
 C59.4,12.3,50.1,0,36.6,0S9.9,12.3,7.4,27.3l-0.5,2.8h12.3l0.5-2.8c1-7.4,7.2-13.3,14.9-13.8c6.9,0,11.5,6.1,10.2,13.8L43,38.1H30.4
 c-13.6,0-26.1,9.5-29.7,27.3s6.9,30.4,20.5,30.4c5.1,0,10-1.5,14.1-4.3c2.8,2.8,6.9,4.1,10.8,3.1l3.3-21.2L57.1,27.3 M38.4,68.7
 c-1,7.4-7.2,13.3-14.9,13.8c-6.9,0-13.1-5.1-10.5-16.9c1.3-7.7,7.7-13.3,15.4-13.8h12.6L38.4,68.7z M262,27.3
 c1.5-9.2,7.7-13.8,14.9-13.8c7.2,0,11.5,6.1,10.2,13.8l-10.5,66.9h12.6l10-64.4c4.1-20.4-6.7-29.9-20-29.9c-5.1,0-10,1.5-14.1,4.3
 c-2.8-2.8-6.9-4.1-10.8-3.1l-14.9,93h12.3L262,27.3z" fill="#E52183" stroke="#E52183"></path>
        </svg>
      </a>

      @if (App::environment('local') || App::environment('staging'))
        <span
          class="{{ App::environment('local') ? 'border-blue-500 text-blue-700' : '' }} {{ App::environment('staging') ? 'border-yellow-500 text-yellow-700' : '' }} inline-block rounded-sm border-2 bg-white px-2 py-1 text-xs font-medium shadow-[0_0_0_2px_rgba(0,0,0,0.08)]">
          {{ App::environment('local') ? 'ローカール環境 (Local)' : '検証環境 (Staging)' }}
        </span>
      @endif
    </div>

    <!-- Sections -->
    <nav class="space-y-8">
      <div>
        <h3 class="pl-3 text-xs font-semibold uppercase tracking-wide text-gray-600">
          <span :class="{ 'hidden': sidebarExpanded }" class="hidden w-6 text-center lg:block 2xl:hidden">•••</span>
          <span :class="{ '!block': sidebarExpanded, 'hidden': !sidebarExpanded }"
            class="lg:hidden 2xl:block">Pages</span>
        </h3>

        <ul class="mt-3">
          @php $isClients = in_array(Request::segment(3), ['tenants']); @endphp
          <li :class="isActive ? 'from-violet-500/[0.12]' : 'to-violet-500/[0.04]'"
            class="mb-0.5 rounded-lg bg-[linear-gradient(135deg,var(--tw-gradient-stops))] py-2 pl-3 pr-2 last:mb-0"
            x-data="collapsible(@js($isClients))">
            <button :aria-controls="$id('menu-clients')" :aria-expanded="open" @click="open = !open; setExpanded(true)"
              class="focus:outline-hidden flex w-full items-center justify-between gap-2 rounded-sm px-1 text-left text-gray-700 hover:text-gray-900 focus:ring-2 focus:ring-emerald-500"
              title="{{ tenant_trans('sidebar.client') }}" type="button">
              <span class="flex min-w-0 items-center">
                <svg :class="isActive ? 'text-violet-600' : 'text-gray-600'" aria-hidden="true" class="h-4 w-4 shrink-0"
                  fill="currentColor" viewBox="0 0 16 16">
                  <path
                    d="M5.936.278A7.983 7.983 0 0 1 8 0a8 8 0 1 1-8 8c0-.722.104-1.413.278-2.064a1 1 0 1 1 1.932.516A5.99 5.99 0 0 0 2 8a6 6 0 1 0 6-6c-.53 0-1.045.076-1.548.21A1 1 0 1 1 5.936.278Z" />
                  <path
                    d="M6.068 7.482A2.003 2.003 0 0 0 8 10a2 2 0 1 0-.518-3.932L3.707 2.293a1 1 0 0 0-1.414 1.414l3.775 3.775Z" />
                </svg>
                <span :class="{ 'lg:opacity-100': sidebarExpanded, 'lg:opacity-0 2xl:opacity-100': !sidebarExpanded }"
                  class="ml-3 truncate text-sm font-medium">{{ tenant_trans('sidebar.client') }}</span>
              </span>
              <svg :class="{ 'rotate-180': open }" aria-hidden="true"
                class="ml-1 h-3 w-3 shrink-0 text-gray-600 transition-transform duration-200" fill="currentColor"
                viewBox="0 0 12 12">
                <path d="M5.9 11.4L.5 6l1.4-1.4 4 4 4-4L11.3 6z" />
              </svg>
            </button>

            <div :id="$id('menu-clients')" class="lg:hidden 2xl:block" x-collapse x-show="open">
              <ul class="mt-1 pl-7">
                <li class="mb-1 last:mb-0">
                  @php $active = Request::routeIs('admin.tenants.index'); @endphp
                  <a :class="{
                      'text-violet-600': @js($active),
                      'text-gray-600 hover:text-gray-900': !@js($active)
                  }"
                    class="focus:outline-hidden block rounded-sm px-2 py-1 text-sm font-medium transition focus:ring-2 focus:ring-emerald-500"
                    href="{{ route('admin.tenants.index') }}" title="{{ tenant_trans('sidebar.text_046') }}">
                    <span
                      :class="{ 'lg:opacity-100': sidebarExpanded, 'lg:opacity-0 2xl:opacity-100': !sidebarExpanded }">{{ tenant_trans('sidebar.text_038') }}</span>
                  </a>
                </li>
                <li class="mb-1 last:mb-0">
                  @php $active = Request::routeIs('admin.tenants.create'); @endphp
                  <a :class="{
                      'text-violet-600': @js($active),
                      'text-gray-600 hover:text-gray-900': !@js($active)
                  }"
                    class="focus:outline-hidden block rounded-sm px-2 py-1 text-sm font-medium transition focus:ring-2 focus:ring-emerald-500"
                    href="{{ route('admin.tenants.create') }}" title="{{ tenant_trans('sidebar.text_047') }}">
                    <span
                      :class="{ 'lg:opacity-100': sidebarExpanded, 'lg:opacity-0 2xl:opacity-100': !sidebarExpanded }">{{ tenant_trans('sidebar.text_039') }}</span>
                  </a>
                </li>
              </ul>
            </div>
          </li>

          @php $isSettings = in_array(Request::segment(3), ['users', 'maitenance']); @endphp
          <li :class="isActive ? 'from-violet-500/[0.12]' : 'to-violet-500/[0.04]'"
            class="mb-0.5 rounded-lg bg-[linear-gradient(135deg,var(--tw-gradient-stops))] py-2 pl-3 pr-2 last:mb-0"
            x-data="collapsible(@js($isSettings))">
            <button :aria-controls="$id('menu-settings')" :aria-expanded="open"
              @click="open = !open; setExpanded(true)"
              class="focus:outline-hidden flex w-full items-center justify-between gap-2 rounded-sm px-1 text-left text-gray-700 hover:text-gray-900 focus:ring-2 focus:ring-emerald-500"
              title="{{ tenant_trans('sidebar.settings') }}" type="button">
              <span class="flex min-w-0 items-center">
                <svg :class="isActive ? 'text-violet-600' : 'text-gray-600'" aria-hidden="true"
                  class="h-4 w-4 shrink-0" fill="currentColor" viewBox="0 0 16 16">
                  <path
                    d="M10.5 1a3.502 3.502 0 0 1 3.355 2.5H15a1 1 0 1 1 0 2h-1.145a3.502 3.502 0 0 1-6.71 0H1a1 1 0 0 1 0-2h6.145A3.502 3.502 0 0 1 10.5 1ZM9 4.5a1.5 1.5 0 1 1 3 0 1.5 1.5 0 0 1-3 0ZM5.5 9a3.502 3.502 0 0 1 3.355 2.5H15a1 1 0 1 1 0 2H8.855a3.502 3.502 0 0 1-6.71 0H1a1 1 0 1 1 0-2h1.145A3.502 3.502 0 0 1 5.5 9ZM4 12.5a1.5 1.5 0 1 0 3 0 1.5 1.5 0 0 0-3 0Z" />
                </svg>
                <span :class="{ 'lg:opacity-100': sidebarExpanded, 'lg:opacity-0 2xl:opacity-100': !sidebarExpanded }"
                  class="ml-3 truncate text-sm font-medium">{{ tenant_trans('sidebar.settings') }}</span>
              </span>
              <svg :class="{ 'rotate-180': open }" aria-hidden="true"
                class="ml-1 h-3 w-3 shrink-0 text-gray-600 transition-transform duration-200" fill="currentColor"
                viewBox="0 0 12 12">
                <path d="M5.9 11.4L.5 6l1.4-1.4 4 4 4-4L11.3 6z" />
              </svg>
            </button>

            <div :id="$id('menu-settings')" class="lg:hidden 2xl:block" x-collapse x-show="open">
              <ul class="mt-1 pl-7">
                <li class="mb-1 last:mb-0">
                  @php $active = Request::routeIs('admin.users.index'); @endphp
                  <a :class="{
                      'text-violet-600': @js($active),
                      'text-gray-600 hover:text-gray-900': !@js($active)
                  }"
                    class="focus:outline-hidden block rounded-sm px-2 py-1 text-sm font-medium transition focus:ring-2 focus:ring-emerald-500"
                    href="{{ route('admin.users.index') }}" title="{{ tenant_trans('sidebar.text_048') }}">
                    <span
                      :class="{ 'lg:opacity-100': sidebarExpanded, 'lg:opacity-0 2xl:opacity-100': !sidebarExpanded }">{{ tenant_trans('sidebar.text_041') }}</span>
                  </a>
                </li>
                <li class="mb-1 last:mb-0">
                  @php $active = Request::routeIs('admin.maitenance.index'); @endphp
                  <a :class="{
                      'text-violet-600': @js($active),
                      'text-gray-600 hover:text-gray-900': !@js($active)
                  }"
                    class="focus:outline-hidden block rounded-sm px-2 py-1 text-sm font-medium transition focus:ring-2 focus:ring-emerald-500"
                    href="{{ route('admin.maitenance.index') }}" title="{{ tenant_trans('sidebar.text_049') }}">
                    <span
                      :class="{ 'lg:opacity-100': sidebarExpanded, 'lg:opacity-0 2xl:opacity-100': !sidebarExpanded }">{{ tenant_trans('sidebar.text_042') }}</span>
                  </a>
                </li>
              </ul>
            </div>
          </li>

          {{-- ========== Logs (single link) ========== --}}
          @php
            $logsRouteName = \Illuminate\Support\Facades\Route::has('admin.tenants.logs')
                ? 'admin.tenants.logs'
                : (\Illuminate\Support\Facades\Route::has('tenants.logs')
                    ? 'tenants.logs'
                    : null);
            $logsHref = $logsRouteName ? route($logsRouteName) : url('/backend/admin/logs');
            $activeLogs = $logsRouteName ? request()->routeIs($logsRouteName) : Request::segment(3) === 'logs';
          @endphp
          <li :class="@js($activeLogs) ? 'from-violet-500/[0.12]' : 'to-violet-500/[0.04]'"
            class="mb-0.5 rounded-lg bg-[linear-gradient(135deg,var(--tw-gradient-stops))] py-2 pl-3 pr-2 last:mb-0">
            <a :class="{
                'text-violet-600': @js($activeLogs),
                'text-gray-600 hover:text-gray-900': !@js($activeLogs)
            }"
              class="focus:outline-hidden flex items-center rounded-sm px-1 py-2 text-sm font-medium transition focus:ring-2 focus:ring-emerald-500"
              href="{{ $logsHref }}" title="{{ tenant_trans('sidebar.text_050') }}">
              <svg :class="@js($activeLogs) ? 'text-violet-600' : 'text-gray-600'" aria-hidden="true"
                class="h-4 w-4 shrink-0" fill="currentColor" viewBox="0 0 16 16">
                <path
                  d="M2 2.5A1.5 1.5 0 0 1 3.5 1h9A1.5 1.5 0 0 1 14 2.5V12a2 2 0 0 1-2 2H6.414a2 2 0 0 1-1.414-.586L2.586 11.0A2 2 0 0 1 2 9.586V2.5ZM4 3a1 1 0 0 0-1 1v6.586L6.414 14H12a1 1 0 0 0 1-1V3H4Z" />
                <path d="M5 5h6v1H5V5Zm0 2h6v1H5V7Zm0 2h4v1H5V9Z" />
              </svg>
              <span :class="{ 'lg:opacity-100': sidebarExpanded, 'lg:opacity-0 2xl:opacity-100': !sidebarExpanded }"
                class="ml-3 truncate">{{ tenant_trans('sidebar.text_043') }}</span>
            </a>
          </li>
          {{-- ========== /Logs ========== --}}

          {{-- ========== Logs (single link) ========== --}}
          @php
            $logsRouteName = \Illuminate\Support\Facades\Route::has('admin.tenants.file_manager')
                ? 'admin.tenants.file_manager'
                : (\Illuminate\Support\Facades\Route::has('tenants.file_manager')
                    ? 'tenants.file_manager'
                    : null);
            $logsHref = $logsRouteName ? route($logsRouteName) : url('/backend/admin/file-manager');
            $activeLogs = $logsRouteName ? request()->routeIs($logsRouteName) : Request::segment(3) === 'file-manager';
          @endphp
          <li :class="@js($activeLogs) ? 'from-violet-500/[0.12]' : 'to-violet-500/[0.04]'"
            class="mb-0.5 rounded-lg bg-[linear-gradient(135deg,var(--tw-gradient-stops))] py-2 pl-3 pr-2 last:mb-0">
            <a :class="{
                'text-violet-600': @js($activeLogs),
                'text-gray-600 hover:text-gray-900': !@js($activeLogs)
            }"
              class="focus:outline-hidden flex items-center rounded-sm px-1 py-2 text-sm font-medium transition focus:ring-2 focus:ring-emerald-500"
              href="{{ $logsHref }}" title="{{ tenant_trans('sidebar.text_051') }}">
              <svg aria-hidden="true":class="@js($activeLogs) ? 'text-violet-600' : 'text-gray-600'"
                class="h-5 w-5 shrink-0" fill="currentColor" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg">
                <path d="M2 5a2 2 0 012-2h4l2 2h6a2 2 0 012 2v7a2 2 0 01-2 2H4a2 2 0 01-2-2V5z" />
              </svg>

              <span :class="{ 'lg:opacity-100': sidebarExpanded, 'lg:opacity-0 2xl:opacity-100': !sidebarExpanded }"
                class="ml-3 truncate">{{ tenant_trans('sidebar.text_044') }}</span>
            </a>
          </li>
          {{-- ========== /Logs ========== --}}
          {{-- ========== Health Graphs (single link) ========== --}}
          @php
            $graphsRouteName = \Illuminate\Support\Facades\Route::has('admin.api.health.graphs')
                ? 'admin.api.health.graphs'
                : (\Illuminate\Support\Facades\Route::has('health.graphs')
                    ? 'health.graphs'
                    : null);
            $graphsHref = $graphsRouteName ? route($graphsRouteName) : url('/backend/admin/graphs');
            $activeGraphs = $graphsRouteName ? request()->routeIs($graphsRouteName) : Request::segment(3) === 'graphs';
          @endphp
          <li :class="@js($activeGraphs) ? 'from-violet-500/[0.12]' : 'to-violet-500/[0.04]'"
            class="mb-0.5 rounded-lg bg-[linear-gradient(135deg,var(--tw-gradient-stops))] py-2 pl-3 pr-2 last:mb-0">
            <a :class="{
                'text-violet-600': @js($activeGraphs),
                'text-gray-600 hover:text-gray-900': !@js($activeGraphs)
            }"
              class="focus:outline-hidden flex items-center rounded-sm px-1 py-2 text-sm font-medium transition focus:ring-2 focus:ring-emerald-500"
              href="{{ $graphsHref }}" title="{{ tenant_trans('sidebar.text_052') }}">
              <svg :class="@js($activeGraphs) ? 'text-violet-600' : 'text-gray-600'" aria-hidden="true"
                class="h-5 w-5 shrink-0" fill="none" stroke-width="1.8" stroke="currentColor"
                viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path d="M3 12h3l3 8 4-16 3 8h5" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
              <span :class="{ 'lg:opacity-100': sidebarExpanded, 'lg:opacity-0 2xl:opacity-100': !sidebarExpanded }"
                class="ml-3 truncate">{{ tenant_trans('sidebar.text_045') }}</span>
            </a>
          </li>
          {{-- ========== /Health Graphs ========== --}}

        </ul>
      </div>
    </nav>

    <!-- Expand / collapse (desktop only) -->
    <div class="mt-auto hidden justify-end pt-3 lg:inline-flex 2xl:hidden">
      <div class="px-3 py-2">
        <button :aria-pressed="sidebarExpanded" @click.prevent="setExpanded(!sidebarExpanded)"
          class="focus:outline-hidden rounded-sm text-gray-600 transition-colors hover:text-gray-900 focus:ring-2 focus:ring-emerald-500"
          title="{{ tenant_trans('sidebar.text_053') }}" type="button">
          <svg :class="{ 'rotate-180': sidebarExpanded }" aria-hidden="true"
            class="h-6 w-6 transition-transform duration-200" fill="currentColor" viewBox="0 0 24 24">
            <path d="M13.293 6.293 7.586 12l5.707 5.707 1.414-1.414L10.414 12l4.707-4.707-1.414-1.414z" />
          </svg>
        </button>
      </div>
    </div>
  </aside>
</div>

<script>
  function sidebar() {
    return {
      sidebarOpen: false,
      sidebarExpanded: JSON.parse(localStorage.getItem('sidebar-expanded') ?? 'true'),
      init() {
        this.$watch('sidebarExpanded', (v) => {
          localStorage.setItem('sidebar-expanded', JSON.stringify(v));
          document.documentElement.toggleAttribute('data-sidebar-expanded', v);
        });
        document.documentElement.toggleAttribute('data-sidebar-expanded', this.sidebarExpanded);
      },
      setExpanded(v) {
        this.sidebarExpanded = v;
      },
    };
  }

  function collapsible(isActive = false) {
    return {
      isActive: !!isActive,
      open: !!isActive
    };
  }
</script>
