@php
    $lastSeen = $getLastSeen();
    $online = \Illuminate\Support\Js::from(__('hibira-filament::online.online'));
    $offline = \Illuminate\Support\Js::from($lastSeen ?? __('hibira-filament::online.offline'));
@endphp

<div style="display: flex; padding: 0.25rem 0.75rem">
<span
    x-data="{ id: @js($getUserId()) }"
    x-bind:aria-label="$store.hibiraOnline?.has(id) ? {{ $online }} : {{ $offline }}"
    x-tooltip="{ content: $store.hibiraOnline?.has(id) ? {{ $online }} : {{ $offline }}, theme: $store.theme }"
    x-bind:style="'display: inline-block; width: 0.625rem; height: 0.625rem; border-radius: 9999px; background: ' + ($store.hibiraOnline?.has(id) ? ($store.hibiraOnline.page(id)?.away ? '#f59e0b' : '#22c55e') : '#d1d5db')"
    data-hibira-online-dot
    role="img"
></span>
</div>
