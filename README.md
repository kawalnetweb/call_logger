# lefroy/call-logger

Laravel side of the **Call Tracker** Android app. Counsellors log in on their
phone; the app uploads every call (and its recording) and the CRM links it to
the lead with that number. Also: a **Call** button that rings the counsellor's
phone (click-to-call), and **follow-up reminders** pushed to the phone.

Works with one database shared by several clients (a `client_id` column) or one
database per client chosen by subdomain. Requires Laravel 11+, PHP 8.2+, Sanctum 4.

## 1. Install

```jsonc
// composer.json of the host project
"repositories": {
    "call-logger": { "type": "vcs", "url": "git@github-kawalnetweb:kawalnetweb/call_logger.git" }
}
```

`github-kawalnetweb` is an SSH host alias (`~/.ssh/config`: `HostName github.com`,
`IdentityFile` = a key with read access to this private repository). Every
machine that runs `composer install`, servers included, needs that alias.

```sh
composer require lefroy/call-logger:^0.1
php artisan vendor:publish --tag=call-logger-config   # config/call-logger.php (step 2)
php artisan migrate                # one database; with a database per client:
php artisan call-logger:migrate    #   tables in every client database
```

Then the `CALL_LOGGER_*` keys in `.env` (at least `CALL_LOGGER_FCM_CREDENTIALS`).
The package config holds neutral defaults; each host keeps its own settings and
CRM adapters (`App\CallLogger\…`) in its own project (e.g. acsaas:
`config/call-logger.php`, `app/CallLogger/`).

### Changing the package

Work in a clone of this repository, then in the host:

```sh
git tag v0.1.1 && git push --tags           # in this repository: a new version
composer update lefroy/call-logger           # in the host; commit composer.lock
```

To try changes before pushing, point `vendor/lefroy/call-logger` at the clone
(a symlink or junction); `composer update` puts the real copy back.

## 2. Configure (`config/call-logger.php`)

```sh
php artisan vendor:publish --tag=call-logger-config
```

Keep only the keys that differ from the package defaults
(`src/config/call-logger.php`, every key documented there). Each top-level key
replaces the default as a whole.

| Key | What to set |
|---|---|
| `user_model`, `user_active_scope` | Model counsellors log in with; scope that keeps active users |
| `lead.*` | Lead model, phone / name / assigned-user columns, route of the lead page |
| `admin_methods` | User methods that make someone an admin (sees all calls, devices, QR page) |
| `sync_settings.*` | Who besides admins may set phones' sync settings (recordings, per-SIM) on the Devices page; null = admins only |
| `connect_page.*` | Middleware, guard and layout of the CRM pages |
| `branch_session_key` | Session key of the selected branch (filters calls), or null |
| `follow_ups.*` | Follow-up model and columns, or `model => null` for no reminders |
| `fcm.credentials` | Firebase service-account JSON (`CALL_LOGGER_FCM_CREDENTIALS`), for click-to-call and reminders |

### One database, several clients

```php
'client_column' => 'client_id',                  // users.client_id
'lead' => [..., 'client_column' => 'client_id'],  // enquiries.client_id
```

Run `php artisan migrate` as usual.

### One database per client, chosen by subdomain (acsaas)

```php
'tenancy' => [
    'resolver'       => \App\CallLogger\SubdomainTenancy::class,
    'request_header' => 'subdomain',   // header the host's middleware reads on api/*
],
'load_migrations' => false,
'client_column'   => null,
```

The resolver implements `Lefroy\CallLogger\Contracts\TenantResolver` with the
host's own helpers:

```php
class SubdomainTenancy implements TenantResolver
{
    public function current(): ?string;          // tenant of this request / job
    public function all(): array;                // every tenant, for jobs and migrations
    public function switchTo(string $t): bool;   // point the default connection at it
}
```

The host's middleware must already switch the database for requests (web and
`api/*`). The setup QR code carries `request_header` and its value, and the app
sends it with every request.

Create the tables in every client database (also after adding a client):

```sh
php artisan call-logger:migrate               # all tenants
php artisan call-logger:migrate --tenant=kbc  # one tenant
```

## 3. Add to the host's screens

```blade
{{-- Lead page: tab bar (add 'bare' => true when tabs are plain <a> links) --}}
@includeIf('call-logger::partials.lead-tab-nav', ['lead' => $enquiry])
{{-- Lead page: tab panes --}}
@includeIf('call-logger::partials.lead-tab-pane', ['lead' => $enquiry])
{{-- Next to the lead's phone number --}}
@includeIf('call-logger::partials.call-button', ['lead' => $enquiry])
```

```php
// Sidebar menu array (name/url/icon/image/active/permission/submenu format)
...(class_exists(\Lefroy\CallLogger\App\Services\HostMenu::class)
    ? \Lefroy\CallLogger\App\Services\HostMenu::client() : []),
```

Pages: Call Logs (`/call-tracker/calls`), Devices (`/call-tracker/devices`),
Connect Phone (`/call-tracker/connect`, the QR code counsellors scan).

## 4. App features that use the CRM's own rules

Each is off until configured; the app hides what a CRM does not offer.

| Feature in the app | Config | Host code |
|---|---|---|
| Follow-ups: Today / Pending / Completed, reminders (e.g. 10 min before and at the time) | `follow_ups.*` (model, columns, `pending_where`, `completed_where`, `remind_before_minutes`) | — |
| Follow-up form, drawn from the CRM's description (e.g. call attended / close / quick notes, or lead status + mode) | `follow_ups.form.fields` (types, options, `show_if` / `hide_if`, `value_when_hidden`, `closes`: see `FormSchema`) | Optional `Contracts\FollowUpWriter`: `form()` per lead, `create()` with the CRM's follow-up service; default `SimpleFollowUpWriter` is config only |
| Enquiry screen (details, follow-ups, calls) and search by ID / name / phone | `lead.detail_fields` (label => attribute or `relation.column`), `lead.search_columns` | — |
| Assigned today (dashboard) | `assignments.*` (assignment table, columns, `where`, `where_null`) | — |
| Enquiries: my enquiries in tabs, New enquiry | `enquiries.manager` | `Contracts\EnquiryManager`: the CRM's form, permission, save path and list tabs |
| Assign / Reassign an enquiry | `enquiries.manager` | Optional `Contracts\EnquiryAssigner` on the manager: who may, to whom, the CRM's assign code |
| Register an enquiry | `enquiries.registrar` | `Contracts\EnquiryRegistrar`: the register form (FormSchema: `section`, `depends_on`, `multiselect`, `readonly`), the CRM's rules and save code |

Writers and managers call the host's existing services (not raw inserts), so
records, logs, notifications and permissions match the CRM's web forms. acsaas:
`app/CallLogger/AcsaasFollowUpWriter.php`, `app/CallLogger/AcsaasEnquiries.php`.

App API (all under `route_prefix`, Sanctum token + tenant header where used):
`GET follow-ups`, `GET follow-ups/options`, `POST follow-ups`, `GET leads?q=`,
`GET leads/{id}`, `GET leads/assigned-today`, `GET enquiries`, `GET enquiries/form`,
`GET enquiries/lookup`, `POST enquiries`.

## 5. Scheduler

The package schedules its own jobs (the host only needs Laravel's cron,
`* * * * * php artisan schedule:run`). With tenancy they run once per tenant.

| Command | When |
|---|---|
| `call-logger:follow-up-reminders` | every minute (when `follow_ups.model` is set) |
| `call-logger:index-leads` | daily 02:30: phone index used to match calls to leads |
| `call-logger:purge-recordings` | daily 03:00: recordings older than `retention_months` |

## 6. Check it works

```sh
curl -H "Accept: application/json" [-H "subdomain: kbc"] https://crm.example.com/api/call-tracker/v1/info
# {"app":"call-tracker","api_version":1,"name":"…"}
```
