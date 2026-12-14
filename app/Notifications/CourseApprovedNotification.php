<?php

namespace App\Notifications;

use App\Models\Course;
use App\Models\CourseSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CourseApprovedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Course $course,
        public CourseSubmission $submission,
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
            ->subject('Khóa học đã được duyệt: '.$this->submission->revision->title)
            ->greeting('Xin chào '.($notifiable->name ?? 'Giảng viên').',')
            ->line('Khóa học "'.$this->submission->revision->title.'" của bạn đã được quản trị viên phê duyệt và xuất bản công khai.')
            ->line('Học viên hiện có thể tìm kiếm và đăng ký khóa học của bạn trên hệ thống.');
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
            'status' => 'approved',
            'message' => 'Đã duyệt khóa học.',
        ];
    }
}
