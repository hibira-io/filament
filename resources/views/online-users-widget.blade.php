<x-filament-widgets::widget data-hibira-online-widget>
    @include('hibira-filament::partials.online-store')

    <x-filament::section>
        <x-slot name="heading">
            <span style="display: inline-flex; align-items: center; gap: 0.5rem">
                <span style="width: 0.5rem; height: 0.5rem; border-radius: 9999px; background: #22c55e"></span>
                {{ __('hibira-filament::online.title') }}
                <span x-data x-text="'(' + ($store.hibiraOnline?.members.length || 1) + ')'" style="opacity: 0.6; font-weight: 400"></span>
            </span>
        </x-slot>

        <div x-data style="display: grid; grid-template-columns: repeat(auto-fill, minmax(14rem, 1fr)); gap: 0.75rem">
            <template x-for="member in ($store.hibiraOnline?.members ?? [])" x-bind:key="member.id">
                <a
                    x-bind:href="$store.hibiraOnline.page(member.id)?.url ?? null"
                    style="display: flex; align-items: center; gap: 0.75rem; min-width: 0; color: inherit; text-decoration: none"
                >
                    <span style="position: relative; flex: none">
                        <img x-bind:src="member.avatar" x-bind:alt="member.name" style="width: 2.5rem; height: 2.5rem; border-radius: 9999px; object-fit: cover" />
                        <span
                            x-bind:style="'position: absolute; bottom: 0; inset-inline-end: 0; width: 0.75rem; height: 0.75rem; border-radius: 9999px; box-shadow: 0 0 0 2px var(--hibira-online-ring, #fff); background: ' + ($store.hibiraOnline.page(member.id)?.away ? '#f59e0b' : '#22c55e')"
                        ></span>
                    </span>
                    <span style="min-width: 0">
                        <span
                            x-text="member.name + (String(member.id) === $store.hibiraOnline.me ? @js(' '.__('hibira-filament::online.you')) : '')"
                            style="display: block; font-size: 0.875rem; font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap"
                        ></span>
                        <span
                            x-text="String(member.id) === $store.hibiraOnline.me ? document.title.split(' - ').slice(0, -1).join(' - ') || document.title : (($store.hibiraOnline.page(member.id)?.away ? @js(__('hibira-filament::online.away')) + ' · ' : '') + ($store.hibiraOnline.page(member.id)?.title ?? ''))"
                            style="display: block; font-size: 0.75rem; opacity: 0.65; overflow: hidden; text-overflow: ellipsis; white-space: nowrap"
                        ></span>
                    </span>
                </a>
            </template>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
