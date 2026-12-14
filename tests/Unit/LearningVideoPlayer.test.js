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
