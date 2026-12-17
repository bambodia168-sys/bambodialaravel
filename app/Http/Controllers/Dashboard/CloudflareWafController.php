<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\Security\CloudflareWafMonitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class CloudflareWafController extends Controller
{
    public function connect(Request $request, CloudflareWafMonitor $monitor): RedirectResponse
    {
        // Use password (excluded from Laravel's old-input flashing) and explicitly
        // return errors without session input. No raw provider errors in the UI.
        $validation=Validator::make($request->only(['zone_id','password']),[
            'zone_id'=>['required','string','regex:/\A[a-f0-9]{32}\z/i'],
            'password'=>['required','string','regex:/\A[A-Za-z0-9_-]{20,256}\z/'],
        ],['password.regex'=>'Use a scoped Cloudflare API token.']);
        if ($validation->fails()) return $this->page('connection')->withErrors($validation);
        $data=$validation->validated();
        $outcome=$monitor->connect(strtolower($data['zone_id']),$data['password'],$request->user(),$request);
        if ($outcome!=='connected') return $this->page('connection')->withErrors(['waf'=>CloudflareWafMonitor::STATES[$outcome]??'Monitoring operation busy. Try again.']);
        return $this->page('overview')->with('status','Zone verified; read-only token encrypted. Run the first synchronization to inspect security settings.');
    }

    public function refresh(Request $request, CloudflareWafMonitor $monitor): RedirectResponse
    {
        $outcome=$monitor->refresh($request->user(),$request);
        if (in_array($outcome,['available','partial'],true)) return $this->page('overview')->with('status',
            $outcome==='available'?'Cloudflare monitoring snapshot refreshed.':'Zone verified; some provider sections were unavailable. Review the snapshot.');
        return $this->page('overview')->withErrors(['waf'=>CloudflareWafMonitor::STATES[$outcome]??match($outcome){
            'disconnected'=>'Connect a read-only token first.','recent'=>'A sync was already attempted within the past minute.',default=>'Monitoring operation busy. Try again.',
        }]);
    }

    public function disconnect(Request $request, CloudflareWafMonitor $monitor): RedirectResponse
    {
        $request->validate(['confirmation'=>['accepted']]);
        if (!$monitor->disconnect($request->user(),$request)) return $this->page('connection')->withErrors(['waf'=>'Monitoring operation busy. Try again.']);
        return $this->page('connection')->with('status','Local monitoring token and snapshot deleted. Cloudflare enforcement is unchanged.');
    }

    private function page(string $section): RedirectResponse
    {
        return redirect()->route('dashboard.turnstile.index',['tab'=>'waf','waf_section'=>$section]);
    }
}
