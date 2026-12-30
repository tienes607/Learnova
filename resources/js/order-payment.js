const initialized = new WeakSet();

export function initOrderPayment(panel = document.getElementById('order-payment')) {
    if (!panel || initialized.has(panel)) return;
    initialized.add(panel);

    const state = panel.dataset;
    const timer = panel.querySelector('[role="timer"]');
    const deadline = Date.now() + Number(timer?.dataset.seconds) * 1000;
    const refresh = () => {
        if (panel.isConnected) window.location.replace(state.statusUrl);
    };

    if (timer) {
        const tick = () => {
            if (!panel.isConnected) return;
            const left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            timer.textContent = [Math.floor(left / 60), left % 60].map(n => String(n).padStart(2, '0')).join(':');
            timer.classList.toggle('text-warning', left < 300);
            timer.classList.toggle('text-brand', left >= 300);
            if (left === 0) return refresh();
            window.setTimeout(tick, 1000);
        };
        tick();
    }

    if (state.watch !== '1') return;
    const message = panel.querySelector('[data-watch-message]');
    const until = Date.now() + 120000;
    message.textContent = 'Hệ thống tự cập nhật kết quả trong 2 phút.';

    const check = async () => {
        if (!panel.isConnected) return;
        if (Date.now() >= until) {
            message.textContent = 'Bạn có thể kiểm tra thủ công hoặc quay lại lịch sử mua hàng sau.';
            return;
        }
        if (!document.hidden) {
            try {
                const response = await window.fetch(state.statusUrl, {
                    headers: { Accept: 'application/json' }, cache: 'no-store', referrerPolicy: 'no-referrer',
                    signal: AbortSignal.timeout(8000),
                });
                if ([401, 403, 404].includes(response.status)) return refresh();
                if (response.ok) {
                    const current = await response.json();
                    if (current.order !== state.order || current.payment !== state.payment) return refresh();
                }
            } catch {
                message.textContent = 'Chưa tải được trạng thái. Hệ thống sẽ thử lại.';
            }
        }
        window.setTimeout(check, 5000);
    };
    window.setTimeout(check, 3000);
}
