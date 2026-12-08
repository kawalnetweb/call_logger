<?php

/*
| Package defaults. Each host publishes its own copy with its models, columns
| and layout (php artisan vendor:publish --tag=call-logger-config) and changes
| only what differs from here.
*/
return [

    /*
    | API used by the Android app. Every route lives under this prefix.
    */
    'route_prefix' => 'api/call-tracker/v1',

    /*
    | Sanctum token ability given to app logins; other tokens are rejected.
    */
    'token_ability' => 'call-logger',

    /*
    | One database per tenant (e.g. chosen by subdomain). resolver: a class
    | implementing Lefroy\CallLogger\Contracts\TenantResolver; scheduled jobs
    | and call-logger:migrate visit every tenant through it, and caches and
    | recordings are kept apart per tenant. request_header: header the app must
    | send so the host's middleware picks the tenant (put in the setup QR code).
    | null = one database.
    */
    'tenancy' => [
        'resolver'       => null,
        'request_header' => null,
    ],

    /*
    | Load the package migrations into a plain `php artisan migrate`. Set false
    | with one database per tenant and run `php artisan call-logger:migrate`.
    */
    'load_migrations' => true,

    /*
    | Several clients in one database: the user column holding the client id
    | (leads use lead.client_column); rows are scoped to the user's client.
    | null = no client scoping (one client, or one database per client).
    */
    'client_column' => null,

    /*
    | User model methods that make someone an admin (sees every call, devices,
    | the Connect phone page). Anyone else sees only calls from their own phone.
    */
    'admin_methods' => ['isAdmin'],

    /*
    | Each phone's sync settings (send recordings, which SIMs sync) are set in the
    | CRM on the Devices page; the app only shows them. Who may change them besides
    | admins (admin_methods); both null = admins only.
    |
    | permission: checked with Laravel's $user->can().
    | allowed:    [Class::class, 'method'] given the user, returns bool, for CRMs
    |             with their own permission rules (used instead of permission).
    */
    'sync_settings' => [
        'permission' => null,
        'allowed'    => null,
    ],

    /*
    | CRM panel pages: "Connect phone" (the QR code a counsellor scans in the
    | app so the phone knows which CRM to talk to) and "Call logs". Both use
    | the middleware, guard and layout below.
    |
    | public_url: address the phones use for this CRM. null = the address the
    |   admin opened the page with (keeps subdomains and sub-folders).
    | organisation_name: shown in the app. null = the logged-in user's client
    |   name, else the tenant's (TenantResolver::name(), if the resolver has
    |   one), else APP_NAME.
    */
    'connect_page' => [
        'path'       => 'call-tracker/connect',
        'calls_path' => 'call-tracker/calls',
        'middleware' => ['web', 'auth'],
        'guard'      => 'web',
        // Host layout to render inside, and its content section. null = standalone page.
        'layout'     => null,
        'section'    => 'content',
        // Host page chrome: breadcrumb Blade component (given title + links) and
        // the wrapper class its pages use. null = plain heading / no wrapper.
        'breadcrumb_component' => null,
        'content_class'        => null,
    ],
    'public_url'        => env('CALL_LOGGER_PUBLIC_URL'),
    'organisation_name' => env('CALL_LOGGER_ORG_NAME'),

    /*
    | Public privacy policy page (/call-tracker/privacy), linked from the Google
    | Play listing. privacy_contact: email shown for data requests.
    */
    'app_name'        => env('CALL_LOGGER_APP_NAME', 'Call Tracker'),
    'privacy_contact' => env('CALL_LOGGER_PRIVACY_CONTACT'),

    /*
    | Click-to-call: the CRM's "Call" button rings the user's phone through a
    | Firebase Cloud Messaging push. credentials: path to the Firebase
    | service-account JSON (keep it outside public/). Unset = button explains
    | it is not set up.
    */
    'fcm' => [
        'credentials' => env('CALL_LOGGER_FCM_CREDENTIALS'),
    ],
    'click_to_call' => [
        // A call to the number within this time after the click is linked to the lead.
        'expires_minutes' => 10,
    ],

    /*
    | Follow-up reminders: a push to the assigned user's phone when a follow-up
    | is due (sent through the same Firebase setup as click-to-call). Maps the
    | host's follow-up table; model null = no reminders.
    |
    | remind_before_minutes: minutes before the due time to push, one number or
    | a list ([10, 0] = 10 minutes ahead and at the time).
    |
    | A follow-up is pending while done_column is empty (null = not checked)
    | and every pending_where column matches, and is due at due_column. Ones
    | saved without a time (00:00) are reminded at all_day_time. Ones more than
    | skip_older_than_hours overdue are not reminded, so the first run (or a
    | scheduler that was down) does not send a flood of old reminders.
    */
    'follow_ups' => [
        'model'                 => null,
        'lead_column'           => 'enquiry_id',
        'user_column'           => 'user_id',
        'due_column'            => 'due_at',
        // Read when due_column is empty (null = none), e.g. another date column.
        'due_fallback_column'   => null,
        'done_column'           => 'completed_at',
        'pending_where'         => [],
        // Pending also needs these columns NOT to have these values (null counts as
        // pending), e.g. ['status' => 'close'].
        'pending_where_not'     => [],
        // Whose follow-ups: 'user_column' (the follow-up's user) or 'lead' (the
        // enquiry's assigned counsellor, lead.assigned_column); also who is reminded.
        'owner'                 => 'user_column',
        // One pending follow-up per enquiry: adding one while another is pending
        // completes it (only its owner can); false = allow several pending.
        'single_pending'        => true,
        'note_column'           => 'note',
        'remind_before_minutes' => 10,
        'all_day_time'          => '10:00',
        'skip_older_than_hours' => 12,
        // App's Follow-ups screen. Completed: every completed_where column matches,
        // else done_column (or completed_at_column) is set; listed newest first by
        // completed_at_column.
        'completed_where'       => [],
        'completed_at_column'   => 'completed_at',
        // Saving one added in the app: a class implementing
        // Lefroy\CallLogger\Contracts\FollowUpWriter, or null for SimpleFollowUpWriter
        // (inserts the mapped columns + create_defaults; the answered follow-up gets
        // done_column = now + complete_set).
        'writer'                => null,
        'create_defaults'       => [],
        'complete_set'          => [],
        // The app's follow-up form, as the CRM's own form: fields the app draws
        // (types, options, show_if / hide_if rules: see FormSchema). A writer can
        // change it per lead. columns: field key => column for SimpleFollowUpWriter
        // (note and due_at map to note_column and due_column).
        'form' => [
            'fields' => [
                ['key' => 'note', 'label' => 'Note', 'type' => 'textarea', 'required' => true, 'max' => 1000],
                ['key' => 'due_at', 'label' => 'Next follow-up', 'type' => 'datetime', 'required' => true, 'min' => 'today'],
            ],
            'columns' => [],
        ],
    ],

    /*
    | The app's Enquiries section (list in tabs, create): a class implementing
    | Lefroy\CallLogger\Contracts\EnquiryManager that uses the CRM's own rules
    | and code. null = the app hides it.
    */
    'enquiries' => [
        // Contracts\EnquiryRegistrar: Register from the app (null = not offered).
        'registrar' => null,
        'manager' => null,
    ],

    /*
    | "Assigned today" on the app's dashboard: the host's table with one row per
    | assignment of a lead to a user. Rows of today for the user, where every
    | `where` column matches and `where_null` columns are empty. model null = off.
    */
    'assignments' => [
        'model'       => null,
        'lead_column' => 'enquiry_id',
        'user_column' => 'user_id',
        'date_column' => 'created_at',
        'where'       => [],
        'where_null'  => [],
        // Short label shown with each one: a path on the assignment row (e.g. 'stream.name'), or null.
        'label_path'  => null,
    ],

    /*
    | Session key holding the admin's selected branch; call logs are limited
    | to it when set. null = no branch filter.
    */
    'branch_session_key' => null,

    /*
    | Host application models. The counsellor logs in as `user_model`; calls
    | are matched to `lead.model` rows by phone number.
    */
    'user_model' => \App\Models\User::class,

    /*
    | Query scope on `user_model` that keeps only active users, checked at login
    | and on every request. null = no check.
    */
    'user_active_scope' => null,

    /*
    | Only clients with this module use call tracking (app login, every app
    | request and the connect page). `check` is a callable name given
    | (module, client) that returns true when the client has the module.
    | module null = every client.
    */
    'client_access' => [
        'module' => null,
        'check'  => null,
    ],

    'lead' => [
        // Required: the host's lead/enquiry model.
        'model'           => null,
        'phone_column'    => 'phone',
        // Used only with client_column set (several clients in one database).
        'client_column'   => 'client_id',
        'assigned_column' => 'assigned_to',
        // Also counts as "assigned" for click-to-call (null = only assigned_column).
        'secondary_assigned_column' => null,
        'name_column'     => 'name',
        // Columns the app's lead search matches (the phone is also matched by digits).
        'search_columns'  => ['name'],
        // Who sees the full phone number in the app: null = everyone, or a user
        // method and its arguments, e.g. ['hasPermission', 'enquiries_view_phone'];
        // others see it masked (calling still works).
        'phone_visible'   => null,
        // [class, method] given ($lead, detail_fields) returning the ones to show (null = all).
        'detail_fields_filter' => null,
        // detail_fields paths that hold phone numbers, masked by the same rule.
        'phone_detail_fields' => [],
        // The app's enquiry screen: label => attribute, accessor or relation path
        // ("branch.name"). Empty values are left out.
        'detail_fields'   => [
            'Email'         => 'email',
            'Enquiry date'  => 'created_at',
        ],
        // Route that shows one lead, linked from call logs. null = no link.
        'show_route'         => null,
        // The lead page takes an encrypted id (encrypt()/decrypt()).
        'show_route_encrypt' => false,
    ],

    /*
    | Per minute. Login is keyed by email + IP and the rest by token, so phones
    | sharing an office connection do not use up each other's limit.
    */
    'rate_limits' => [
        'login' => 5,
        'api'   => 120,
    ],

    /*
    | Default country calling code, prefixed to 10-digit numbers.
    */
    'country_code' => env('CALL_LOGGER_COUNTRY_CODE', '91'),

    /*
    | Recordings are private: stored on this disk and only streamed to
    | logged-in admins. null = the default filesystem disk.
    */
    'recording_disk'   => env('CALL_LOGGER_DISK'),
    'recording_path'   => 'call-recordings',
    'recording_max_kb' => 51200,
    'recording_extensions' => ['m4a', 'mp3', 'amr', 'aac', 'wav', '3gp', 'ogg', 'opus'],

    /*
    | Defaults for the remote config the app downloads (GET /config).
    | Admins override them per key in the call_logger_settings table.
    */
    'defaults' => [
        'min_app_version'      => '1.0.0',
        'match_window_minutes' => 2,
        'min_match_score'      => 40,
        'max_recording_mb'     => 50,
        'wifi_only_default'    => false,
        'heartbeat_hours'      => 4,
        'retention_months'     => 12,
        'recording_folders'    => [
            'samsung' => ['Recordings/Call', 'Call'],
            'xiaomi'  => ['MIUI/sound_recorder/call_rec'],
            'redmi'   => ['MIUI/sound_recorder/call_rec'],
            'poco'    => ['MIUI/sound_recorder/call_rec'],
            'vivo'    => ['Record/Call', 'Recordings/Call'],
            'iqoo'    => ['Record/Call', 'Recordings/Call'],
            'oppo'    => ['Music/Recordings/Call Recordings', 'Recordings/Call recordings'],
            'realme'  => ['Music/Recordings/Call Recordings', 'Recordings/Call recordings'],
            'oneplus' => ['Music/Recordings/Call Recordings', 'Recordings/Call recordings'],
        ],
    ],
];
