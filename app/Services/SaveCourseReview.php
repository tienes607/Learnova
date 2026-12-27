<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveCourseReview
{
    /**
     * @param  array{rating: int, comment: ?string}  $data
     */
    public function create(User $author, Course $course, array $data): Review
    {
        return DB::transaction(function () use ($author, $course, $data): Review {
            $enrollment = $this->lockEligibleEnrollment($author, $course);

            if ($enrollment->review()->exists()) {
                throw ValidationException::withMessages([
                    'review' => 'Bạn đã gửi đánh giá cho khóa học này. Hãy cập nhật đánh giá hiện có.',
                ]);
            }

            return $enrollment->review()->forceCreate([
                'rating' => $data['rating'],
                'comment' => $data['comment'],
                'status' => 'published',
            ]);
        });
    }

    /**
     * @param  array{rating: int, comment: ?string}  $data
     */
    public function update(User $author, Review $review, array $data): Review
    {
        return DB::transaction(function () use ($author, $review, $data): Review {
            $course = Course::query()->find($review->enrollment->course_id);
            if ($course === null) {
                throw ValidationException::withMessages([
                    'review' => 'Không thể cập nhật đánh giá cho khóa học này.',
                ]);
            }

            $enrollment = $this->lockEligibleEnrollment($author, $course);
            $lockedReview = Review::query()->lockForUpdate()->find($review->getKey());

            if ($lockedReview === null || $lockedReview->enrollment_id !== $enrollment->getKey()) {
                throw ValidationException::withMessages([
                    'review' => 'Đánh giá không còn tồn tại. Vui lòng tải lại trang.',
                ]);
            }

            $lockedReview->forceFill([
                'rating' => $data['rating'],
                'comment' => $data['comment'],
            ])->saveOrFail();

            return $lockedReview->refresh();
        });
    }

    private function lockEligibleEnrollment(User $author, Course $course): Enrollment
    {
        $currentAuthor = User::query()->whereKey($author->getKey())
            ->where('status', User::STATUS_ACTIVE)
            ->whereNull('deleted_at')
            ->exists();

        $currentCourse = Course::query()->find($course->getKey());
        if (! $currentAuthor || $currentCourse === null || ! $currentCourse->isPubliclyAvailable()) {
            throw ValidationException::withMessages([
                'review' => 'Tài khoản hoặc khóa học hiện không thể nhận đánh giá.',
            ]);
        }

        $enrollment = Enrollment::query()
            ->where('user_id', $author->getKey())
            ->where('course_id', $course->getKey())
            ->lockForUpdate()
            ->first();

        if ($enrollment === null || $enrollment->started_at === null) {
            throw ValidationException::withMessages([
                'review' => 'Bạn cần bắt đầu học trước khi gửi đánh giá.',
            ]);
        }

        $grant = EnrollmentGrant::query()
            ->where('enrollment_id', $enrollment->getKey())
            ->lockForUpdate()
            ->first();

        if ($grant === null || ! in_array($grant->source, ['free', 'paid'], true) || $grant->revoked_at !== null) {
            throw ValidationException::withMessages([
                'review' => 'Bạn cần có quyền học còn hiệu lực để gửi hoặc sửa đánh giá.',
            ]);
        }

        return $enrollment;
    }
}
