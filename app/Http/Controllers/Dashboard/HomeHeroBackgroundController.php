<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\SiteSetting;
use App\Support\HomeHeroBackground;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class HomeHeroBackgroundController extends Controller
{
    public function index(Request $request,HomeHeroBackground $hero)
    {
        $theme=$request->query('theme','light');
        abort_unless(in_array($theme,HomeHeroBackground::THEMES,true),404);
        $draft=$hero->read($theme,'draft');
        $live=$hero->read($theme,'live');
        $search=trim((string)$request->query('media_q',''));
        $assets=$hero->library()->when($search!=='',fn($q)=>$q->where(fn($q)=>$q->where('original_name','like','%'.mb_substr($search,0,100).'%')->orWhere('public_id',$search)))
            ->latest()->limit(50)->get();
        $selected=$hero->library()->whereIn('id',array_filter([$draft['desktop_id'],$draft['mobile_id']]))->get();
        $assets=$selected->concat($assets)->unique('id')->values();
        return view('dashboard.hero-background',compact('hero','theme','draft','live','assets','search'));
    }

    public function save(Request $request,HomeHeroBackground $hero,string $theme)
    {
        $settings=$hero->clean($request->all(),$theme);
        $request->validate(['intent'=>'nullable|in:save_live']);
        $hero->validateSources($settings);
        if($request->input('intent')==='save_live'){
            // One explicit action: optimize first, then update both records
            // atomically. Legacy draft and publish routes remain compatible.
            if($settings['type']==='image')$request->validate(['confirm'=>'accepted']);
            $live=$hero->publishable($settings);
            DB::transaction(function()use($hero,$theme,$settings,$live,$request){
                foreach(['draft'=>$settings,'live'=>$live] as $stage=>$value){
                    SiteSetting::query()->updateOrCreate(['key'=>$hero->key($theme,$stage)],['value'=>json_encode($value,JSON_THROW_ON_ERROR),'updated_by'=>$request->user()->id]);
                }
                AuditEvent::record('site.setting.changed',$request->user(),$request);
            });
            return redirect()->route('dashboard.hero-background.index',['theme'=>$theme])->with('status',ucfirst($theme).' hero background saved live.');
        }
        DB::transaction(function()use($hero,$theme,$settings,$request){
            SiteSetting::query()->updateOrCreate(['key'=>$hero->key($theme,'draft')],['value'=>json_encode($settings,JSON_THROW_ON_ERROR),'updated_by'=>$request->user()->id]);
            AuditEvent::record('site.setting.changed',$request->user(),$request);
        });
        return redirect()->route('dashboard.hero-background.index',['theme'=>$theme])->with('status','Hero background draft saved. Public homepage unchanged.');
    }

    public function reset(Request $request,HomeHeroBackground $hero,string $theme)
    {
        DB::transaction(function()use($hero,$theme,$request){
            SiteSetting::query()->updateOrCreate(['key'=>$hero->key($theme,'draft')],['value'=>json_encode($hero->defaults($theme),JSON_THROW_ON_ERROR),'updated_by'=>$request->user()->id]);
            AuditEvent::record('site.setting.changed',$request->user(),$request);
        });
        return redirect()->route('dashboard.hero-background.index',['theme'=>$theme])->with('status','Defaults restored in editor. Select Save Live to apply.');
    }

    public function publish(Request $request,HomeHeroBackground $hero,string $theme)
    {
        $data=$request->validate(['revision'=>['required','regex:/\A[a-f0-9]{64}\z/'],'confirm'=>'accepted']);
        $draft=$hero->read($theme,'draft');
        abort_unless(hash_equals($hero->revision($draft),$data['revision']),409,'Draft changed. Review the latest saved settings.');
        // Perform potentially slow image conversion outside the database transaction.
        $settings=$hero->publishable($draft);
        DB::transaction(function()use($hero,$theme,$data,$settings,$request){
            $row=SiteSetting::query()->whereKey($hero->key($theme,'draft'))->lockForUpdate()->first();
            abort_unless($row&&hash_equals($hero->revision($hero->read($theme,'draft')),$data['revision']),409,'Save and review the current draft before publishing.');
            SiteSetting::query()->updateOrCreate(['key'=>$hero->key($theme,'live')],['value'=>json_encode($settings,JSON_THROW_ON_ERROR),'updated_by'=>$request->user()->id]);
            AuditEvent::record('site.setting.changed',$request->user(),$request);
        });
        return redirect()->route('dashboard.hero-background.index',['theme'=>$theme])->with('status','Hero background is now live.');
    }

    public function image(HomeHeroBackground $hero,string $theme,string $device,string $hash)
    {
        $live=$hero->read($theme,'live');
        abort_unless($live['type']==='image'&&hash_equals((string)($live[$device.'_hash']??''),$hash),404);
        $path=$hero->snapshotPath($hash);
        abort_unless(Storage::disk('local')->exists($path),404);
        $response=response()->file(Storage::disk('local')->path($path),[
            'Content-Type'=>'image/webp','X-Content-Type-Options'=>'nosniff',
            'Cross-Origin-Resource-Policy'=>'same-origin',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control','private, no-store, max-age=0');
        return $response;
    }
}
