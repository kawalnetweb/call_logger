<?php

namespace Lefroy\CallLogger\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Optional: registering an enquiry from the app with the CRM's own form, rules
 * and code. Named in config call-logger.enquiries.registrar.
 */
interface EnquiryRegistrar
{
    /** ['label' => 'Register'] when $user may register $lead now, else null. */
    public function registration(Model $user, Model $lead): ?array;

    /**
     * The register form (FormSchema fields, filled with what the CRM knows). The
     * host may record that the user started registering (e.g. "Attending").
     * Throws RuntimeException when it can't be registered.
     */
    public function registerForm(Model $user, Model $lead): array;

    /**
     * Registers $lead. Throws ValidationException for field errors and
     * RuntimeException with a message for the counsellor otherwise.
     */
    public function register(Model $user, Model $lead, array $input): void;
}
