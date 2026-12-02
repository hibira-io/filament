<div
    wire:ignore
    x-data="{
        me: @js($me),
        refresh: @js($refresh),
        tableChannel: @js($tableChannel),
        messages: @js($messages),
        channel: null,
        room: null,
        // Cards other people hold or just moved: card ID => { user, kind, until }.
        marks: {},
        dragging: null,
        saving: null,
        pending: false,
        timers: {},
        boxes: {},
        held: new Set(),
        layer: null,
        frame: null,
        init() {
            // A room per board page, named from the path like the who's-here room.
            let hash = 5381
            for (const c of window.location.pathname) hash = ((hash << 5) + hash + c.charCodeAt(0)) >>> 0
            this.channel = @js('hibira.'.$panel.'.page.k') + hash.toString(36)

            // Outside the board, so Livewire updates leave the hints alone.
            this.layer = document.createElement('div')
            this.layer.setAttribute('data-hibira-kanban-layer', '')
            this.layer.style.cssText = 'position: fixed; inset: 0; pointer-events: none; z-index: 30'
            document.body.appendChild(this.layer)

            this.onDragStart = (e) => {
                const card = this.cardOf(e.target)
                if (card) this.start(card)
            }
            this.onDragEnd = () => this.end()
            document.addEventListener('dragstart', this.onDragStart, true)
            document.addEventListener('dragend', this.onDragEnd, true)
            document.addEventListener('drop', this.onDragEnd, true)

            // SortableJS drags without native drag events on touch screens.
            this.observer = new MutationObserver((records) => {
                for (const r of records) {
                    const el = r.target
                    if (! (el instanceof Element) || el.closest('[data-hibira-kanban-layer]')) continue
                    const chosen = el.classList.contains('sortable-chosen')
                    const was = (r.oldValue || '').split(' ').includes('sortable-chosen')
                    if (chosen && ! was) {
                        const card = this.cardOf(el)
                        if (card) this.start(card)
                    } else if (! chosen && was) {
                        this.end()
                    }
                }
            })
            this.observer.observe(document.body, { attributes: true, attributeFilter: ['class'], attributeOldValue: true, subtree: true })

            // A drop is saved by the board's next Livewire request.
            if (window.Livewire?.hook) {
                this.unhook = window.Livewire.hook('commit', ({ succeed }) => {
                    succeed(() => {
                        if (this.saving) setTimeout(() => this.finish(true))
                    })
                })
            }

            const join = () => {
                if (! window.Echo) return false
                this.room = window.Echo.join(this.channel)
                    .listenForWhisper('kanban-drag', ({ card, user }) => this.mark(card, user, 'moving', 30000))
                    .listenForWhisper('kanban-drop', ({ card, user, moved }) => {
                        this.unmark(card, 'moving')
                        if (moved) {
                            this.mark(card, user, 'moved', 4000)
                            this.reload(150)
                        }
                    })
                    .leaving((user) => {
                        for (const [card, m] of Object.entries(this.marks)) {
                            if (m.kind === 'moving' && String(m.user.id) === String(user.id)) this.unmark(card, 'moving')
                        }
                    })
                // Cards changed somewhere else, such as an edit page.
                if (this.tableChannel) {
                    window.Echo.private(this.tableChannel).listen('.hibira-table-changed', () => this.reload(300))
                }
                return true
            }
            if (! join()) window.addEventListener('EchoLoaded', join, { once: true })
        },
        destroy() {
            document.removeEventListener('dragstart', this.onDragStart, true)
            document.removeEventListener('dragend', this.onDragEnd, true)
            document.removeEventListener('drop', this.onDragEnd, true)
            this.observer?.disconnect()
            if (typeof this.unhook === 'function') this.unhook()
            Object.values(this.timers).forEach(clearTimeout)
            clearInterval(this.timers.alive)
            cancelAnimationFrame(this.frame)
            this.held.forEach((card) => this.release(card))
            this.layer?.remove()
            if (window.Echo) {
                window.Echo.leave(this.channel)
                if (this.tableChannel) window.Echo.leave(this.tableChannel)
            }
        },
        cardOf(el) {
            if (! (el instanceof Element)) return null
            return el.closest('[data-hibira-kanban-card], [data-card-id], [data-kanban-record]')
                || el.closest('[data-status-id] > [id]')
        },
        idOf(card) {
            const d = card.dataset
            return d.hibiraKanbanCard ?? d.cardId ?? d.kanbanRecord ?? card.id ?? null
        },
        find(id) {
            const v = CSS.escape(id)
            const cards = document.querySelectorAll(`[data-hibira-kanban-card='${v}'], [data-card-id='${v}'], [data-kanban-record='${v}'], [data-status-id] > [id='${v}']`)
            // SortableJS clones the card it drags; the board's own card is the one to mark.
            return [...cards].find((c) => ! c.matches('.sortable-fallback, .sortable-drag')) || null
        },
        whisper(event, data) {
            try {
                this.room?.whisper(event, data)
            } catch (e) {}
        },
        start(card) {
            const id = this.idOf(card)
            if (! id || this.dragging === id) return
            this.dragging = id
            this.whisper('kanban-drag', { card: id, user: this.me })
            // Long drags stay marked for the others.
            clearInterval(this.timers.alive)
            this.timers.alive = setInterval(() => this.whisper('kanban-drag', { card: id, user: this.me }), 10000)
        },
        end() {
            if (! this.dragging) return
            this.saving = this.dragging
            this.dragging = null
            clearInterval(this.timers.alive)
            // No request after the drop: the card went back where it was.
            clearTimeout(this.timers.save)
            this.timers.save = setTimeout(() => this.finish(false), 1500)
        },
        finish(moved) {
            if (! this.saving) return
            const id = this.saving
            this.saving = null
            clearTimeout(this.timers.save)
            this.whisper('kanban-drop', { card: id, user: this.me, moved })
            if (this.pending) this.reload(0)
        },
        reload(delay) {
            if (! this.refresh) return
            // Never redraw the board under someone's drag.
            if (this.dragging || this.saving) {
                this.pending = true
                return
            }
            clearTimeout(this.timers.reload)
            this.timers.reload = setTimeout(() => {
                this.pending = false
                this.$wire.$refresh()
            }, delay)
        },
        mark(card, user, kind, ms) {
            if (String(user?.id) === String(this.me.id)) return
            this.marks[card] = { user, kind, until: Date.now() + ms }
            this.paint()
        },
        unmark(card, kind) {
            if (this.marks[card]?.kind === kind) delete this.marks[card]
            this.paint()
        },
        release(id) {
            const card = this.find(id)
            if (card) {
                card.style.pointerEvents = ''
                card.style.opacity = ''
                card.removeAttribute('data-hibira-kanban-held')
            }
            this.held.delete(id)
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
                box.setAttribute('data-hibira-kanban-mark', id)
                box.style.cssText = 'position: fixed; border-radius: 0.625rem; transition: opacity 0.4s'
                const tag = document.createElement('div')
                tag.style.cssText = 'position: absolute; top: -0.8rem; inset-inline-end: 0.5rem; display: flex; align-items: center; gap: 0.3rem; max-width: calc(100% - 1rem); padding: 0.125rem 0.5rem 0.125rem 0.125rem; border-radius: 9999px; color: #fff; font-size: 0.75rem; line-height: 1.25rem; font-weight: 600; white-space: nowrap; box-shadow: 0 1px 3px rgb(0 0 0 / 0.25)'
                const img = document.createElement('img')
                img.style.cssText = 'width: 1.25rem; height: 1.25rem; border-radius: 9999px; object-fit: cover; background: #fff'
                img.alt = ''
                const text = document.createElement('span')
                text.style.cssText = 'overflow: hidden; text-overflow: ellipsis'
                tag.append(img, text)
                box.append(tag)
                this.layer.appendChild(box)
                this.boxes[id] = box
            }
            const color = this.color(mark.user)
            const [tag] = box.children
            const [img, text] = tag.children
            box.style.boxShadow = `0 0 0 2px ${color}` + (mark.kind === 'moving' ? `, 0 6px 16px -4px ${color}` : '')
            tag.style.background = color
            if (img.getAttribute('src') !== mark.user.avatar) img.src = mark.user.avatar
            text.textContent = this.messages[mark.kind].replace('__NAME__', mark.user.name)
            return box
        },
        paint() {
            if (! this.frame) this.frame = requestAnimationFrame(() => this.draw())
        },
        draw() {
            this.frame = null
            const now = Date.now()
            for (const [id, m] of Object.entries(this.marks)) {
                if (m.until < now) delete this.marks[id]
            }
            for (const id of [...this.held]) {
                if (this.marks[id]?.kind !== 'moving') this.release(id)
            }
            for (const [id, box] of Object.entries(this.boxes)) {
                if (! this.marks[id]) {
                    box.remove()
                    delete this.boxes[id]
                }
            }
            for (const [id, m] of Object.entries(this.marks)) {
                const card = this.find(id)
                const box = this.box(id, m)
                if (! card || ! card.offsetParent) {
                    box.style.display = 'none'
                    continue
                }
                const r = card.getBoundingClientRect()
                Object.assign(box.style, { display: '', left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px' })
                box.style.opacity = m.kind === 'moved' && m.until - now < 600 ? '0' : '1'
                if (m.kind === 'moving') {
                    // Someone else has this card: it can't be picked up here.
                    card.style.pointerEvents = 'none'
                    card.style.opacity = '0.6'
                    card.setAttribute('data-hibira-kanban-held', '')
                    this.held.add(id)
                }
            }
            // Follows scrolling and Livewire updates while anything is marked.
            if (Object.keys(this.marks).length) this.paint()
        },
    }"
    data-hibira-live-kanban
    hidden
></div>
