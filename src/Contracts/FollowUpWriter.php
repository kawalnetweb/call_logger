<?php

namespace Lefroy\CallLogger\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * The app's follow-up form on a host CRM: which fields it has (as the CRM's own
 * form) and saving it with the CRM's rules (linked records, closing the
 * enquiry, notifications, ...). Named in config call-logger.follow_ups.writer;
 * without one, SimpleFollowUpWriter uses follow_ups.form and the mapped columns.
 */
interface FollowUpWriter
{
    /**
     * The form for adding a follow-up to $lead (completing $completes, if given),
     * as described in Lefroy\CallLogger\App\Services\FormSchema.
     */
    public function form(Model $lead, ?Model $completes): array;

    /**
     * Saves the validated $values (keyed by field key). $completes: the user's
     * pending follow-up this one answers, to be marked completed, or null.
     * Returns the new follow-up. Throws \RuntimeException with a message for the
     * counsellor when it cannot be saved.
     */
    public function create(Model $user, Model $lead, array $values, ?Model $completes): Model;
}
