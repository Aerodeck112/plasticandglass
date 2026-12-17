<?php

namespace App\Services\Forms\Uploads;

use RuntimeException;

/** Thrown when an uploaded file is refused; the message is safe to show to the visitor (Romanian). */
class UploadRejected extends RuntimeException {}
