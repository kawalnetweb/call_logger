<?php

namespace Lefroy\CallLogger\App\Services;

use Illuminate\Support\Facades\DB;

class EnquiryMatcher
{
    /**
     * Find the lead a call belongs to: same client, same last 10 digits.
     * When several leads share the number, the one assigned to the caller
     * wins, then the most recent.
     *
     * With client scoping on, users without a client (admins) never match: leads
     * belong to a client, and matching across clients would send another client's
     * lead to the phone. With one database per client there is nothing to scope.
     */
    public static function match(string $last10, ?int $clientId, int $employeeId)
    {
        if (strlen($last10) < 10 || (ClientScope::enabled() && !$clientId)) {
            return null;
        }

        $lead = config('call-logger.lead');
        $model = $lead['model'];
        $query = $model::query()->when(ClientScope::enabled(), fn($q) => $q->where($lead['client_column'], $clientId));

        if (LeadPhoneIndex::ready()) {
            // Indexed lookup (call_logger_lead_phones), then load those leads.
            $ids = DB::table(LeadPhoneIndex::TABLE)
                ->where('client_id', $clientId)
                ->where('last10', $last10)
                ->pluck('lead_id');
            if ($ids->isEmpty()) {
                return null;
            }
            $query->whereKey($ids);
        } else {
            // Before call-logger:index-leads has run: scan, as a fallback only.
            $phone = $lead['phone_column'];
            $query->where(function ($q) use ($phone, $last10) {
                $q->where($phone, 'like', '%' . $last10);
                if (in_array($q->getConnection()->getDriverName(), ['mysql', 'mariadb'])) {
                    $q->orWhereRaw("REGEXP_REPLACE({$phone}, '[^0-9]', '') LIKE ?", ['%' . $last10]);
                }
            });
        }

        return $query
            ->orderByRaw("CASE WHEN {$lead['assigned_column']} = ? THEN 0 ELSE 1 END", [$employeeId])
            ->latest((new $model)->getKeyName())
            ->first();
    }
}
