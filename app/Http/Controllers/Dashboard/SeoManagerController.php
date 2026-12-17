<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\SiteSetting;
use App\Support\SearchConsole;
use App\Support\SeoCatalog;
use App\Support\SeoRedirects;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SeoManagerController extends Controller
{
    public function saveRedirect(Request $request): RedirectResponse
    {
        $data = $request->validate(['source'=>['required','string','max:180'],'target'=>['required','string','max:180']]);
        abort_unless(SeoRedirects::sourceAllowed($data['source']), 422, 'Source must be an unused public path without query parameters. Existing and protected routes cannot be overridden.');
        abort_unless(in_array($data['target'], array_column(SeoCatalog::entries(),'key'), true), 422, 'Destination must be an indexable canonical URL from the sitemap.');
        DB::transaction(function () use ($data, $request): void {
            SiteSetting::query()->updateOrCreate(['key'=>SeoRedirects::key($data['source'])], [
                'value'=>json_encode($data, JSON_THROW_ON_ERROR),'updated_by'=>$request->user()->id,
            ]);
            AuditEvent::record('site.seo.redirect.saved', $request->user(), $request);
        });
        return redirect()->route('dashboard.seo-settings',['tab'=>'redirects'])->with('status','Permanent redirect saved.');
    }

    public function deleteRedirect(Request $request): RedirectResponse
    {
        $data = $request->validate(['source'=>['required','string','max:180']]);
        DB::transaction(function () use ($data, $request): void {
            SiteSetting::query()->whereKey(SeoRedirects::key($data['source']))->delete();
            AuditEvent::record('site.seo.redirect.deleted', $request->user(), $request);
        });
        return redirect()->route('dashboard.seo-settings',['tab'=>'redirects'])->with('status','Permanent redirect removed.');
    }

    public function inspect(Request $request, SearchConsole $console): RedirectResponse
    {
        $data = $request->validate(['url'=>['required','string','max:400']]);
        abort_unless(in_array($data['url'], array_column(SeoCatalog::entries(),'url'), true), 422, 'Inspect a published URL from the sitemap.');
        return redirect()->route('dashboard.seo-settings',['tab'=>'console'])->with('seo_inspection',$console->inspect($data['url']));
    }
}
