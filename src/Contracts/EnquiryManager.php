<?php

namespace Lefroy\CallLogger\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * The app's Enquiries section on a host CRM: the counsellor's enquiries in tabs,
 * and creating one with the CRM's own form rules and code. Named in config
 * call-logger.enquiries.manager; null = the app hides the section.
 */
interface EnquiryManager
{
    /** Whether $user may create enquiries (the CRM's permission). */
    public function canCreate(Model $user): bool;

    /**
     * The create form, as the CRM has it. Each field:
     * ['key', 'label', 'type' => text|phone|number|select, 'required' => bool,
     *  'new_only' => bool (only for a phone not in the CRM yet), 'min', 'max',
     *  'options' => [['value', 'label']], 'default'].
     */
    public function createForm(Model $user): array;

    /**
     * The enquiry already in the CRM with this phone, or null:
     * ['lead' => [...], 'status' => '...', 'message' => '...', 'can_submit' => bool].
     */
    public function lookup(Model $user, string $phone): ?array;

    /**
     * Creates the enquiry (or a revisit of an existing one) and returns the lead.
     * Throws ValidationException for field errors, RuntimeException with a message
     * for the counsellor otherwise.
     */
    public function create(Model $user, array $input): Model;

    /**
     * $user's list tabs for $scope ('today': today's enquiries, the default; 'all':
     * every date): [['key' => 'open', 'label' => 'Open'], ...]; the first is the default.
     */
    public function tabs(Model $user, string $scope = 'today'): array;

    /** Whether $user may see every date (scope 'all'; e.g. an enquiry report permission). */
    public function canViewAll(Model $user): bool;

    /**
     * One page of $user's enquiries in $tab, matching $search (id, name or phone):
     * ['items' => [[lead fields + 'status', 'stream', 'date']], 'has_more' => bool,
     *  'counts' => [tab => n]].
     */
    public function list(Model $user, string $tab, ?string $search, int $page, string $scope = 'today'): array;
}
