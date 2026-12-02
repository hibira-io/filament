<div
    x-data="{
        channel: @js($channel),
        failed: @js($failed ?? null),
        timer: null,
        init() {
            const listen = () => {
                if (! window.Echo) return false
                const channel = window.Echo.private(this.channel).listen('.hibira-table-changed', () => {
                    // One refresh for a burst of changes.
                    clearTimeout(this.timer)
                    this.timer = setTimeout(() => this.$wire.$refresh(), 300)
                })
                // Job tables also say when a job fails.
                if (this.failed) {
                    channel.listen(@js('.'.\Hibira\Filament\LiveJobs::FAILED_EVENT), ({ job, exception }) => {
                        if (! window.FilamentNotification) return
                        new window.FilamentNotification()
                            .title(this.failed.title.replace('__JOB__', job))
                            .body(exception ? this.failed.body.replace('__EXCEPTION__', exception) : null)
                            .danger()
                            .duration(8000)
                            .send()
                    })
                }
                return true
            }
            if (! listen()) window.addEventListener('EchoLoaded', listen, { once: true })
        },
        destroy() {
            clearTimeout(this.timer)
            if (window.Echo) window.Echo.leave(this.channel)
        },
    }"
    data-hibira-live-table
    hidden
></div>
