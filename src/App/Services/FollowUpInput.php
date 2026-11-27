<?php

namespace Netweb\CallLogger\App\Services;

use Carbon\Carbon;

/**
 * What the counsellor entered in the app's follow-up form (mirrors the CRM's
 * own form): the note, whether the call was attended, whether to close the
 * enquiry, and the next follow-up time (null when closing).
 */
final class FollowUpInput
{
    public function __construct(
        public readonly string $note,
        public readonly ?Carbon $due,
        public readonly ?bool $callAttended,
        public readonly bool $closeEnquiry,
    ) {
    }
}
