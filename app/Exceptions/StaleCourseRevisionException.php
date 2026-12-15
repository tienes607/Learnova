<?php

namespace App\Exceptions;

use RuntimeException;

class StaleCourseRevisionException extends RuntimeException
{
    public function __construct(
        public readonly int $currentRevisionId,
        string $message = 'Nội dung khóa học vừa được cập nhật lên phiên bản mới. Vui lòng tải lại trang để tiếp tục.',
    ) {
        parent::__construct($message, 409);
    }
}
