<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\SiteSetting;
use App\Support\FooterBackground;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class FooterBackgroundController extends Controller
{
    public function index(Request $request,FooterBackground $footer)
    {
        $theme=$request->query('theme','light');
        abort_unless(in_array($theme,FooterBackground::THEMES,true),404);
        $draft=$footer->read($theme,'draft');
        $live=$footer->live($theme);
        $search=trim((string)$request->query('media_q',''));
        $assets=$footer->library()->when($search!=='',fn($q)=>$q->where(fn($q)=>$q->where('original_name','like','%'.mb_substr($search,0,100).'%')->orWhere('public_id',$search)))
            ->latest()->limit(50)->get();
        $selected=$footer->library()->whereIn('id',array_filter([$draft['desktop_id'],$draft['mobile_id']]))->get();
        $assets=$selected->concat($assets)->unique('id')->values();
        return view('dashboard.footer-background',compact('footer','theme','draft','live','assets','search'));
    }

    public function save(Request $request,FooterBackground $footer,string $theme)
    {
        $settings=$footer->clean($request->all(),$theme);
        if($settings['type']==='image')$request->validate(['confirm'=>'accepted']);
        $live=$footer->publishable($settings);
        DB::transaction(function()use($footer,$theme,$settings,$live,$request){
            foreach(['draft'=>$settings,'live'=>$live] as $stage=>$value){
                SiteSetting::query()->updateOrCreate(['key'=>$footer->key($theme,$stage)],['value'=>json_encode($value,JSON_THROW_ON_ERROR),'updated_by'=>$request->user()->id]);
            }
            AuditEvent::record('site.setting.changed',$request->user(),$request);
        });
        return redirect()->route('dashboard.footer-background.index',['theme'=>$theme])->with('status',ucfirst($theme).' footer background saved live.');
    }

    public function reset(Request $request,FooterBackground $footer,string $theme)
    {
        DB::transaction(function()use($footer,$theme,$request){
            SiteSetting::query()->updateOrCreate(['key'=>$footer->key($theme,'draft')],['value'=>json_encode($footer->defaults($theme),JSON_THROW_ON_ERROR),'updated_by'=>$request->user()->id]);
            AuditEvent::record('site.setting.changed',$request->user(),$request);
        });
        return redirect()->route('dashboard.footer-background.index',['theme'=>$theme])->with('status','Defaults restored in editor. Select Save Live to apply.');
    }

    public function image(FooterBackground $footer,string $theme,string $device,string $hash)
    {
        $live=$footer->live($theme);
        abort_unless($live&&$live['type']==='image'&&hash_equals((string)($live[$device.'_hash']??''),$hash),404);
        $path=$footer->snapshotPath($hash);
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
