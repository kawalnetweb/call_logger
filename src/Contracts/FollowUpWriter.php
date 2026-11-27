<?php

namespace Netweb\CallLogger\Contracts;

use Illuminate\Database\Eloquent\Model;
use Netweb\CallLogger\App\Services\FollowUpInput;

/**
 * Saves a follow-up a counsellor adds in the app, with the host's own rules
 * (linked visit, closing the enquiry, notifications, ...). Named in config
 * call-logger.follow_ups.writer; without one, SimpleFollowUpWriter inserts the
 * mapped columns.
 */
interface FollowUpWriter
{
    /**
     * $completes: the user's pending follow-up this one answers, to be marked
     * completed, or null. Returns the new follow-up. Throws \RuntimeException
     * with a message for the counsellor when it cannot be saved.
     */
    public function create(Model $user, Model $lead, FollowUpInput $input, ?Model $completes): Model;

    /** Whether the app may offer "Close enquiry" for this lead (e.g. not closed yet). */
    public function canClose(Model $lead): bool;
}
