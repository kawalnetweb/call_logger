<?php

namespace Netweb\CallLogger\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Optional, on the host's EnquiryManager: assigning an enquiry to a counsellor
 * (or reassigning it) from the app, with the CRM's own permissions and code.
 */
interface EnquiryAssigner
{
    /**
     * What $user may do with $lead's assignment now, or null for nothing:
     * ['action' => 'assign'|'reassign', 'label' => 'Assign', 'current' => name|null,
     *  'users' => [['value' => id, 'label' => name]], 'message' => ?string].
     * Users who may assign an enquiry may also open it in the app.
     */
    public function assignment(Model $user, Model $lead): ?array;

    /**
     * Assigns $lead to $toUserId (one of assignment()'s users). Throws
     * RuntimeException with a message for the counsellor when it can't.
     */
    public function assign(Model $user, Model $lead, int $toUserId): void;
}
