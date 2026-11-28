<?php

namespace Lefroy\CallLogger\App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lefroy\CallLogger\App\Services\CallVisibility;
use Lefroy\CallLogger\App\Services\ClientAccess;
use Lefroy\CallLogger\App\Services\RecordingStorage;

/**
 * Call logs list and recording playback in the CRM panel.
 * Admins see every call of their client (and active branch, if one is
 * selected); everyone else sees only their own calls.
 */
class CallLogController extends Controller
{
    public function index(Request $request)
    {
        $user = $this->user();

        $from = $this->date($request->input('from'), now()->subDays(6))->startOfDay();
        $to = $this->date($request->input('to'), now())->endOfDay();
        // phone_last10 holds 10 digits, so a typed country code ("+91 98765 43210") must
        // be dropped; input with no digits is not a phone filter at all.
        $phoneDigits = substr(preg_replace('/\D/', '', (string) $request->input('phone')), -10);

        $query = $this->scoped($user)
            ->whereBetween('started_at', [$from, $to])
            ->when($request->filled('employee') && $this->seesAll($user), fn($q) => $q->where('employee_id', $request->integer('employee')))
            ->when(in_array($request->input('type'), ['outgoing', 'incoming', 'missed', 'rejected']), fn($q) => $q->where('type', $request->input('type')))
            ->when($request->input('matched') === 'yes', fn($q) => $q->whereNotNull('enquiry_id'))
            ->when($request->input('matched') === 'no', fn($q) => $q->whereNull('enquiry_id'))
            ->when($request->input('recording') === 'yes', fn($q) => $q->where('recording_status', 'uploaded'))
            ->when($request->input('recording') === 'no', fn($q) => $q->where('recording_status', '!=', 'uploaded'))
            ->when($phoneDigits !== '', fn($q) => $q->where('phone_last10', 'like', '%' . $phoneDigits . '%'));

        $summary = (clone $query)->selectRaw("
            COUNT(*) AS total,
            SUM(duration > 0) AS answered,
            SUM(type = 'missed') AS missed,
            COALESCE(SUM(duration), 0) AS talk_time,
            SUM(enquiry_id IS NOT NULL) AS matched,
            SUM(recording_status = 'uploaded') AS recorded
        ")->first();

        $calls = $query->with(['employee', 'enquiry', 'device'])
            ->latest('started_at')
            ->paginate(25)
            ->withQueryString();

        $employees = $this->seesAll($user)
            ? $this->scoped($user)->select('employee_id')->distinct()->with('employee')->get()
                ->pluck('employee')->filter()->sortBy('name')
            : collect();

        $layout = config('call-logger.connect_page.layout');

        return view('call-logger::calls', [
            'calls'      => $calls,
            'summary'    => $summary,
            'employees'  => $employees,
            'seesAll'    => $this->seesAll($user),
            'filters'    => [
                'from'      => $from->toDateString(),
                'to'        => $to->toDateString(),
                'employee'  => $request->input('employee'),
                'type'      => $request->input('type'),
                'matched'   => $request->input('matched'),
                'recording' => $request->input('recording'),
                'phone'     => $request->input('phone'),
            ],
            'leadName'   => config('call-logger.lead.name_column'),
            'layout'     => $layout ?: 'call-logger::layouts.standalone',
            'section'    => $layout ? config('call-logger.connect_page.section', 'content') : 'content',
        ]);
    }

    /**
     * Plays a recording. Same visibility rules as the list; files are never
     * public, so S3 gets a short-lived signed URL and other disks are streamed.
     */
    public function recording($id)
    {
        $call = $this->scoped($this->user())->findOrFail($id);
        abort_unless($call->recording_status === 'uploaded' && $call->recording_path, 404);

        $disk = RecordingStorage::disk();
        if (method_exists($disk, 'providesTemporaryUrls') && $disk->providesTemporaryUrls()) {
            return redirect()->away($disk->temporaryUrl($call->recording_path, now()->addMinutes(10)));
        }

        return $disk->response($call->recording_path, $call->recording_name ?: basename($call->recording_path));
    }

    protected function user()
    {
        $user = auth()->guard(config('call-logger.connect_page.guard'))->user();
        abort_unless($user && ClientAccess::allowed($user), 403, 'Call tracking is not enabled for your organisation.');
        return $user;
    }

    protected function seesAll($user): bool
    {
        return CallVisibility::seesAll($user);
    }

    protected function scoped($user)
    {
        return CallVisibility::query($user);
    }

    protected function date($value, Carbon $default): Carbon
    {
        try {
            return $value ? Carbon::parse($value) : $default;
        } catch (\Throwable) {
            return $default;
        }
    }
}
