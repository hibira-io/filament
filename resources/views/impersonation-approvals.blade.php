<div
    x-data="{
        channel: @js($channel),
        messages: @js($messages),
        init() {
            const listen = () => {
                if (! window.Echo) return false
                // Hibira says on this channel when an impersonation request is answered.
                window.Echo.private(this.channel).listen(@js('.'.\Hibira\Filament\ImpersonationApprovals::APPROVAL_EVENT), (e) => {
                    if (e.agent !== 'Filament' || e.reason !== 'decided' || ! window.FilamentNotification) return
                    const name = e.answered_by || '?'
                    const n = new window.FilamentNotification()
                    if (e.status === 'approved') {
                        n.title(this.messages.approved.replace('__NAME__', name)).body(e.title).success()
                    } else {
                        n.title(this.messages.rejected.replace('__NAME__', name)).body(e.comment || e.title).danger()
                    }
                    n.persistent().send()
                })
                return true
            }
            if (! listen()) window.addEventListener('EchoLoaded', listen, { once: true })
        },
    }"
    data-hibira-impersonation-approvals
    hidden
></div>
