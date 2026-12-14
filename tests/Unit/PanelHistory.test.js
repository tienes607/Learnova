import assert from 'node:assert/strict'
import { test } from 'node:test'

globalThis.document = new EventTarget()
globalThis.window = new EventTarget()
globalThis.Alpine = { $data: element => element.state, nextTick: callback => callback() }

await import('../../resources/js/panel-history.js')

test('only a restored visit reopens its dialog and scrolls to the previous position', () => {
    const opened = []
    const positions = []
    const alerts = {
        id: 'admin-alerts-modal',
        closest: () => null,
        querySelector: () => ({ scrollTop: 0 }),
    }
    window.addEventListener('open-modal', event => opened.push(event.detail.id))
    window.scrollTo = ({ top }) => positions.push(top)
    window.scrollY = 420
    document.body = { dataset: {} }
    document.querySelectorAll = () => [alerts]
    document.getElementById = id => id === alerts.id ? alerts : null
    document.dispatchEvent(new Event('livewire:navigating'))
    const visit = structuredClone(document.body)

    document.body = { dataset: {} }
    document.dispatchEvent(new Event('livewire:navigated'))
    assert.deepEqual(opened, [])
    assert.deepEqual(positions, [])

    document.body = visit
    document.dispatchEvent(new Event('livewire:navigated'))
    document.dispatchEvent(new Event('livewire:navigated'))
    assert.deepEqual(opened, ['admin-alerts-modal'])
    assert.deepEqual(positions, [420])
})

test('returning to a quick view restores the existing Filament action, even at index zero', () => {
    const restored = []
    const actions = {
        state: {
            getActionNestingIndexFromModalId: id => id === 'fi-profile-action-0' ? 0 : null,
            syncActionModals: index => restored.push(index),
        },
    }
    const profile = {
        id: 'fi-profile-action-0',
        closest: () => actions,
        querySelector: () => ({ scrollTop: 0 }),
    }
    document.body = { dataset: {} }
    document.querySelectorAll = () => [profile]
    document.getElementById = id => id === profile.id ? profile : null
    window.scrollTo = () => {}

    document.dispatchEvent(new Event('livewire:navigating'))
    document.dispatchEvent(new Event('livewire:navigated'))

    assert.deepEqual(restored, [0])
})

test('back links use history once for the matching filtered page and otherwise leave the link alone', () => {
    const link = new URL('https://learnova.test/admin/students')
    window.location = new URL('https://learnova.test/admin/students/8/edit')
    document.closest = selector => selector === 'a[data-panel-back]' ? link : null
    let traversals = 0
    globalThis.history = { back: () => traversals++ }
    const previous = { sameDocument: true, url: link.href + '?search=Anh&page=2' }
    window.navigation = { currentEntry: { index: 1 }, entries: () => [previous] }
    const click = (options = {}) => document.dispatchEvent(Object.assign(
        new Event('click', { cancelable: true }), { button: 0, ...options },
    ))

    assert.equal(click(), false)
    assert.equal(click({ ctrlKey: true }), true)
    previous.sameDocument = false
    assert.equal(click(), true)
    previous.sameDocument = true
    previous.url = 'https://learnova.test/admin/courses'
    assert.equal(click(), true)
    window.navigation.currentEntry.index = 0
    assert.equal(click(), true)
    assert.equal(traversals, 1)
})
