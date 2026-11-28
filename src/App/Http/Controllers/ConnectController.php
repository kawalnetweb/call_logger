<?php

namespace Lefroy\CallLogger\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lefroy\CallLogger\App\Services\ClientAccess;
use Lefroy\CallLogger\App\Services\SetupLink;
use Lefroy\CallLogger\App\Services\Tenancy;

class ConnectController extends Controller
{
    /**
     * "Connect phone" page: the QR code and link a counsellor scans or taps on
     * the phone so the app connects to this CRM. The link holds no secret; the
     * counsellor still logs in with their own email and password.
     */
    public function show(Request $request)
    {
        $user = auth()->guard(config('call-logger.connect_page.guard'))->user();
        abort_unless(ClientAccess::allowed($user), 403, 'Call tracking is not enabled for your organisation.');

        $server = SetupLink::serverUrl($request);
        $organisation = SetupLink::organisationName($user);

        $layout = config('call-logger.connect_page.layout');

        return view($layout ? 'call-logger::connect' : 'call-logger::connect-standalone', [
            'link'         => SetupLink::make($server, $organisation, Tenancy::requestHeader()),
            'server'       => $server,
            'organisation' => $organisation,
            'layout'       => $layout,
            'section'      => config('call-logger.connect_page.section', 'content'),
        ]);
    }
}
