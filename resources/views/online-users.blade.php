@include('hibira-filament::partials.online-store')

<div
    x-data="{ open: false }"
    x-on:keydown.escape.window="open = false"
    x-on:click.outside="open = false"
    style="position: relative"
    data-hibira-online-users
>
    <style>
        [data-hibira-online-panel] { background: #fff; color: #111827; border: 1px solid rgba(17, 24, 39, 0.08) }
        [data-hibira-online-panel] [data-muted] { color: #6b7280 }
        [data-hibira-online-panel] a:hover { background: rgba(17, 24, 39, 0.04) }
        .dark [data-hibira-online-panel] { background: #18181b; color: #f4f4f5; border-color: rgba(255, 255, 255, 0.1) }
        .dark [data-hibira-online-panel] [data-muted] { color: #a1a1aa }
        .dark [data-hibira-online-panel] a:hover { background: rgba(255, 255, 255, 0.05) }
    </style>

    <button
        type="button"
        x-on:click="open = ! open"
        x-bind:aria-expanded="open"
        x-tooltip="{ content: @js(__('hibira-filament::online.title')), theme: $store.theme }"
        aria-label="{{ __('hibira-filament::online.title') }}"
        style="display: inline-flex; align-items: center; gap: 0.375rem; height: 2.25rem; padding: 0 0.625rem; border-radius: 0.5rem; color: inherit; font-size: 0.875rem; font-weight: 500"
    >
        <span style="position: relative; display: inline-flex">
            <x-filament::icon icon="heroicon-o-users" style="width: 1.375rem; height: 1.375rem; opacity: 0.8" />
            <span style="position: absolute; bottom: -1px; inset-inline-end: -2px; width: 0.5rem; height: 0.5rem; border-radius: 9999px; background: #22c55e; box-shadow: 0 0 0 2px var(--hibira-online-ring, #fff)"></span>
        </span>
        <span x-text="$store.hibiraOnline?.members.length || 1"></span>
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition.opacity
        data-hibira-online-panel
        style="position: absolute; inset-inline-end: 0; top: 2.75rem; z-index: 40; width: 18rem; max-height: 24rem; overflow-y: auto; border-radius: 0.75rem; padding: 0.375rem; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.12)"
    >
        <p
            x-text="@js(__('hibira-filament::online.count', ['count' => '__COUNT__'])).replace('__COUNT__', $store.hibiraOnline?.members.length || 1)"
            data-muted
            style="padding: 0.5rem 0.625rem; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em"
        ></p>
        <template x-for="member in ($store.hibiraOnline?.others ?? [])" x-bind:key="member.id">
            <a
                x-bind:href="$store.hibiraOnline.page(member.id)?.url ?? null"
                style="display: flex; align-items: center; gap: 0.625rem; padding: 0.5rem 0.625rem; border-radius: 0.5rem; color: inherit; text-decoration: none"
            >
                <span style="position: relative; flex: none">
                    <img x-bind:src="member.avatar" x-bind:alt="member.name" style="width: 2rem; height: 2rem; border-radius: 9999px; object-fit: cover" />
                    <span
                        x-bind:style="'position: absolute; bottom: -1px; inset-inline-end: -1px; width: 0.625rem; height: 0.625rem; border-radius: 9999px; box-shadow: 0 0 0 2px var(--hibira-online-ring, #fff); background: ' + ($store.hibiraOnline.page(member.id)?.away ? '#f59e0b' : '#22c55e')"
                    ></span>
                </span>
                <span style="min-width: 0">
                    <span x-text="member.name" style="display: block; font-size: 0.875rem; font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap"></span>
                    <span
                        x-show="$store.hibiraOnline.page(member.id)"
                        x-text="($store.hibiraOnline.page(member.id)?.away ? @js(__('hibira-filament::online.away')) + ' · ' : '') + ($store.hibiraOnline.page(member.id)?.title ?? '')"
                        data-muted
                        style="display: block; font-size: 0.75rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap"
                    ></span>
                </span>
            </a>
        </template>
        <p
            x-show="! $store.hibiraOnline?.others.length"
            data-muted
            style="padding: 0.5rem 0.625rem 0.75rem; font-size: 0.875rem"
        >{{ __('hibira-filament::online.only_you') }}</p>
    </div>
</div>
