<header class="sticky top-0 z-30 border-b border-gray-200 bg-white/90 backdrop-blur-md" role="banner">
  <div class="px-4 sm:px-6 lg:px-8">
    <div class="flex h-16 items-center justify-between">
      <!-- Left -->
      <div class="flex items-center gap-3">
        <button :aria-expanded="sidebarOpen" @click.stop="sidebarOpen = !sidebarOpen" aria-controls="sidebar"
          class="focus:outline-hidden rounded-sm p-2 text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:ring-2 focus:ring-emerald-500 lg:hidden"
          type="button">
          <span class="sr-only">{{ tenant_trans('header.text_001') }}</span>
          <svg aria-hidden="true" class="h-6 w-6" fill="currentColor" viewBox="0 0 24 24">
            <rect height="2" width="16" x="4" y="5"></rect>
            <rect height="2" width="16" x="4" y="11"></rect>
            <rect height="2" width="16" x="4" y="17"></rect>
          </svg>
        </button>

        @hasSection('pageTitle')
          <h1 class="hidden text-base font-semibold text-gray-900 sm:block">@yield('pageTitle')</h1>
        @endif
      </div>

      <!-- Right -->
      <div class="flex items-center gap-2 sm:gap-3">
        {{-- Global search (optional) --}}
        {{-- <form role="search" aria-label="{{ tenant_trans('header.text_009') }}" method="GET" action="{{ route('admin.tenants.index') }}" class="hidden md:block">
 <label for="global-q" class="sr-only">{{ tenant_trans('header.search') }}</label>
 <div class="relative">
 <input
 id="global-q" name="q" type="search" value="{{ request('q') }}" placeholder="検索…"
 class="w-64 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm placeholder:text-gray-400 focus:border-emerald-500 focus:ring-emerald-500"
 />
 <button type="submit" aria-label="{{ tenant_trans('header.search') }}"
 class="absolute right-1.5 top-1.5 inline-flex h-7 items-center justify-center rounded-md bg-emerald-600 px-2 text-xs font-medium text-white hover:bg-emerald-700 focus:outline-hidden focus:ring-2 focus:ring-emerald-500">
 <i class="fa fa-search"></i>
 </button>
 </div>
 </form> --}}

        {{-- Notifications --}}
        {{-- <div class="relative" x-data="{
 open:false, count:0, list:[],
 init(){
 const TENANT = (location.pathname.split('/')[2]||'');
 const EVENT = `notify:update:${TENANT}`;
 const update = (e)=>{
 const data = e?.detail || {};
 this.list = data.list || [];
 this.count = (this.list.filter(x=>!x.read_at).length)||0;
 };
 window.addEventListener(EVENT, update);
 try{ this.list = (window.notify?.getList?.()||[]); this.count = this.list.filter(x=>!x.read_at).length; }catch(_){}
 },
 markAllRead(){
 try{
 const ids = (this.list||[]).filter(x=>!x.read_at && x.id).map(x=>x.id);
 if(ids.length) window.notify?.markRead?.(ids);
 this.count = 0;
 }catch(_){}
 }
 }">
 <button
 type="button"
 class="relative rounded-sm p-2 text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-hidden focus:ring-2 focus:ring-emerald-500"
 @click="open = !open"
 @click.outside="open = false"
 @keydown.escape.window="open = false"
 :aria-expanded="open" aria-haspopup="menu" aria-label="{{ tenant_trans('header.text_010') }}" title="{{ tenant_trans('header.text_011') }}"
 >
 <svg class="h-6 w-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
 <path d="M12 2a6 6 0 00-6 6v3.764l-1.553 3.106A1 1 0 005.369 16H18.63a1 1 0 00.922-1.13L18 11.764V8a6 6 0 00-6-6z"></path>
 <path d="M9 18a3 3 0 006 0H9z"></path>
 </svg>
 <span
 x-show="count>0" x-cloak
 class="absolute -right-0.5 -top-0.5 inline-flex min-h-[1.25rem] min-w-[1.25rem] items-center justify-center rounded-full bg-red-600 px-1.5 text-[11px] font-bold leading-none text-white ring-2 ring-white"
 x-text="count>99?'99+':count"
 aria-label="{{ tenant_trans('header.text_014') }}"
 >
 </button>

 <div
 x-show="open" x-transition
 class="absolute right-0 mt-2 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-md bg-white shadow-lg ring-1 ring-black/5"
 role="menu" aria-label="{{ tenant_trans('header.text_012') }}"
 >
 <div class="flex items-center justify-between border-b border-gray-200 px-3 py-2 text-sm font-medium">
 <span>{{ tenant_trans('header.text_004') }}</span>
 <button type="button" class="rounded-sm px-2 py-1 text-xs text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-hidden focus:ring-2 focus:ring-emerald-500" @click="markAllRead()">{{ tenant_trans('header.text_005') }}</button>
 </div>
 <ul class="max-h-80 overflow-auto">
 <template x-if="(list||[]).length===0">
 <li class="p-4 text-sm text-gray-500">{{ tenant_trans('header.text_006') }}</li>
 </template>
 <template x-for="item in list" :key="item.id || item.created_at">
 <li class="px-3 py-2 text-sm hover:bg-gray-50">
 <div class="flex items-start gap-2">
 <span class="mt-0.5 inline-block h-2 w-2 rounded-full" :class="item.read_at ? 'bg-gray-300' : 'bg-emerald-500'"></span>
 <div class="min-w-0">
 <p class="truncate font-medium text-gray-900" x-text="item.title||'通知'"></p>
 <p class="truncate text-gray-600" x-text="item.message||''"></p>
 <p class="mt-0.5 text-[11px] text-gray-400" x-text="new Date(item.created_at).toLocaleString()"></p>
 </div>
 </div>
 </li>
 </template>
 </ul>
 </div>
 </div> --}}

        <!-- User menu -->
        <div class="relative" x-data="{ open: false }">
          <button :aria-expanded="open" @click.outside="open=false" @click="open = !open"
            @keydown.escape.window="open=false" aria-haspopup="menu" aria-label="{{ tenant_trans('header.text_013') }}"
            class="focus:outline-hidden relative flex items-center gap-2 rounded-sm px-2 py-1.5 hover:bg-gray-100 focus:ring-2 focus:ring-emerald-500"
            id="user-menu-button" type="button">
            <div class="flex h-8 w-8 items-center justify-center rounded-full bg-gray-200 text-gray-700">
              <span class="text-sm font-medium">{{ mb_substr(Auth::guard('admin_web')->user()->name, 0, 1) }}</span>
            </div>
            <span
              class="hidden text-sm font-medium text-gray-700 sm:block">{{ Auth::guard('admin_web')->user()->name }}</span>
            <svg aria-hidden="true" class="h-4 w-4 text-gray-500" fill="none" stroke="currentColor"
              viewBox="0 0 24 24">
              <path d="M19 9l-7 7-7-7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
            </svg>
          </button>

          <div aria-labelledby="user-menu-button"
            class="absolute right-0 mt-2 w-48 overflow-hidden rounded-md bg-white py-1 shadow-lg ring-1 ring-black/5"
            role="menu" x-show="open" x-transition>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 focus:bg-gray-100"
              href="{{ route('admin.users.index') }}" role="menuitem">{{ tenant_trans('header.text_007') }}</a>
            <form action="{{ route('tenant.users.logout', ['tenant' => 'admin']) }}" method="POST">
              @csrf
              <button class="block w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 focus:bg-gray-100"
                role="menuitem" type="submit">{{ tenant_trans('header.logout') }}</button>
            </form>
          </div>
        </div>

      </div>
    </div>
  </div>
</header>
