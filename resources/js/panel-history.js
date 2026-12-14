// Livewire snapshots the outgoing body after this event, including on Back/Forward.
// Keep UI state with that visit so opening the same URL again starts fresh.
document.addEventListener('livewire:navigating', () => {
    const dialogs = Array.from(document.querySelectorAll('.fi-modal-open[role="dialog"][data-fi-modal-id]'))
    document.body.dataset.panelHistory = JSON.stringify({
        left: window.scrollX,
        top: window.scrollY,
        dialogs: dialogs.map(dialog => ({
            id: dialog.id,
            top: dialog.querySelector('.fi-modal-window').scrollTop,
            containerTop: dialog.querySelector('.fi-modal-window-ctn').scrollTop,
        })),
    })
})

// Alpine removes teleported content during cleanup. After Livewire has updated
// the snapshots, keep the paginated list in the template instead of its lazy placeholder.
window.addEventListener('alpine:navigating', () => {
    const list = document.querySelector('#admin-alerts-modal.fi-modal-open [wire\\:id]')
    if (!list) {
        return
    }

    for (const template of document.querySelectorAll('template[x-teleport]')) {
        const placeholder = template.content.querySelector('#admin-alerts-modal [wire\\:id]')
        if (placeholder) {
            placeholder.replaceWith(list.cloneNode(true))
            break
        }
    }
})

function restoreDialog({ id, top, containerTop }) {
    const dialog = document.getElementById(id)
    if (!dialog) {
        return
    }

    // x-show keeps the window hidden until Alpine starts its enter transition.
    if (top || containerTop) {
        const modalWindow = dialog.querySelector('.fi-modal-window')
        const observer = new ResizeObserver(() => {
            if (!modalWindow.clientHeight && dialog.isConnected) {
                return
            }

            observer.disconnect()
            modalWindow.scrollTop = top
            dialog.querySelector('.fi-modal-window-ctn').scrollTop = containerTop
        })
        observer.observe(modalWindow)
    }

    // Restore Filament's existing action stack without mounting the action a second time.
    const actions = dialog.closest('[wire\\:partial="action-modals"]')
    if (actions) {
        const state = Alpine.$data(actions)
        state.syncActionModals(state.getActionNestingIndexFromModalId(id))
    } else {
        window.dispatchEvent(new CustomEvent('open-modal', { detail: { id } }))
    }
}

document.addEventListener('livewire:navigated', () => {
    const { panelHistory } = document.body.dataset
    if (!panelHistory) {
        return
    }

    delete document.body.dataset.panelHistory
    const { left, top, dialogs } = JSON.parse(panelHistory)

    dialogs.forEach(restoreDialog)

    const page = document.body
    Alpine.nextTick(() => {
        if (document.body === page) {
            window.scrollTo({ left, top, behavior: 'instant' })
        }
    })
})

// wire:navigate starts on mousedown or Enter. Let the native click perform a
// single history traversal, keeping the regular href for direct visits and new tabs.
function returnToPreviousPage(event) {
    if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey ||
        (event.type === 'keydown' ? event.key !== 'Enter' : event.button !== 0)) {
        return
    }

    const link = event.target.closest('a[data-panel-back]')
    if (!link || link.origin !== window.location.origin || !window.navigation?.currentEntry) {
        return
    }

    const previous = window.navigation.entries()[window.navigation.currentEntry.index - 1]
    if (!previous?.sameDocument || !previous.url || new URL(previous.url).pathname !== link.pathname) {
        return
    }

    event.stopPropagation()
    if (event.type === 'click') {
        event.preventDefault()
        history.back()
    }
}

for (const type of ['mousedown', 'keydown', 'click']) {
    document.addEventListener(type, returnToPreviousPage, true)
}
