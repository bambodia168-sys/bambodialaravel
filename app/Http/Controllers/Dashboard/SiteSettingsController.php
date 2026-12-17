<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\SiteSetting;
use App\Models\SiteBrandAsset;
use App\Models\SiteSeoPage;
use App\Models\SiteLanguage;
use App\Support\SiteIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SiteSettingsController extends Controller
{
    public function appearance(Request $request): View { return $this->index($request,'appearance'); }
    public function system(Request $request): View { return $this->index($request,'system'); }
    public function identity(Request $request): View { return $this->index($request,'identity'); }
    public function seo(Request $request): View { return $this->index($request,'seo'); }
    public function updateIdentity(Request $request): RedirectResponse
    {
        if (! $request->has('locale')) {
            return $this->update($request, 'identity');
        }

        $rules = ['locale' => ['required', Rule::in(array_keys(SiteLanguage::CATALOG))]];
        foreach (SiteIdentity::FIELDS as $field => $setting) {
            $rules[$field] = ['present', 'nullable', 'string', 'max:'.SiteSetting::DEFINITIONS[$setting]['max']];
        }
        $data = $request->validate($rules);

        DB::transaction(function () use ($request, $data): void {
            foreach (SiteIdentity::FIELDS as $field => $setting) {
                SiteSetting::query()->updateOrCreate(
                    ['key' => SiteIdentity::settingKey($data['locale'], $field)],
                    ['value' => $data[$field] ?? null, 'updated_by' => $request->user()->id],
                );
            }
            AuditEvent::record('site.setting.changed', $request->user(), $request);
        });

        return back()->with('status', 'Localized site identity saved.');
    }
    public function updateSeo(Request $request): RedirectResponse { return $this->update($request,'seo'); }
    public function updateAppearance(Request $request): RedirectResponse { return $this->update($request,'appearance'); }
    public function updateSystem(Request $request): RedirectResponse { return $this->update($request,'system'); }

    public function index(Request $request,string $group): View
    {
        abort_unless(in_array($group,['appearance','system','identity','seo'],true),404);
        $definitions=array_filter(SiteSetting::DEFINITIONS,fn($definition)=>$definition['group']===$group);
        $saved=SiteSetting::query()->whereIn('key',array_keys($definitions))->pluck('value','key');
        if ($group === 'identity') {
            return view('dashboard.site-identity', [
                'definitions'=>$definitions,'saved'=>$saved,'group'=>$group,
                'assets'=>SiteBrandAsset::query()->get()->keyBy('slot'),
            ]);
        }
        if ($group === 'seo') {
            $tab = $request->query('tab', 'general');
            abort_unless(is_string($tab) && array_key_exists($tab, \App\Support\SeoManager::TABS), 404);
            $search = $request->query('q');
            $search = is_string($search) ? mb_substr(trim($search),0,100) : '';
            $language = $request->query('language');
            $language = is_string($language) && array_key_exists($language, SiteLanguage::CATALOG) ? $language : '';
            $pages = SiteSeoPage::query()->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('path','like','%'.$search.'%')->orWhere('title','like','%'.$search.'%')))
                ->when($language !== '', fn ($q) => $q->where('locale',$language))
                ->orderByDesc('updated_at')->paginate(10)->withQueryString();
            $entries = in_array($tab, ['sitemap','audit','redirects','console'],true) ? \App\Support\SeoCatalog::entries() : [];
            $console = app(\App\Support\SearchConsole::class);
            return view('dashboard.site-seo', [
                'definitions'=>$definitions,'saved'=>$saved,'group'=>$group,'tab'=>$tab,'pages'=>$pages,'search'=>$search,'language'=>$language,
                'entries'=>$entries,'issues'=>$tab === 'audit' ? \App\Support\SeoManager::audit($entries) : [],
                'redirects'=>$tab === 'redirects' ? \App\Support\SeoRedirects::rules() : [],
                'console'=>$tab === 'console' ? $console->report() : [],'consoleProperty'=>$console->property(),
                'languages'=>SiteLanguage::activeCodes(), 'identity'=>SiteIdentity::metadata(app()->getLocale()),
                'sharingImage'=>SiteIdentity::sharingImage(app()->getLocale()),
            ]);
        }
        return view('dashboard.site-settings',compact('definitions','saved','group'));
    }

    public function update(Request $request,string $group): RedirectResponse
    {
        abort_unless(in_array($group,['appearance','system','identity','seo'],true),404);
        $data=$request->validate(['key'=>['required','string',Rule::in(array_keys(SiteSetting::DEFINITIONS))]]);
        $key=$data['key'];
        $definition=SiteSetting::DEFINITIONS[$key];
        abort_unless($definition['group']===$group,403);

        $rule=match($definition['type']){
            'bool'=>['required','boolean'],
            'select'=>['required','string',Rule::in($definition['options'])],
            'email'=>['nullable','email','max:'.$definition['max']],
            'url'=>['nullable','url','starts_with:https://','max:'.$definition['max']],
            'optional_text'=>['nullable','string','max:'.$definition['max']],
            'textarea'=>['nullable','string','max:'.$definition['max']],
            default=>['required','string','min:3','max:'.$definition['max']],
        };
        if ($key === 'seo.facebook_app_id') {
            $rule=['nullable','string','regex:/\A[0-9]{1,32}\z/'];
        }
        $values=$request->validate(['value'=>$rule]);
        $value=(string)($values['value']??'');
        if ($key === 'site.default_locale') {
            abort_unless(in_array($value,SiteLanguage::activeCodes(),true),422,
                'Enable this language in Language Manager first.');
        }
        SiteSetting::query()->updateOrCreate(['key'=>$key],['value'=>$value,'updated_by'=>$request->user()->id]);
        AuditEvent::record('site.setting.changed',$request->user(),$request);
        return back()->with('status',$definition['label'].' updated.');
    }
}
