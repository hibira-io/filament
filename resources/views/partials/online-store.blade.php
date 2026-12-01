{{-- Starts the panel's online channel once per window and keeps
     $store.hibiraOnline up to date: members, and the page each is on. --}}
<style>
    :root { --hibira-online-ring: #fff }
    .dark { --hibira-online-ring: #18181b }
</style>
<script>
    (() => {
        const start = () => {
            if (window.hibiraOnlineStarted || ! window.Alpine) return
            window.hibiraOnlineStarted = true

            const store = Alpine.reactive({
                me: @js($me),
                members: [],
                pages: {},
                get others() {
                    return this.members.filter((m) => String(m.id) !== this.me)
                },
                has(id) {
                    return this.members.some((m) => String(m.id) === String(id))
                },
                page(id) {
                    return this.pages[String(id)] ?? null
                },
            })
            Alpine.store('hibiraOnline', store)

            let channel = null
            // Client events must be on for the app; without them, everyone
            // still shows as online, just without their page.
            // "Users - Acme" reads as "Users" in a list of the same panel.
            const title = () => {
                const parts = document.title.split(' - ')
                return parts.length > 1 ? parts.slice(0, -1).join(' - ') : document.title
            }
            const tell = () => channel?.whisper('hibira-page', {
                id: store.me,
                title: title(),
                url: window.location.pathname + window.location.search,
                away: document.hidden,
            })

            const join = () => {
                if (! window.Echo) return false
                channel = window.Echo.join(@js($channel))
                    .here((users) => {
                        store.members = users
                        tell()
                    })
                    .joining((user) => {
                        store.members = [...store.members.filter((m) => String(m.id) !== String(user.id)), user]
                        tell()
                    })
                    .leaving((user) => {
                        store.members = store.members.filter((m) => String(m.id) !== String(user.id))
                        delete store.pages[String(user.id)]
                    })
                    .listenForWhisper('hibira-page', (page, meta) => {
                        const id = String(meta?.user_id ?? page.id)
                        store.pages[id] = { title: page.title, url: page.url, away: !! page.away }
                    })
                return true
            }
            if (! join()) window.addEventListener('EchoLoaded', join, { once: true })

            document.addEventListener('visibilitychange', tell)
            document.addEventListener('livewire:navigated', () => setTimeout(tell, 50))
        }

        if (window.Alpine) start()
        else document.addEventListener('alpine:init', start, { once: true })
    })()
</script>
