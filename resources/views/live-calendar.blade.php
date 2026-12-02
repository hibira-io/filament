<div
    wire:ignore
    x-data="{
        me: @js($me),
        channel: @js($channel),
        models: @js($models),
        refreshMethod: @js($refresh),
        messages: @js($messages),
        room: null,
        roomName: null,
        // Events other people are dragging: event key => { user, until }.
        marks: {},
        boxes: {},
        held: new Set(),
        layer: null,
        frame: null,
        press: null,
        dragging: null,
        timers: {},
        init() {
            const root = this.$el.parentElement
            this.root = root

            // A room per calendar page, named from the path like the who's-here room.
            let hash = 5381
            for (const c of window.location.pathname) hash = ((hash << 5) + hash + c.charCodeAt(0)) >>> 0
            this.roomName = @js('hibira.'.$panel.'.page.c') + hash.toString(36)

            // Outside the calendar, so its redraws leave the hints alone.
            this.layer = document.createElement('div')
            this.layer.setAttribute('data-hibira-calendar-layer', '')
            this.layer.style.cssText = 'position: fixed; inset: 0; pointer-events: none; z-index: 30'
            document.body.appendChild(this.layer)

            // FullCalendar and Event Calendar drag with pointer events.
            this.onDown = (e) => {
                const el = this.eventOf(e.target)
                if (el && root.contains(el)) this.press = { key: this.keyOf(el), x: e.clientX, y: e.clientY }
            }
            this.onMove = (e) => {
                if (! this.press || this.dragging) return
                if (Math.abs(e.clientX - this.press.x) + Math.abs(e.clientY - this.press.y) > 6) this.start(this.press.key)
            }
            this.onUp = () => {
                this.press = null
                this.end()
            }
            document.addEventListener('pointerdown', this.onDown, true)
            document.addEventListener('pointermove', this.onMove, true)
            document.addEventListener('pointerup', this.onUp, true)
            document.addEventListener('pointercancel', this.onUp, true)

            // Tell the others what was moved once the calendar has saved it.
            if (window.Livewire?.hook) {
                this.unhook = window.Livewire.hook('commit', ({ component, commit, succeed }) => {
                    if (component.id !== this.$wire.$id) return
                    for (const call of commit.calls || []) {
                        const kind = /Drop/.test(call.method) ? 'moved' : /Resize/.test(call.method) ? 'resized' : null
                        if (! kind) continue
                        const title = this.titleOf(call.params)
                        succeed(() => this.whisper('calendar-changed', { user: this.me, kind, title }))
                    }
                })
            }

            const join = () => {
                if (! window.Echo) return false
                this.room = window.Echo.join(this.roomName)
                    .listenForWhisper('calendar-drag', ({ key, user }) => this.mark(key, user, 30000))
                    .listenForWhisper('calendar-drop', ({ key }) => this.unmark(key))
                    .listenForWhisper('calendar-changed', ({ user, kind, title }) => {
                        this.toast(this.messages[kind].replace('__NAME__', user.name).replace('__EVENT__', title || ''), user)
                        this.reload(150)
                    })
                    .leaving((user) => {
                        for (const [key, m] of Object.entries(this.marks)) {
                            if (String(m.user.id) === String(user.id)) this.unmark(key)
                        }
                    })
                // Events changed anywhere: an edit modal, another page, a queued job.
                window.Echo.private(this.channel).listen(@js('.'.\Hibira\Filament\LiveCalendar::EVENT), ({ models, by }) => {
                    if (by && String(by.id) === String(this.me.id)) return
                    if (this.models.length && ! (models || []).some((m) => this.models.includes(m))) return
                    this.reload(300)
                })
                return true
            }
            if (! join()) window.addEventListener('EchoLoaded', join, { once: true })
        },
        destroy() {
            document.removeEventListener('pointerdown', this.onDown, true)
            document.removeEventListener('pointermove', this.onMove, true)
            document.removeEventListener('pointerup', this.onUp, true)
            document.removeEventListener('pointercancel', this.onUp, true)
            if (typeof this.unhook === 'function') this.unhook()
            Object.values(this.timers).forEach(clearTimeout)
            clearInterval(this.timers.alive)
            cancelAnimationFrame(this.frame)
            this.held.forEach((key) => this.release(key))
            this.layer?.remove()
            if (window.Echo) {
                window.Echo.leave(this.roomName)
                window.Echo.leave(this.channel)
            }
        },
        eventOf(el) {
            return el instanceof Element ? el.closest('.fc-event, .ec-event, [data-hibira-calendar-event]') : null
        },
        // Calendars don't put event IDs in the page, so an event is known by what it shows.
        keyOf(el) {
            return el.dataset.hibiraCalendarEvent || (el.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 120)
        },
        find(key) {
            return [...this.root.querySelectorAll('.fc-event, .ec-event, [data-hibira-calendar-event]')]
                .filter((el) => ! el.matches('.fc-event-mirror, .fc-event-dragging, .ec-preview') && this.keyOf(el) === key)
        },
        titleOf(params) {
            for (const p of params || []) {
                if (p && typeof p === 'object') {
                    if (typeof p.title === 'string') return p.title
                    if (typeof p.event?.title === 'string') return p.event.title
                }
            }
            return ''
        },
        whisper(event, data) {
            try {
                this.room?.whisper(event, data)
            } catch (e) {}
        },
        start(key) {
            if (! key) return
            this.dragging = key
            this.whisper('calendar-drag', { key, user: this.me })
            clearInterval(this.timers.alive)
            this.timers.alive = setInterval(() => this.whisper('calendar-drag', { key, user: this.me }), 10000)
        },
        end() {
            if (! this.dragging) return
            const key = this.dragging
            this.dragging = null
            clearInterval(this.timers.alive)
            this.whisper('calendar-drop', { key })
            if (this.pending) this.reload(0)
        },
        reload(delay) {
            // Never redraw the calendar under someone's drag.
            if (this.dragging) {
                this.pending = true
                return
            }
            clearTimeout(this.timers.reload)
            this.timers.reload = setTimeout(() => {
                this.pending = false
                this.refreshMethod ? this.$wire.call(this.refreshMethod) : this.$wire.$refresh()
            }, delay)
        },
        toast(text, user) {
            if (! window.FilamentNotification) return
            new window.FilamentNotification().title(text).icon('heroicon-o-calendar-days').iconColor('info').duration(4000).send()
        },
        mark(key, user, ms) {
            if (String(user?.id) === String(this.me.id)) return
            this.marks[key] = { user, until: Date.now() + ms }
            this.paint()
        },
        unmark(key) {
            delete this.marks[key]
            this.paint()
        },
        release(key) {
            for (const el of this.find(key)) {
                el.style.pointerEvents = ''
                el.style.opacity = ''
                el.removeAttribute('data-hibira-calendar-held')
            }
            this.held.delete(key)
        },
        color(user) {
            const colors = ['#e11d48', '#d97706', '#059669', '#0284c7', '#7c3aed', '#db2777']
            let h = 0
            for (const c of String(user.id)) h = (h * 31 + c.charCodeAt(0)) >>> 0
            return colors[h % colors.length]
        },
        box(id, mark) {
            let box = this.boxes[id]
            if (! box) {
                box = document.createElement('div')
                box.setAttribute('data-hibira-calendar-mark', '')
                box.style.cssText = 'position: fixed; border-radius: 0.375rem'
                const tag = document.createElement('div')
                tag.style.cssText = 'position: absolute; top: -1.1rem; inset-inline-start: 0; width: max-content; display: flex; align-items: center; gap: 0.25rem; padding: 0.0625rem 0.4rem 0.0625rem 0.0625rem; border-radius: 9999px; color: #fff; font-size: 0.7rem; line-height: 1rem; font-weight: 600; white-space: nowrap; box-shadow: 0 1px 3px rgb(0 0 0 / 0.25)'
                const img = document.createElement('img')
                img.style.cssText = 'width: 1rem; height: 1rem; border-radius: 9999px; object-fit: cover; background: #fff'
                img.alt = ''
                const text = document.createElement('span')
                tag.append(img, text)
                box.append(tag)
                this.layer.appendChild(box)
                this.boxes[id] = box
            }
            const color = this.color(mark.user)
            const [tag] = box.children
            const [img, text] = tag.children
            box.style.boxShadow = `0 0 0 2px ${color}, 0 6px 16px -4px ${color}`
            tag.style.background = color
            if (img.getAttribute('src') !== mark.user.avatar) img.src = mark.user.avatar
            text.textContent = this.messages.moving.replace('__NAME__', mark.user.name)
            return box
        },
        paint() {
            if (! this.frame) this.frame = requestAnimationFrame(() => this.draw())
        },
        draw() {
            this.frame = null
            const now = Date.now()
            for (const [key, m] of Object.entries(this.marks)) {
                if (m.until < now) delete this.marks[key]
            }
            for (const key of [...this.held]) {
                if (! this.marks[key]) this.release(key)
            }
            const seen = new Set()
            for (const [key, m] of Object.entries(this.marks)) {
                this.find(key).forEach((el, i) => {
                    if (! el.offsetParent) return
                    const id = key + '#' + i
                    seen.add(id)
                    const r = el.getBoundingClientRect()
                    Object.assign(this.box(id, m).style, { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px' })
                    // Someone else has this event: it can't be picked up here.
                    el.style.pointerEvents = 'none'
                    el.style.opacity = '0.6'
                    el.setAttribute('data-hibira-calendar-held', '')
                    this.held.add(key)
                })
            }
            for (const [id, box] of Object.entries(this.boxes)) {
                if (! seen.has(id)) {
                    box.remove()
                    delete this.boxes[id]
                }
            }
            // Follows scrolling and calendar redraws while anything is marked.
            if (Object.keys(this.marks).length) this.paint()
        },
    }"
    data-hibira-live-calendar
    hidden
></div>
