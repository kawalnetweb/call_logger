<?php

namespace Lefroy\CallLogger\Contracts;

/**
 * For hosts with one database per client (e.g. chosen by subdomain). The host
 * implements it with its own tenant helpers and names the class in config
 * call-logger.tenancy.resolver. Hosts with one database need nothing.
 */
interface TenantResolver
{
    /** Key of the tenant the current request or job runs for (e.g. "ixora"), or null. */
    public function current(): ?string;

    /** Keys of every tenant that scheduled jobs and migrations should run for. */
    public function all(): array;

    /** Point the default database connection at this tenant. False when it cannot. */
    public function switchTo(string $tenant): bool;
}
