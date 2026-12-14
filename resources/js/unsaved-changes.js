import './panel-history.js'

const modalId = 'discard-unsaved-changes'
const forms = new Set()
let pendingAction = null

function hasChanges() {
    return Array.from(forms).some(check => check())
}

function warnBeforeUnload(event) {
    if (hasChanges()) {
        event.preventDefault()
        event.returnValue = true
    }
}

function register(check) {
    forms.add(check)
    window.addEventListener('beforeunload', warnBeforeUnload)

    return () => {
        forms.delete(check)
        if (forms.size === 0) {
            window.removeEventListener('beforeunload', warnBeforeUnload)
        }
    }
}

function ask(action) {
    if (!pendingAction) {
        pendingAction = action
        window.dispatchEvent(new CustomEvent('open-modal', { detail: { id: modalId } }))
    }
}

window.unsavedFormChanges = {
    register,
    ask,
    cancel() {
        pendingAction = null
    },
    discard() {
        const action = pendingAction
        pendingAction = null
        window.dispatchEvent(new CustomEvent('close-modal', { detail: { id: modalId } }))
        action?.()
    },
}

// Filament calls this initializer for each guarded page and updates savedDataHash after a save.
window.setUpSpaModeUnsavedDataChangesAlert = ({ $wire }) => {
    const unregister = register(() => {
        if ($wire.__instance.effects.redirect) {
            return false
        }

        const formData = JSON.stringify($wire.data).replace(/\\/g, '')
        return window.jsMd5(formData) !== $wire.savedDataHash
    })
    $wire.__instance.addCleanup(unregister)
}

let replayingLink = false
document.addEventListener('livewire:navigate', event => {
    if (event.defaultPrevented || event.detail.history || replayingLink || !hasChanges()) {
        return
    }

    event.preventDefault()
    ask(() => {
        replayingLink = true
        try {
            window.Livewire.navigate(event.detail.url.href)
        } finally {
            replayingLink = false
        }
    })
})

function historyPosition() {
    return window.navigation?.currentEntry?.index ?? history.state?.learnovaPosition
}

let formPosition = historyPosition() ?? 0
let afterHistoryRestore = null
let approvedPosition = null

// Filters and tabs may push or replace a history entry without navigating to a new page.
window.navigation?.addEventListener('currententrychange', event => {
    if (event.navigationType === 'push' || event.navigationType === 'replace') {
        formPosition = historyPosition()
    }
})

document.addEventListener('livewire:navigated', () => {
    pendingAction = null
    formPosition = historyPosition() ?? formPosition + 1
    if (!window.navigation?.currentEntry) {
        history.replaceState({ ...history.state, learnovaPosition: formPosition }, '')
    }
})

// Back/Forward changes the URL before Livewire sees popstate. Restore the form's
// entry before asking, then replay the original traversal only after confirmation.
window.addEventListener('popstate', event => {
    const destination = historyPosition()
    if (afterHistoryRestore && destination === formPosition) {
        event.stopImmediatePropagation()
        const restored = afterHistoryRestore
        afterHistoryRestore = null
        restored()
        return
    }

    if (approvedPosition !== null && destination === approvedPosition) {
        approvedPosition = null
        return
    }

    if (!event.state?.alpine?.snapshotIdx || destination == null || destination === formPosition || !hasChanges()) {
        return
    }

    event.stopImmediatePropagation()
    const distance = destination - formPosition
    afterHistoryRestore = () => ask(() => {
        approvedPosition = destination
        history.go(distance)
    })
    history.go(-distance)
}, true)
