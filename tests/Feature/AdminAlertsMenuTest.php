<?php

test('the alerts button opens a right-side panel with all alert counts', function () {
    $modal = $this->view('filament.components.topbar-alerts', [
        'counts' => [
            'totalAlerts' => 3,
            'pendingCourses' => 1,
            'pendingReports' => 2,
            'pendingPayouts' => 0,
        ],
    ]);

    $modal
        ->assertSeeHtmlInOrder([
            'aria-haspopup="dialog"',
            'aria-controls="admin-alerts-modal"',
            '<template x-teleport="body">',
            'aria-labelledby="admin-alerts-modal.heading"',
            'role="dialog"',
            'fi-modal-slide-over-from-end',
        ])
        ->assertSeeTextInOrder([
            'Thông báo',
            '3',
            'cảnh báo tồn đọng',
            'Khóa học chờ duyệt',
            '1',
            'Báo cáo review vi phạm',
            '2',
            'Yêu cầu chi trả chờ xử lý',
            '0',
        ]);
});
