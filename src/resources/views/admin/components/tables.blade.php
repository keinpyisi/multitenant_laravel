@props([
    'headers' => [],
    'rows' => [],
    'striped' => true,
    'stickyHeader' => true,
    'compact' => false,
    'empty' => 'データがありません',
])

@php
  $currentSort = request('sort');
  $currentDir = request('dir', 'asc');
  $cellX = $compact ? 'px-4 py-2' : 'px-6 py-3';
  $rowHover = 'hover:bg-gray-50';
  $rowStripe = $striped ? 'odd:bg-white even:bg-gray-50/50' : 'bg-white';
  $tableId = $attributes->get('id') ?? 'tbl_' . Str::random(6);
@endphp

<div class="shadow-xs relative rounded-lg border border-gray-200 bg-white">
  @if (isset($header))
    <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-4 py-3">
      {{ $header }}
    </div>
  @endif

  <div class="relative overflow-x-auto">
    <table class="w-full table-fixed text-left text-sm text-gray-700 rtl:text-right" id="{{ $tableId }}"
      style="table-layout: fixed;">
      <thead class="text-xs uppercase text-gray-700">
        <tr class="bg-gray-100">
          @foreach ($headers as $header)
            @php
              $isArray = is_array($header);
              $label = $isArray ? $header['label'] ?? '' : $header;
            @endphp
            <th
              class="{{ $cellX }} {{ $stickyHeader ? 'sticky top-0 z-10 bg-gray-100' : '' }} font-semibold text-gray-800"
              scope="col">
              <span>{{ $label }}</span>
            </th>
          @endforeach
        </tr>
      </thead>

      <tbody>
        @forelse ($rows as $row)
          <tr class="{{ $rowStripe }} {{ $rowHover }} border-b border-gray-200 transition-colors duration-150">
            @foreach ($row as $key => $value)
              @if ($loop->first)
                <th class="{{ $cellX }} whitespace-nowrap font-medium text-gray-900" scope="row">
                  {{ $value }}
                </th>
              @elseif (is_array($value))
                {{-- Actions cell --}}
                <td class="{{ $cellX }}">
                  <div class="flex flex-wrap items-center gap-2">
                    @foreach ($value as $action)
                      @php
                        $target =
                            isset($action['target']) && $action['target'] === 'new'
                                ? 'target="_blank" rel="noopener noreferrer"'
                                : '';
                      @endphp

                      @if (is_array($action) && isset($action['label'], $action['class']))
                        @if (($action['which_type'] ?? '') === 'button')
                          <button aria-label="{{ $action['label'] }}"
                            class="{{ $action['class'] }} focus:outline-hidden inline-flex items-center gap-1 rounded-md px-3 py-1.5 text-xs font-medium focus:ring-2 focus:ring-emerald-500"
                            data-id="{{ $action['data-id'] ?? '' }}" data-name="{{ $action['data-name'] ?? '' }}"
                            id="{{ $action['id'] ?? '' }}" type="button">
                            {{ $action['label'] }}
                          </button>
                        @elseif (($action['which_type'] ?? '') === 'submit')
                          @if (($action['type'] ?? '') === 'button')
                            {{-- IMPORTANT: render button as type="button" to avoid instant submit --}}
                            <form {!! $target !!} action="{{ $action['url'] }}" class="inline"
                              method="{{ in_array($action['method'] ?? 'GET', ['DELETE', 'PUT']) ? 'POST' : $action['method'] ?? 'GET' }}">
                              @csrf
                              @if (isset($action['method']) && in_array($action['method'], ['DELETE', 'PUT']))
                                @method($action['method'])
                              @endif
                              <button aria-label="{{ $action['label'] }}"
                                class="{{ $action['class'] }} delete_btn focus:outline-hidden inline-flex items-center gap-1 rounded-md px-3 py-1.5 text-xs font-medium focus:ring-2 focus:ring-emerald-500"
                                data-id="{{ $action['data-id'] ?? '' }}" data-name="{{ $action['data-name'] ?? '' }}"
                                id="{{ $action['id'] ?? '' }}" type="button">
                                {{ $action['label'] }}
                              </button>
                            </form>
                          @else
                            <a {!! $target !!} aria-label="{{ $action['label'] }}"
                              class="{{ $action['class'] }} detail_btn focus:outline-hidden inline-flex items-center gap-1 rounded-md px-3 py-1.5 text-xs font-medium focus:ring-2 focus:ring-emerald-500"
                              data-id="{{ $action['data-id'] ?? '' }}" data-name="{{ $action['data-name'] ?? '' }}"
                              href="{{ $action['url'] }}" id="{{ $action['id'] ?? '' }}">
                              {{ $action['label'] }}
                            </a>
                          @endif
                        @endif
                      @endif
                    @endforeach
                  </div>
                </td>
              @else
                <td class="{{ $cellX }} truncate align-top text-gray-700">
                  {!! $value !!}
                </td>
              @endif
            @endforeach
          </tr>
        @empty
          <tr>
            <td class="px-6 py-10 text-center text-sm text-gray-500" colspan="{{ count($headers) }}">
              {{ $empty }}
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  @if (isset($footer))
    <div class="border-t border-gray-200 px-4 py-3">
      {{ $footer }}
    </div>
  @endif
</div>
