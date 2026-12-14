const PLAYBACK_RATES = [0.5, 0.75, 1, 1.25, 1.5, 2];
const DEFAULT_VIDEO_COMPLETION_THRESHOLD = 0.9;
const THRESHOLD_EPSILON = 1e-6;

const COMPLETE_BUTTON_LOCKED_CLASS = 'btn min-h-[46px] w-full cursor-not-allowed rounded-xl border border-line bg-canvas px-5 text-sm font-semibold text-muted shadow-none disabled:border-line disabled:bg-canvas disabled:text-muted sm:w-auto';
const COMPLETE_BUTTON_ACTIVE_CLASS = 'btn btn-primary min-h-[46px] w-full rounded-xl border-0 bg-brand px-5 text-sm font-semibold text-white shadow-none hover:bg-brand-hover sm:w-auto';
const COMPLETE_BUTTON_DONE_CLASS = 'inline-flex min-h-[46px] w-full items-center justify-center gap-2 rounded-xl border border-success/30 bg-success-bg px-5 text-sm font-semibold text-success sm:w-auto';

function formatTime(totalSeconds) {
    if (!Number.isFinite(totalSeconds) || totalSeconds < 0) {
        return '00:00';
    }

    const seconds = Math.floor(totalSeconds);
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const remainder = seconds % 60;

    if (hours > 0) {
        return `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(remainder).padStart(2, '0')}`;
    }

    return `${String(minutes).padStart(2, '0')}:${String(remainder).padStart(2, '0')}`;
}

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
}

function showStaleRevisionBanner(message) {
    const banner = document.querySelector('[data-stale-revision-banner]');
    if (!banner) {
        return;
    }

    const messageEl = banner.querySelector('[data-stale-revision-message]');
    if (messageEl && message) {
        messageEl.textContent = message;
    }
    banner.classList.remove('hidden');
    banner.focus?.();
}

function isTypingTarget(target) {
    if (typeof HTMLElement === 'undefined' || !(target instanceof HTMLElement)) {
        return false;
    }

    const tag = target.tagName.toLowerCase();
    return tag === 'input' || tag === 'textarea' || tag === 'select' || target.isContentEditable;
}

function parseWatchThreshold(value) {
    const parsed = Number.parseFloat(value || '');
    if (!Number.isFinite(parsed) || parsed <= 0 || parsed > 1) {
        return DEFAULT_VIDEO_COMPLETION_THRESHOLD;
    }

    return parsed;
}

function setCompleteFeedback(message) {
    const feedback = document.querySelector('[data-complete-feedback]');
    if (!feedback) {
        return;
    }

    feedback.textContent = message || '';
    feedback.classList?.toggle('hidden', !message);
}

function setCompleteRequirement(message, tone = 'muted') {
    const requirement = document.querySelector('[data-complete-requirement]');
    if (!requirement) {
        return;
    }

    if (!message) {
        requirement.classList?.add('hidden');
        return;
    }

    requirement.textContent = message;
    requirement.classList?.remove('hidden');
    requirement.classList?.toggle('text-success', tone === 'success');
    requirement.classList?.toggle('text-muted', tone !== 'success');
}

function canFormBeEnabled(form) {
    if (!form || form.dataset?.isCompleted === 'true') {
        return false;
    }

    if (form.dataset?.requiresVideoWatch !== 'true') {
        return true;
    }

    return form.dataset?.watchUnlocked === 'true';
}

export async function submitLessonCompletion(form, options = {}) {
    if (!form || form.dataset?.completing === 'true' || form.dataset?.isCompleted === 'true') {
        return false;
    }

    const button = form.querySelector('[data-complete-button]') || form.querySelector('button[type="submit"]');
    const revisionInput = form.querySelector('input[name="revision_id"]');
    const revisionId = revisionInput ? Number.parseInt(revisionInput.value, 10) : 0;

    const watchedInput = form.querySelector('[data-complete-watched-seconds]');
    const durationInput = form.querySelector('[data-complete-duration-seconds]');
    const endedInput = form.querySelector('[data-complete-video-ended]');

    const watchedSeconds = options.watchedSeconds !== undefined
        ? Number(options.watchedSeconds)
        : Number.parseFloat(watchedInput?.value || '');
    const durationSeconds = options.durationSeconds !== undefined
        ? Number(options.durationSeconds)
        : Number.parseFloat(durationInput?.value || '');
    const videoEnded = options.videoEnded !== undefined
        ? Boolean(options.videoEnded)
        : endedInput?.value === '1';
    const threshold = parseWatchThreshold(form.dataset?.watchThreshold);
    const requiresVideoWatch = form.dataset?.requiresVideoWatch === 'true';

    if (requiresVideoWatch && !videoEnded) {
        const ratio = Number.isFinite(watchedSeconds) && Number.isFinite(durationSeconds) && durationSeconds > 0
            ? watchedSeconds / durationSeconds
            : 0;

        if (ratio < threshold - THRESHOLD_EPSILON) {
            const pctLabel = Math.round(threshold * 100);
            setCompleteFeedback(`Bạn cần xem ít nhất ${pctLabel}% video để hoàn thành bài học.`);
            return false;
        }
    }

    form.dataset.completing = 'true';
    setCompleteFeedback('');
    if (button) {
        button.disabled = true;
    }

    const payloadBody = {
        revision_id: revisionId,
    };

    if (Number.isFinite(watchedSeconds) && watchedSeconds >= 0) {
        payloadBody.watched_seconds = Number(watchedSeconds.toFixed(2));
    }
    if (Number.isFinite(durationSeconds) && durationSeconds > 0) {
        payloadBody.duration_seconds = Number(durationSeconds.toFixed(2));
    }
    if (videoEnded) {
        payloadBody.video_ended = true;
    }

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify(payloadBody),
        });

        if (response.status === 409) {
            const payload = await response.json().catch(() => ({}));
            showStaleRevisionBanner(payload.message);
            if (button) {
                button.disabled = !canFormBeEnabled(form);
            }
            return false;
        }

        if (!response.ok) {
            const payload = await response.json().catch(() => ({}));
            setCompleteFeedback(payload.message || 'Không thể đánh dấu hoàn thành lúc này. Vui lòng thử lại.');
            if (button) {
                button.disabled = !canFormBeEnabled(form);
            }
            return false;
        }

        const data = await response.json();

        form.dataset.isCompleted = 'true';
        form.dataset.requiresVideoWatch = 'false';
        form.dataset.watchUnlocked = 'true';

        document.querySelectorAll?.('[data-learnova-video-player]')?.forEach((playerRoot) => {
            if (playerRoot.dataset) {
                playerRoot.dataset.isCompleted = 'true';
            }
        });

        // Update button in place — ZERO page reload, ZERO video player reset!
        if (button) {
            button.className = COMPLETE_BUTTON_DONE_CLASS;
            button.innerHTML = '<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg><span>Đã hoàn thành</span>';
            button.disabled = true;
            button.removeAttribute?.('aria-describedby');
        }

        if (options.auto) {
            setCompleteRequirement('Đã tự động đánh dấu hoàn thành khi xem hết video.', 'success');
        } else {
            setCompleteRequirement('');
        }

        // Update course progress bars and text
        document.querySelectorAll?.('[data-course-progress-text]')?.forEach((el) => {
            el.textContent = `${data.completed_lessons} / ${data.total_lessons} bài học đã hoàn thành`;
        });
        document.querySelectorAll?.('[data-course-progress-percent]')?.forEach((el) => {
            el.textContent = `${data.progress_percent}%`;
        });
        document.querySelectorAll?.('[data-course-progress-bar]')?.forEach((el) => {
            if (el.style) {
                el.style.width = `${data.progress_percent}%`;
            }
            el.setAttribute?.('aria-valuenow', String(data.progress_percent));
        });

        // Update sidebar checkmarks and section completion counters
        document.querySelectorAll?.(`[data-syllabus-lesson-id="${data.lesson_id}"]`)?.forEach((item) => {
            const wasItemCompleted = item.dataset?.lessonCompleted === 'true';
            if (item.dataset) {
                item.dataset.lessonCompleted = 'true';
            }

            const iconSlot = item.querySelector?.('[data-syllabus-lesson-icon]');
            if (iconSlot) {
                iconSlot.className = 'mt-0.5 inline-flex size-5 shrink-0 items-center justify-center text-success';
                iconSlot.innerHTML = '<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg>';
            }

            if (!wasItemCompleted) {
                const sectionEl = item.closest?.('details');
                const sectionCounter = sectionEl?.querySelector?.('[data-section-completed-count]');
                if (sectionCounter) {
                    const currentCount = Number.parseInt(sectionCounter.textContent || '0', 10);
                    if (Number.isFinite(currentCount)) {
                        sectionCounter.textContent = String(currentCount + 1);
                    }
                }
            }
        });

        return true;
    } catch {
        setCompleteFeedback('Mất kết nối mạng. Vui lòng thử bấm hoàn thành lại.');
        if (button) {
            button.disabled = !canFormBeEnabled(form);
        }
        return false;
    } finally {
        form.dataset.completing = 'false';
    }
}

export class LearnovaVideoPlayer {
    constructor(root) {
        this.root = root;
        this.video = root.querySelector('[data-vp-video]');
        if (!this.video) {
            return;
        }

        this.controller = new AbortController();
        const { signal } = this.controller;

        this.revisionId = Number.parseInt(root.dataset.revisionId || '0', 10);
        this.initialPosition = Number.parseInt(root.dataset.initialPosition || '0', 10);
        this.heartbeatSeconds = Math.max(5, Number.parseInt(root.dataset.heartbeatSeconds || '15', 10));
        this.progressUrl = root.dataset.progressUrl || '';
        this.mediaUrlEndpoint = root.dataset.mediaUrl || '';
        this.expiresAtIso = root.dataset.expiresAt || '';
        this.watchThreshold = parseWatchThreshold(root.dataset.watchThreshold);
        this.isCompleted = root.dataset.isCompleted === 'true';

        this.lastSavedPosition = this.initialPosition;
        this.maxWatchedSeconds = Math.max(0, this.initialPosition);
        this.canManualComplete = this.isCompleted;
        this.autoCompleteTriggered = this.isCompleted;
        this.pendingPosition = null;
        this.resumeApplied = false;
        this.isRefreshingUrl = false;
        this.refreshRetries = 0;
        this.lastVolume = 1;
        this.heartbeatTimer = null;
        this.debounceTimer = null;
        this.proactiveRefreshTimer = null;

        this.els = {
            playBtn: root.querySelector('[data-vp-play]'),
            playIcon: root.querySelector('[data-vp-icon-play]'),
            pauseIcon: root.querySelector('[data-vp-icon-pause]'),
            centerPlay: root.querySelector('[data-vp-center-play]'),
            seekBar: root.querySelector('[data-vp-seek]'),
            bufferedBar: root.querySelector('[data-vp-buffered]'),
            playedBar: root.querySelector('[data-vp-played]'),
            currentTime: root.querySelector('[data-vp-current-time]'),
            duration: root.querySelector('[data-vp-duration]'),
            muteBtn: root.querySelector('[data-vp-mute]'),
            volumeHighIcon: root.querySelector('[data-vp-icon-vol-on]'),
            volumeMutedIcon: root.querySelector('[data-vp-icon-vol-off]'),
            volumeBar: root.querySelector('[data-vp-volume]'),
            speedSelect: root.querySelector('[data-vp-speed]'),
            fullscreenBtn: root.querySelector('[data-vp-fullscreen]'),
            loadingOverlay: root.querySelector('[data-vp-loading]'),
            errorOverlay: root.querySelector('[data-vp-error]'),
            errorMessage: root.querySelector('[data-vp-error-message]'),
            retryBtn: root.querySelector('[data-vp-retry]'),
            resumeBanner: root.querySelector('[data-vp-resume-banner]'),
            resumeTime: root.querySelector('[data-vp-resume-time]'),
            restartBtn: root.querySelector('[data-vp-restart]'),
            dismissResumeBtn: root.querySelector('[data-vp-dismiss-resume]'),
            syncStatus: root.querySelector('[data-vp-sync-status]'),
        };

        this.bindEvents(signal);
        if (this.video.readyState >= 1) {
            this.updateTimeUi();
            this.applyInitialResume();
            this.syncCompletionGate();
        }
        this.scheduleProactiveRefresh();
    }

    bindEvents(signal) {
        const v = this.video;

        this.els.playBtn?.addEventListener('click', () => this.togglePlay(), { signal });
        this.els.centerPlay?.addEventListener('click', () => this.togglePlay(), { signal });
        v.addEventListener('click', () => this.togglePlay(), { signal });

        this.els.seekBar?.addEventListener('input', (event) => {
            const target = event.currentTarget;
            if (!(target instanceof HTMLInputElement)) {
                return;
            }
            const ratio = Number.parseFloat(target.value) / 1000;
            if (Number.isFinite(v.duration) && v.duration > 0) {
                v.currentTime = Math.max(0, Math.min(v.duration, ratio * v.duration));
                this.updateTimeUi();
            }
        }, { signal });

        this.els.muteBtn?.addEventListener('click', () => this.toggleMute(), { signal });

        this.els.volumeBar?.addEventListener('input', (event) => {
            const target = event.currentTarget;
            if (!(target instanceof HTMLInputElement)) {
                return;
            }
            const vol = Math.max(0, Math.min(1, Number.parseFloat(target.value)));
            v.volume = vol;
            v.muted = vol === 0;
            if (vol > 0) {
                this.lastVolume = vol;
            }
            this.updateVolumeUi();
        }, { signal });

        this.els.speedSelect?.addEventListener('change', (event) => {
            const target = event.currentTarget;
            if (!(target instanceof HTMLSelectElement)) {
                return;
            }
            const rate = Number.parseFloat(target.value);
            if (PLAYBACK_RATES.includes(rate)) {
                v.playbackRate = rate;
            }
        }, { signal });

        this.els.fullscreenBtn?.addEventListener('click', () => this.toggleFullscreen(), { signal });

        this.els.retryBtn?.addEventListener('click', () => {
            this.refreshRetries = 0;
            this.refreshMediaUrl(true);
        }, { signal });

        this.els.restartBtn?.addEventListener('click', () => {
            v.currentTime = 0;
            this.hideResumeBanner();
            this.scheduleDebouncedSave(0);
            v.play().catch(() => {});
        }, { signal });

        this.els.dismissResumeBtn?.addEventListener('click', () => this.hideResumeBanner(), { signal });

        // Video lifecycle events
        v.addEventListener('loadstart', () => this.setLoading(true), { signal });
        v.addEventListener('waiting', () => this.setLoading(true), { signal });
        v.addEventListener('seeking', () => this.setLoading(true), { signal });

        v.addEventListener('loadedmetadata', () => {
            this.setLoading(false);
            this.updateTimeUi();
            this.applyInitialResume();
            this.syncCompletionGate();
        }, { signal });

        v.addEventListener('canplay', () => {
            this.setLoading(false);
            this.hideError();
            this.refreshRetries = 0;
        }, { signal });

        v.addEventListener('playing', () => {
            this.setLoading(false);
            this.hideError();
            this.updatePlayUi();
            this.startHeartbeat();
        }, { signal });

        v.addEventListener('pause', () => {
            this.updatePlayUi();
            this.stopHeartbeat();
            this.scheduleDebouncedSave(Math.floor(v.currentTime));
        }, { signal });

        v.addEventListener('ended', () => {
            this.updatePlayUi();
            this.stopHeartbeat();
            const duration = Number.isFinite(v.duration) && v.duration > 0 ? v.duration : v.currentTime;
            if (Number.isFinite(duration) && duration > 0) {
                this.maxWatchedSeconds = Math.max(this.maxWatchedSeconds, duration);
            }
            this.syncCompletionGate();
            this.scheduleDebouncedSave(Math.floor(v.currentTime));
            void this.triggerAutoComplete();
        }, { signal });

        v.addEventListener('seeked', () => {
            this.setLoading(false);
            this.updateTimeUi();
            this.scheduleDebouncedSave(Math.floor(v.currentTime));
        }, { signal });

        v.addEventListener('timeupdate', () => this.updateTimeUi(), { signal });
        v.addEventListener('progress', () => this.updateBufferedUi(), { signal });
        v.addEventListener('volumechange', () => this.updateVolumeUi(), { signal });

        v.addEventListener('error', () => {
            this.setLoading(false);
            this.stopHeartbeat();
            this.handleVideoError();
        }, { signal });

        // Keyboard shortcuts scoped to focused player container
        this.root.addEventListener('keydown', (event) => this.handleKeydown(event), { signal });

        // Keepalive flush on tab hide / page exit
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                this.flushProgressKeepalive();
            }
        }, { signal });

        window.addEventListener('pagehide', () => this.flushProgressKeepalive(), { signal });

        window.addEventListener('online', () => {
            if (this.pendingPosition !== null) {
                const pos = this.pendingPosition;
                this.pendingPosition = null;
                this.sendProgress(pos);
            }
        }, { signal });

        window.addEventListener('offline', () => {
            this.setSyncStatus('Đang ngoại tuyến — vị trí xem sẽ tự đồng bộ khi có mạng.');
        }, { signal });
    }

    applyInitialResume() {
        if (this.resumeApplied) {
            return;
        }
        this.resumeApplied = true;

        const duration = this.video.duration;
        if (this.initialPosition > 0 && Number.isFinite(duration) && duration > 10 && this.initialPosition < duration - 5) {
            try {
                this.video.currentTime = this.initialPosition;
                if (this.els.resumeBanner && this.els.resumeTime) {
                    this.els.resumeTime.textContent = formatTime(this.initialPosition);
                    this.els.resumeBanner.classList.remove('hidden');
                }
            } catch {
                // Ignore if browser blocks programmatic seek before metadata readiness.
            }
        }
    }

    hideResumeBanner() {
        this.els.resumeBanner?.classList.add('hidden');
    }

    togglePlay() {
        if (this.video.paused || this.video.ended) {
            this.video.play().catch(() => {
                // Autoplay / playback rejected; keep paused state cleanly.
            });
        } else {
            this.video.pause();
        }
    }

    toggleMute() {
        if (this.video.muted || this.video.volume === 0) {
            this.video.muted = false;
            this.video.volume = this.lastVolume > 0 ? this.lastVolume : 1;
        } else {
            this.lastVolume = this.video.volume;
            this.video.muted = true;
        }
        this.updateVolumeUi();
    }

    toggleFullscreen() {
        if (document.fullscreenElement) {
            document.exitFullscreen().catch(() => {});
            return;
        }

        if (this.root.requestFullscreen) {
            this.root.requestFullscreen().catch(() => {});
        } else if (typeof this.video.webkitEnterFullscreen === 'function') {
            this.video.webkitEnterFullscreen();
        }
    }

    handleKeydown(event) {
        if (isTypingTarget(event.target) && event.target !== this.els.seekBar && event.target !== this.els.volumeBar) {
            return;
        }

        const key = event.key.toLowerCase();
        const v = this.video;

        if (key === ' ' || key === 'k') {
            event.preventDefault();
            this.togglePlay();
        } else if (key === 'arrowleft') {
            event.preventDefault();
            v.currentTime = Math.max(0, v.currentTime - 5);
        } else if (key === 'arrowright') {
            event.preventDefault();
            v.currentTime = Math.min(v.duration || v.currentTime + 5, v.currentTime + 5);
        } else if (key === 'j') {
            event.preventDefault();
            v.currentTime = Math.max(0, v.currentTime - 10);
        } else if (key === 'l') {
            event.preventDefault();
            v.currentTime = Math.min(v.duration || v.currentTime + 10, v.currentTime + 10);
        } else if (key === 'arrowup') {
            event.preventDefault();
            v.muted = false;
            v.volume = Math.min(1, Number((v.volume + 0.1).toFixed(2)));
        } else if (key === 'arrowdown') {
            event.preventDefault();
            v.volume = Math.max(0, Number((v.volume - 0.1).toFixed(2)));
        } else if (key === 'm') {
            event.preventDefault();
            this.toggleMute();
        } else if (key === 'f') {
            event.preventDefault();
            this.toggleFullscreen();
        }
    }

    updatePlayUi() {
        const playing = !this.video.paused && !this.video.ended;
        this.els.playIcon?.classList.toggle('hidden', playing);
        this.els.pauseIcon?.classList.toggle('hidden', !playing);
        this.els.centerPlay?.classList.toggle('hidden', playing);
        this.els.playBtn?.setAttribute('aria-label', playing ? 'Tạm dừng video' : 'Phát video');
    }

    updateTimeUi() {
        const current = this.video.currentTime || 0;
        const duration = Number.isFinite(this.video.duration) ? this.video.duration : 0;

        if (this.els.currentTime) {
            this.els.currentTime.textContent = formatTime(current);
        }
        if (this.els.duration) {
            this.els.duration.textContent = formatTime(duration);
        }

        const pct = duration > 0 ? Math.max(0, Math.min(100, (current / duration) * 100)) : 0;
        if (this.els.playedBar) {
            this.els.playedBar.style.width = `${pct}%`;
        }
        if (this.els.seekBar && document.activeElement !== this.els.seekBar) {
            this.els.seekBar.value = String(Math.round(pct * 10));
            this.els.seekBar.setAttribute('aria-valuetext', `${formatTime(current)} trên ${formatTime(duration)}`);
        }

        this.syncCompletionGate();
    }

    getWatchProgress() {
        const duration = Number.isFinite(this.video.duration) && this.video.duration > 0 ? this.video.duration : 0;
        const current = Number.isFinite(this.video.currentTime) ? Math.max(0, this.video.currentTime) : 0;

        if (duration <= 0) {
            return {
                watchedSeconds: this.maxWatchedSeconds,
                duration: 0,
                ratio: 0,
                percent: 0,
                unlocked: this.isCompleted,
            };
        }

        this.maxWatchedSeconds = Math.min(duration, Math.max(this.maxWatchedSeconds, current));
        const ratio = Math.max(0, Math.min(1, this.maxWatchedSeconds / duration));
        const unlocked = this.isCompleted || ratio >= this.watchThreshold - THRESHOLD_EPSILON;
        const thresholdPercent = Math.round(this.watchThreshold * 100);
        const percent = unlocked
            ? Math.min(100, Math.round(ratio * 100))
            : Math.min(Math.max(0, thresholdPercent - 1), Math.floor(ratio * 100));

        return {
            watchedSeconds: this.maxWatchedSeconds,
            duration,
            ratio,
            percent,
            unlocked,
        };
    }

    syncCompletionGate() {
        const progress = this.getWatchProgress();
        const form = document.querySelector('[data-learnova-complete-form]');
        if (!form) {
            this.canManualComplete = progress.unlocked;
            return progress;
        }

        const watchedInput = form.querySelector?.('[data-complete-watched-seconds]');
        const durationInput = form.querySelector?.('[data-complete-duration-seconds]');

        if (watchedInput && Number.isFinite(progress.watchedSeconds)) {
            watchedInput.value = String(Number(progress.watchedSeconds.toFixed(2)));
        }
        if (durationInput && progress.duration > 0) {
            durationInput.value = String(Number(progress.duration.toFixed(2)));
        }

        if (this.isCompleted || this.root.dataset?.isCompleted === 'true' || form.dataset?.isCompleted === 'true') {
            this.isCompleted = true;
            this.canManualComplete = true;
            return progress;
        }

        if (form.dataset?.requiresVideoWatch !== 'true') {
            this.canManualComplete = true;
            return progress;
        }

        const button = form.querySelector?.('[data-complete-button]') || form.querySelector?.('button[type="submit"]');
        const thresholdPercent = Math.round(this.watchThreshold * 100);

        if (progress.unlocked) {
            this.canManualComplete = true;
            if (form.dataset) {
                form.dataset.watchUnlocked = 'true';
            }

            if (button && form.dataset?.completing !== 'true') {
                button.disabled = false;
                button.className = COMPLETE_BUTTON_ACTIVE_CLASS;
            }

            setCompleteRequirement(`Đã xem ${progress.percent}% video — bạn có thể đánh dấu hoàn thành bài học.`, 'success');
        } else {
            this.canManualComplete = false;
            if (form.dataset) {
                form.dataset.watchUnlocked = 'false';
            }

            if (button) {
                button.disabled = true;
                button.className = COMPLETE_BUTTON_LOCKED_CLASS;
            }

            setCompleteRequirement(`Xem tối thiểu ${thresholdPercent}% video để hoàn thành (${progress.percent}%)`, 'muted');
        }

        return progress;
    }

    async triggerAutoComplete() {
        if (this.isCompleted || this.root.dataset?.isCompleted === 'true' || this.autoCompleteTriggered) {
            return false;
        }

        const form = document.querySelector('[data-learnova-complete-form]');
        if (!form || form.dataset?.isCompleted === 'true') {
            this.isCompleted = true;
            return false;
        }

        const duration = Number.isFinite(this.video.duration) && this.video.duration > 0
            ? this.video.duration
            : Math.max(this.maxWatchedSeconds, this.video.currentTime || 0);
        const watchedSeconds = duration > 0 ? duration : this.maxWatchedSeconds;

        const endedInput = form.querySelector?.('[data-complete-video-ended]');
        if (endedInput) {
            endedInput.value = '1';
        }

        this.autoCompleteTriggered = true;
        const completed = await submitLessonCompletion(form, {
            watchedSeconds,
            durationSeconds: duration > 0 ? duration : undefined,
            videoEnded: true,
            auto: true,
        });

        if (completed) {
            this.isCompleted = true;
        } else {
            this.autoCompleteTriggered = false;
        }

        return completed;
    }

    updateBufferedUi() {
        const duration = this.video.duration;
        if (!Number.isFinite(duration) || duration <= 0 || !this.els.bufferedBar) {
            return;
        }

        const buffered = this.video.buffered;
        if (buffered.length > 0) {
            const end = buffered.end(buffered.length - 1);
            const pct = Math.max(0, Math.min(100, (end / duration) * 100));
            this.els.bufferedBar.style.width = `${pct}%`;
        }
    }

    updateVolumeUi() {
        const muted = this.video.muted || this.video.volume === 0;
        this.els.volumeHighIcon?.classList.toggle('hidden', muted);
        this.els.volumeMutedIcon?.classList.toggle('hidden', !muted);
        if (this.els.volumeBar) {
            this.els.volumeBar.value = muted ? '0' : String(this.video.volume);
        }
        this.els.muteBtn?.setAttribute('aria-label', muted ? 'Bật âm thanh' : 'Tắt âm thanh');
    }

    setLoading(loading) {
        this.els.loadingOverlay?.classList.toggle('hidden', !loading);
    }

    showError(message) {
        if (this.els.errorMessage) {
            this.els.errorMessage.textContent = message;
        }
        this.els.errorOverlay?.classList.remove('hidden');
    }

    hideError() {
        this.els.errorOverlay?.classList.add('hidden');
    }

    setSyncStatus(message) {
        if (!this.els.syncStatus) {
            return;
        }
        this.els.syncStatus.textContent = message;
        this.els.syncStatus.classList.toggle('hidden', !message);
    }

    startHeartbeat() {
        if (this.heartbeatTimer !== null) {
            return;
        }

        this.heartbeatTimer = window.setInterval(() => {
            if (!this.video.paused && !this.video.ended) {
                this.sendProgress(Math.floor(this.video.currentTime));
            }
        }, this.heartbeatSeconds * 1000);
    }

    stopHeartbeat() {
        if (this.heartbeatTimer !== null) {
            window.clearInterval(this.heartbeatTimer);
            this.heartbeatTimer = null;
        }
    }

    scheduleDebouncedSave(position) {
        if (this.debounceTimer !== null) {
            window.clearTimeout(this.debounceTimer);
        }

        this.debounceTimer = window.setTimeout(() => {
            this.debounceTimer = null;
            this.sendProgress(position);
        }, 1500);
    }

    async sendProgress(positionSeconds, keepalive = false) {
        if (!this.progressUrl || !Number.isFinite(positionSeconds) || positionSeconds < 0) {
            return;
        }

        const safePos = Math.floor(positionSeconds);
        if (safePos === this.lastSavedPosition) {
            return;
        }

        if (!navigator.onLine) {
            this.pendingPosition = safePos;
            this.setSyncStatus('Đang ngoại tuyến — vị trí xem sẽ tự đồng bộ khi có mạng.');
            return;
        }

        try {
            const response = await fetch(this.progressUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                keepalive,
                body: JSON.stringify({
                    revision_id: this.revisionId,
                    position_seconds: safePos,
                }),
            });

            if (response.ok) {
                this.lastSavedPosition = safePos;
                this.pendingPosition = null;
                this.setSyncStatus('');
                return;
            }

            if (response.status === 409) {
                const payload = await response.json().catch(() => ({}));
                this.stopHeartbeat();
                showStaleRevisionBanner(payload.message);
                return;
            }

            if (response.status === 403 || response.status === 401) {
                const payload = await response.json().catch(() => ({}));
                this.stopHeartbeat();
                this.video.pause();
                this.showError(payload.message || 'Phiên đăng nhập hoặc quyền học của bạn đã thay đổi.');
                return;
            }

            this.pendingPosition = safePos;
            this.setSyncStatus('Chưa lưu được vị trí xem — sẽ thử lại khi kết nối ổn định.');
        } catch {
            this.pendingPosition = safePos;
            this.setSyncStatus('Mất kết nối tạm thời — sẽ thử lưu lại vị trí khi có mạng.');
        }
    }

    flushProgressKeepalive() {
        return this.sendProgress(Math.floor(this.video.currentTime || 0), true);
    }

    scheduleProactiveRefresh() {
        if (this.proactiveRefreshTimer !== null) {
            window.clearTimeout(this.proactiveRefreshTimer);
            this.proactiveRefreshTimer = null;
        }

        if (!this.expiresAtIso || !this.mediaUrlEndpoint) {
            return;
        }

        const expiresMs = Date.parse(this.expiresAtIso);
        if (!Number.isFinite(expiresMs)) {
            return;
        }

        const remainingMs = expiresMs - Date.now();
        // Refresh 120 seconds before expiry (or at 75% of remaining lifetime if shorter)
        const bufferMs = Math.min(120_000, Math.max(15_000, Math.floor(remainingMs * 0.25)));
        const delayMs = Math.max(10_000, remainingMs - bufferMs);

        this.proactiveRefreshTimer = window.setTimeout(() => {
            this.refreshMediaUrl(true);
        }, delayMs);
    }

    async handleVideoError() {
        if (!navigator.onLine) {
            this.showError('Mất kết nối mạng. Vui lòng kiểm tra đường truyền và bấm Thử lại.');
            return;
        }

        // Automatically attempt Presigned URL refresh up to 2 times (handles 403 expired URLs transparently)
        if (this.mediaUrlEndpoint && this.refreshRetries < 2) {
            this.refreshRetries += 1;
            const recovered = await this.refreshMediaUrl(true);
            if (recovered) {
                return;
            }
        }

        this.showError('Không thể phát video bài học lúc này. Liên kết phát có thể đã hết hạn hoặc gặp sự cố mạng.');
    }

    async refreshMediaUrl(preservePlaybackState) {
        if (this.isRefreshingUrl || !this.mediaUrlEndpoint) {
            return false;
        }

        this.isRefreshingUrl = true;
        this.setLoading(true);

        const savedTime = this.video.currentTime;
        const wasPlaying = preservePlaybackState && !this.video.paused && !this.video.ended;
        const currentRate = this.video.playbackRate || 1;

        try {
            const response = await fetch(this.mediaUrlEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    revision_id: this.revisionId,
                }),
            });

            if (response.status === 409) {
                const payload = await response.json().catch(() => ({}));
                showStaleRevisionBanner(payload.message);
                this.showError(payload.message || 'Khóa học vừa có phiên bản mới. Vui lòng tải lại trang.');
                return false;
            }

            if (response.status === 403 || response.status === 401) {
                const payload = await response.json().catch(() => ({}));
                this.showError(payload.message || 'Quyền truy cập bài học của bạn đã bị thay đổi hoặc thu hồi.');
                return false;
            }

            if (!response.ok) {
                const payload = await response.json().catch(() => ({}));
                this.showError(payload.message || 'Không thể cấp mới liên kết phát video. Vui lòng thử lại.');
                return false;
            }

            const data = await response.json();
            if (!data.url) {
                this.showError('Không tìm thấy liên kết video hợp lệ.');
                return false;
            }

            this.expiresAtIso = data.expires_at || '';
            this.hideError();

            await new Promise((resolve, reject) => {
                const cleanup = () => {
                    this.video.removeEventListener('loadedmetadata', onLoaded);
                    this.video.removeEventListener('error', onError);
                    window.clearTimeout(timeout);
                };
                const onLoaded = () => {
                    cleanup();
                    resolve();
                };
                const onError = () => {
                    cleanup();
                    reject(new Error('Video metadata could not be loaded.'));
                };
                const timeout = window.setTimeout(onError, 15_000);
                this.video.addEventListener('loadedmetadata', onLoaded, { once: true });
                this.video.addEventListener('error', onError, { once: true });
                this.video.src = data.url;
                this.video.load();
            });

            if (savedTime > 0 && Number.isFinite(this.video.duration) && savedTime < this.video.duration) {
                this.video.currentTime = savedTime;
            }
            this.video.playbackRate = currentRate;

            if (wasPlaying) {
                await this.video.play().catch(() => {});
            }

            this.scheduleProactiveRefresh();
            return true;
        } catch {
            this.showError('Không thể kết nối máy chủ để làm mới phiên phát video.');
            return false;
        } finally {
            this.isRefreshingUrl = false;
            this.setLoading(false);
        }
    }
}

export function initLearnovaVideoPlayers() {
    document.querySelectorAll('[data-learnova-video-player]').forEach((root) => {
        if (!(root instanceof HTMLElement) || root.dataset.playerBound === 'true') {
            return;
        }

        root.dataset.playerBound = 'true';
        new LearnovaVideoPlayer(root);
    });
}

export function initLearnovaCompletionForms() {
    document.querySelectorAll('[data-learnova-complete-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement) || form.dataset.completeBound === 'true') {
            return;
        }

        form.dataset.completeBound = 'true';
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            await submitLessonCompletion(form);
        });
    });
}

export function initLearnovaLearningTabs() {
    document.querySelectorAll('[data-learning-tabs]').forEach((container) => {
        if (!(container instanceof HTMLElement) || container.dataset.tabsBound === 'true') {
            return;
        }
        container.dataset.tabsBound = 'true';

        const buttons = container.querySelectorAll('[data-tab-target]');
        buttons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetName = btn.getAttribute('data-tab-target');
                if (!targetName) {
                    return;
                }

                buttons.forEach((item) => {
                    const active = item.getAttribute('data-tab-target') === targetName;
                    item.setAttribute('aria-selected', active ? 'true' : 'false');
                    item.classList.toggle('border-brand', active);
                    item.classList.toggle('text-brand', active);
                    item.classList.toggle('border-transparent', !active);
                    item.classList.toggle('text-muted', !active);
                });

                container.querySelectorAll('[data-tab-panel]').forEach((panel) => {
                    const active = panel.getAttribute('data-tab-panel') === targetName;
                    panel.classList.toggle('hidden', !active);
                });
            });
        });
    });
}
