import assert from 'node:assert/strict'
import { test } from 'node:test'
import { LearnovaVideoPlayer } from '../../resources/js/video-player.js'

function playerFixture({ paused = true, readyState = 0, initialPosition = 0 } = {}) {
    globalThis.document = new EventTarget()
    document.querySelector = () => null
    globalThis.window = new EventTarget()
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: { onLine: true } })

    const timers = new Map()
    let nextTimer = 0
    window.setTimeout = (callback, delay) => {
        timers.set(++nextTimer, { callback, delay })
        return nextTimer
    }
    window.clearTimeout = id => timers.delete(id)
    window.setInterval = window.setTimeout
    window.clearInterval = window.clearTimeout

    const video = Object.assign(new EventTarget(), {
        currentTime: 0, duration: 600, paused, ended: false, readyState, playbackRate: 1.5,
        playCalls: 0,
        play() {
            this.playCalls++
            this.paused = false
            return Promise.resolve()
        },
        pause() { this.paused = true },
        load() {
            this.paused = true
            this.currentTime = 0
            queueMicrotask(() => this.dispatchEvent(new Event('loadedmetadata')))
        },
    })
    const root = Object.assign(new EventTarget(), {
        dataset: {
            revisionId: '7', initialPosition: String(initialPosition),
            progressUrl: '/progress', mediaUrl: '/media-url',
            expiresAt: new Date(Date.now() + 900_000).toISOString(),
        },
        querySelector: selector => selector === '[data-vp-video]' ? video : null,
    })
    const requests = []
    globalThis.fetch = async (url, options) => {
        requests.push({ url, ...options })
        return {
            ok: true,
            json: async () => ({ url: '/renewed-video', expires_at: new Date(Date.now() + 900_000).toISOString() }),
        }
    }

    return { video, requests, timers, player: new LearnovaVideoPlayer(root) }
}

const settle = () => new Promise(resolve => setImmediate(resolve))

for (const paused of [false, true]) {
    test(`proactive URL renewal keeps a ${paused ? 'paused' : 'playing'} video at its position and speed`, async () => {
        const { player, video, timers } = playerFixture({ paused })
        video.currentTime = 125

        timers.values().next().value.callback()
        await settle()

        assert.equal(video.src, '/renewed-video')
        assert.equal(video.currentTime, 125)
        assert.equal(video.playbackRate, 1.5)
        assert.equal(video.paused, paused)
        assert.equal(video.playCalls, paused ? 0 : 1)
        assert.equal(player.isRefreshingUrl, false)
    })
}

for (const failure of ['network', 'server']) {
    test(`a failed ${failure} keepalive remains unsaved and retries the same position`, async () => {
        const { player, video, requests } = playerFixture()
        video.currentTime = 42
        const successfulFetch = globalThis.fetch
        globalThis.fetch = async () => {
            if (failure === 'network') throw new Error('offline')
            return { ok: false, status: 503 }
        }

        await player.flushProgressKeepalive()
        assert.equal(player.lastSavedPosition, 0)
        assert.equal(player.pendingPosition, 42)

        globalThis.fetch = successfulFetch
        await player.flushProgressKeepalive()

        assert.equal(requests.length, 1)
        assert.equal(requests[0].keepalive, true)
        assert.deepEqual(JSON.parse(requests[0].body), { revision_id: 7, position_seconds: 42 })
        assert.equal(player.lastSavedPosition, 42)
        assert.equal(player.pendingPosition, null)
    })
}

for (const failure of ['error', 'timeout']) {
    test(`a renewed video metadata ${failure} releases the refresh lock so retry succeeds`, async () => {
        const { player, video, timers } = playerFixture()
        const successfulLoad = video.load
        video.load = () => {
            if (failure === 'error') queueMicrotask(() => video.dispatchEvent(new Event('error')))
        }

        const refresh = player.refreshMediaUrl(true)
        await settle()
        if (failure === 'timeout') {
            Array.from(timers.values()).find(timer => timer.delay === 15_000).callback()
        }
        assert.equal(await refresh, false)
        assert.equal(player.isRefreshingUrl, false)

        video.load = successfulLoad
        assert.equal(await player.refreshMediaUrl(true), true)
        assert.equal(video.src, '/renewed-video')
        assert.equal(player.isRefreshingUrl, false)
    })
}

test('metadata already loaded before initialization still resumes the saved position', () => {
    const { video } = playerFixture({ readyState: 1, initialPosition: 45 })

    assert.equal(video.currentTime, 45)
})

test('renewal preserves an intentional seek to zero instead of restoring an older saved position', async () => {
    const { player, video } = playerFixture({ readyState: 1, initialPosition: 45 })
    video.currentTime = 0

    await player.refreshMediaUrl(true)

    assert.equal(video.currentTime, 0)
})

function classListMock(initial = []) {
    const set = new Set(initial)
    return {
        add: (...names) => names.forEach(n => set.add(n)),
        remove: (...names) => names.forEach(n => set.delete(n)),
        toggle: (name, force) => {
            if (force === undefined) {
                set.has(name) ? set.delete(name) : set.add(name)
            } else if (force) {
                set.add(name)
            } else {
                set.delete(name)
            }
        },
        contains: name => set.has(name),
    }
}

function completionFixture({ initialPosition = 0, duration = 600, isCompleted = false, readyState = 0 } = {}) {
    const result = playerFixture({ initialPosition, readyState })
    result.video.duration = duration
    result.player.isCompleted = isCompleted
    result.player.autoCompleteTriggered = isCompleted
    result.player.root.dataset.isCompleted = isCompleted ? 'true' : 'false'

    const button = { disabled: true, className: '', innerHTML: '', removeAttribute() {} }
    const revisionInput = { value: '7' }
    const watchedInput = { value: String(initialPosition) }
    const durationInput = { value: '' }
    const endedInput = { value: '0' }
    const requirementEl = { textContent: '', classList: classListMock() }
    const feedbackEl = { textContent: '', classList: classListMock(['hidden']) }
    const progressTextEl = { textContent: '' }
    const progressPercentEl = { textContent: '' }
    const progressBarEl = { style: { width: '0%' }, attrs: {}, setAttribute(k, v) { this.attrs[k] = v } }

    const form = {
        action: '/learn/course-1/lessons/10/complete',
        dataset: {
            requiresVideoWatch: isCompleted ? 'false' : 'true',
            watchThreshold: '0.9',
            isCompleted: isCompleted ? 'true' : 'false',
        },
        querySelector(selector) {
            if (selector === '[data-complete-button]' || selector === 'button[type="submit"]') return button
            if (selector === 'input[name="revision_id"]') return revisionInput
            if (selector === '[data-complete-watched-seconds]') return watchedInput
            if (selector === '[data-complete-duration-seconds]') return durationInput
            if (selector === '[data-complete-video-ended]') return endedInput
            return null
        },
    }

    document.querySelector = (selector) => {
        if (selector === '[data-learnova-complete-form]') return form
        if (selector === '[data-complete-requirement]') return requirementEl
        if (selector === '[data-complete-feedback]') return feedbackEl
        return null
    }
    document.querySelectorAll = (selector) => {
        if (selector === '[data-course-progress-text]') return [progressTextEl]
        if (selector === '[data-course-progress-percent]') return [progressPercentEl]
        if (selector === '[data-course-progress-bar]') return [progressBarEl]
        if (selector === '[data-learnova-video-player]') return [result.player.root]
        return []
    }

    globalThis.fetch = async (url, options) => {
        result.requests.push({ url, ...options })
        return {
            ok: true,
            status: 200,
            json: async () => ({
                lesson_id: 10,
                revision_id: 7,
                is_completed: true,
                completed_lessons: 1,
                total_lessons: 2,
                progress_percent: 50,
            }),
        }
    }

    return {
        ...result,
        form,
        button,
        watchedInput,
        durationInput,
        endedInput,
        requirementEl,
        feedbackEl,
        progressTextEl,
        progressPercentEl,
        progressBarEl,
    }
}

test('complete button stays locked below 90%, unlocks at 90%, and stays unlocked after rewinding', () => {
    const { video, form, button, watchedInput, durationInput, requirementEl } = completionFixture({ duration: 600 })

    video.currentTime = 539
    video.dispatchEvent(new Event('timeupdate'))

    assert.equal(button.disabled, true)
    assert.equal(form.dataset.watchUnlocked, 'false')
    assert.match(requirementEl.textContent, /89%/)

    video.currentTime = 540
    video.dispatchEvent(new Event('timeupdate'))

    assert.equal(button.disabled, false)
    assert.equal(form.dataset.watchUnlocked, 'true')
    assert.equal(watchedInput.value, '540')
    assert.equal(durationInput.value, '600')
    assert.match(requirementEl.textContent, /90%/)

    video.currentTime = 60
    video.dispatchEvent(new Event('seeked'))

    assert.equal(button.disabled, false)
    assert.equal(form.dataset.watchUnlocked, 'true')
    assert.equal(watchedInput.value, '540')
})

test('resuming from a saved position at or above 90% unlocks the complete button on metadata load', () => {
    const { video, form, button } = completionFixture({ initialPosition: 545, duration: 600 })

    video.dispatchEvent(new Event('loadedmetadata'))

    assert.equal(button.disabled, false)
    assert.equal(form.dataset.watchUnlocked, 'true')
})

test('video ended event automatically marks the lesson completed once and updates progress UI', async () => {
    const { video, requests, form, button, progressTextEl, progressPercentEl, progressBarEl, requirementEl } = completionFixture({ duration: 120 })

    video.currentTime = 120
    video.ended = true
    video.dispatchEvent(new Event('ended'))
    await settle()

    const completeCalls = requests.filter(r => r.url === form.action)
    assert.equal(completeCalls.length, 1)
    assert.deepEqual(JSON.parse(completeCalls[0].body), {
        revision_id: 7,
        watched_seconds: 120,
        duration_seconds: 120,
        video_ended: true,
    })
    assert.equal(form.dataset.isCompleted, 'true')
    assert.equal(button.disabled, true)
    assert.match(button.innerHTML, /Đã hoàn thành/)
    assert.equal(progressTextEl.textContent, '1 / 2 bài học đã hoàn thành')
    assert.equal(progressPercentEl.textContent, '50%')
    assert.equal(progressBarEl.style.width, '50%')
    assert.match(requirementEl.textContent, /tự động đánh dấu hoàn thành/)

    // A second ended event must not fire a duplicate completion request
    video.dispatchEvent(new Event('ended'))
    await settle()
    assert.equal(requests.filter(r => r.url === form.action).length, 1)
})

test('video ended event does not submit completion when the lesson is already completed', async () => {
    const { video, requests, form } = completionFixture({ duration: 120, isCompleted: true })

    video.currentTime = 120
    video.ended = true
    video.dispatchEvent(new Event('ended'))
    await settle()

    assert.equal(requests.filter(r => r.url === form.action).length, 0)
})

test('failed auto-complete on video ended releases the lock and leaves the manual button enabled for retry', async () => {
    const { player, video, form, button, feedbackEl } = completionFixture({ duration: 120 })
    globalThis.fetch = async () => ({ ok: false, status: 500, json: async () => ({}) })

    video.currentTime = 120
    video.ended = true
    video.dispatchEvent(new Event('ended'))
    await settle()

    assert.equal(player.isCompleted, false)
    assert.equal(player.autoCompleteTriggered, false)
    assert.equal(form.dataset.isCompleted, 'false')
    assert.equal(button.disabled, false)
    assert.equal(feedbackEl.classList.contains('hidden'), false)
})

