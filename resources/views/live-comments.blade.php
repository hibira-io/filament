<div
    wire:ignore
    x-data="{
        me: @js($me),
        channel: @js($channel),
        event: @js($event),
        messages: @js($messages),
        room: null,
        // People typing here: user ID => { user, until }.
        typing: {},
        sent: 0,
        line: null,
        timers: {},
        frame: null,
        init() {
            const root = this.$el.parentElement
            this.root = root

            // Over the editor, outside the thread, so Livewire updates leave it alone.
            this.line = document.createElement('div')
            this.line.setAttribute('data-hibira-comments-typing', '')
            this.line.setAttribute('aria-live', 'polite')
            this.line.style.cssText = 'position: fixed; z-index: 40; pointer-events: none; display: none; align-items: center; gap: 0.375rem; font-size: 0.75rem; line-height: 1rem; color: rgb(107 114 128)'
            document.body.appendChild(this.line)

            this.onInput = (e) => {
                if (! (e.target instanceof Element) || ! e.target.closest('[contenteditable], textarea, input[type=text]')) return
                // At most one message every three seconds while typing.
                if (Date.now() - this.sent < 3000) return
                this.sent = Date.now()
                this.whisper('typing', { user: this.me })
            }
            root.addEventListener('input', this.onInput, true)

            const join = () => {
                if (! window.Echo) return false
                this.room = window.Echo.join(this.channel)
                    .listen(@js('.'.\Hibira\Filament\LiveComments::EVENT), ({ by }) => {
                        if (by) this.stopped(by.id)
                        if (by && String(by.id) === String(this.me.id)) return
                        this.reload()
                    })
                    .listenForWhisper('typing', ({ user }) => {
                        if (String(user?.id) === String(this.me.id)) return
                        this.typing[user.id] = { user, until: Date.now() + 6000 }
                        this.paint()
                    })
                    .listenForWhisper('stopped', ({ user }) => this.stopped(user?.id))
                    .leaving((user) => this.stopped(user.id))
                return true
            }
            if (! join()) window.addEventListener('EchoLoaded', join, { once: true })

            // A sent comment ends the typing for everyone else at once.
            if (window.Livewire?.hook) {
                this.unhook = window.Livewire.hook('commit', ({ component, commit, succeed }) => {
                    if (component.id !== this.$wire.$id) return
                    if ((commit.calls || []).some((c) => ['save', 'create', 'clear'].includes(c.method))) {
                        succeed(() => {
                            this.sent = 0
                            this.whisper('stopped', { user: this.me })
                        })
                    }
                })
            }
        },
        destroy() {
            this.root?.removeEventListener('input', this.onInput, true)
            if (typeof this.unhook === 'function') this.unhook()
            Object.values(this.timers).forEach(clearTimeout)
            cancelAnimationFrame(this.frame)
            this.line?.remove()
            if (window.Echo) window.Echo.leave(this.channel)
        },
        whisper(event, data) {
            try {
                this.room?.whisper(event, data)
            } catch (e) {}
        },
        stopped(id) {
            delete this.typing[id]
            this.paint()
        },
        reload() {
            // One refresh for a burst of comments.
            clearTimeout(this.timers.reload)
            this.timers.reload = setTimeout(() => {
                this.event ? window.Livewire.dispatch(this.event) : this.$wire.$refresh()
            }, 200)
        },
        text(people) {
            if (people.length === 1) return this.messages.typing.replace('__NAME__', people[0].name)
            if (people.length === 2) return this.messages.typing_two.replace('__NAME__', people[0].name).replace('__OTHER__', people[1].name)
            return this.messages.typing_many.replace('__COUNT__', people.length)
        },
        anchor() {
            const editor = this.root.querySelector('[contenteditable=true], textarea')
            return editor?.closest('.tip-tap-container, .fi-fo-field-wrp, .fi-fo-field, [role=form]') || editor || this.root
        },
        paint() {
            if (! this.frame) this.frame = requestAnimationFrame(() => this.draw())
        },
        draw() {
            this.frame = null
            const now = Date.now()
            for (const [id, t] of Object.entries(this.typing)) {
                if (t.until < now) delete this.typing[id]
            }
            const people = Object.values(this.typing).map((t) => t.user)
            const anchor = this.anchor()
            if (! people.length || ! anchor.offsetParent) {
                this.line.style.display = 'none'
                return
            }
            if (this.line.dataset.text !== this.text(people)) {
                this.line.dataset.text = this.text(people)
                this.line.replaceChildren()
                for (const user of people.slice(0, 3)) {
                    const img = document.createElement('img')
                    img.src = user.avatar
                    img.alt = ''
                    img.style.cssText = 'width: 1rem; height: 1rem; border-radius: 9999px; object-fit: cover; margin-inline-end: -0.25rem; box-shadow: 0 0 0 2px rgb(255 255 255)'
                    this.line.append(img)
                }
                const text = document.createElement('span')
                text.style.marginInlineStart = '0.375rem'
                text.textContent = this.line.dataset.text
                this.line.append(text)
            }
            const r = anchor.getBoundingClientRect()
            Object.assign(this.line.style, { display: 'flex', left: r.left + 'px', top: r.top - 22 + 'px', maxWidth: r.width + 'px' })
            // Follows scrolling while anyone is typing.
            this.paint()
        },
    }"
    data-hibira-live-comments
    hidden
></div>
