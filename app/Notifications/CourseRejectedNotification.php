<?php

namespace App\Notifications;

use App\Models\Course;
use App\Models\CourseSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CourseRejectedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Course $course,
        public CourseSubmission $submission,
        public string $reason,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Khóa học cần chỉnh sửa: '.$this->submission->revision->title)
            ->greeting('Xin chào '.($notifiable->name ?? 'Giảng viên').',')
            ->line('Yêu cầu duyệt khóa học "'.$this->submission->revision->title.'" chưa được chấp thuận.')
            ->line('Lý do từ chối: '.$this->reason)
            ->line('Vui lòng cập nhật nội dung khóa học theo góp ý và gửi duyệt lại.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'course_id' => $this->course->id,
            'course_title' => $this->submission->revision->title,
            'submission_id' => $this->submission->id,
            'revision_id' => $this->submission->revision_id,
            'status' => 'rejected',
            'reason' => $this->reason,
            'message' => 'Khóa học bị từ chối: '.$this->reason,
        ];
    }
}
