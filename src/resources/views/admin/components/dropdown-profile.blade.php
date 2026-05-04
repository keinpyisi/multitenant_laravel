@props([
    'align' => 'right',
])

<div class="relative inline-flex" x-data="{ open: false }">
  <button :aria-expanded="open" @click.prevent="open = !open" aria-haspopup="true"
    class="group inline-flex items-center justify-center">
    <div class="flex items-center truncate">
      <span
        class="ml-2 truncate text-sm font-medium text-gray-600 group-hover:text-gray-800 dark:text-gray-100 dark:group-hover:text-white"></span>
      <svg aria-hidden="true" class="svg-inline--fa fa-user" data-fa-i2svg="" data-icon="user" data-prefix="far"
        focusable="false" role="img" viewBox="0 0 448 512" xmlns="http://www.w3.org/2000/svg">
        <path
          d="M304 128a80 80 0 1 0 -160 0 80 80 0 1 0 160 0zM96 128a128 128 0 1 1 256 0A128 128 0 1 1 96 128zM49.3 464l349.5 0c-8.9-63.3-63.3-112-129-112l-91.4 0c-65.7 0-120.1 48.7-129 112zM0 482.3C0 383.8 79.8 304 178.3 304l91.4 0C368.2 304 448 383.8 448 482.3c0 16.4-13.3 29.7-29.7 29.7L29.7 512C13.3 512 0 498.7 0 482.3z"
          fill="currentColor">
        </path>
      </svg>
      <span class="d-none d-md-inline">{{ tenant_trans('dropdown_profile.text_001') }}</span>
      <svg class="ml-1 h-3 w-3 shrink-0 fill-current text-gray-400 dark:text-gray-500" viewBox="0 0 12 12">
        <path d="M5.9 11.4L.5 6l1.4-1.4 4 4 4-4L11.3 6z" />
      </svg>
    </div>
  </button>
  <div @click.away="open = false" @keydown.escape.window="open = false"
    class="{{ $align === 'right' ? 'right-0' : 'left-0' }} absolute top-full z-10 mt-1 min-w-44 origin-top-right overflow-hidden rounded-lg border border-gray-200 bg-white py-1.5 shadow-lg dark:border-gray-700/60 dark:bg-gray-800"
    x-cloak x-show="open" x-transition:enter-end="opacity-100 translate-y-0"
    x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter="transition ease-out duration-200""
    x-transition:leave-end="opacity-0" x-transition:leave-start="opacity-100"
    x-transition:leave="transition ease-out duration-200">
    <ul>
      <li>
        <form action="{{ route('admin.users.logout') }}" method="POST" x-data>
          @csrf
          <a @click.prevent="$root.submit();"
            class="flex items-center px-3 py-1 text-sm font-medium text-violet-500 hover:text-violet-600 dark:hover:text-violet-400"
            href="">
            {{ __('Sign Out') }}
          </a>
        </form>
      </li>
    </ul>
  </div>
</div>
