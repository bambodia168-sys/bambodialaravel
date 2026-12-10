<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MediaLibraryController;
use App\Models\AuditEvent;
use App\Models\SiteSetting;
use App\Support\HomepageCampaign;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class HomepageCampaignController extends Controller
{
    public function index(Request $request,HomepageCampaign $campaign)
    {
        $draft=$campaign->draft();
        $search=mb_substr(trim((string)$request->query('media_q','')),0,100);
        $selected=$campaign->orderedAssets(array_values(array_unique(array_merge($draft['video_ids'],HomepageCampaign::DEFAULT_IDS))));
        $assets=$selected->concat($campaign->library()->when($search!=='',fn($q)=>$q->where(fn($q)=>$q->where('original_name','like','%'.$search.'%')->orWhere('public_id',$search)))->latest()->limit(100)->get())->unique('id')->values();
        return view('dashboard.homepage-campaign',compact('campaign','draft','assets','search'));
    }

    public function save(Request $request,HomepageCampaign $campaign)
    {
        $settings=$campaign->clean($request->all());
        if($settings['enabled']){
            $request->validate(['confirm'=>'accepted']);
            $campaign->validatePublication($settings);
            foreach($campaign->orderedAssets($settings['video_ids']) as $asset){
                try{$exists=Storage::disk($asset->storage_disk?:'local')->exists($asset->storage_path);}
                catch(\Throwable){$exists=false;}
                if(!$exists)throw ValidationException::withMessages(['video_ids'=>'A selected video is unavailable in Media Library storage.']);
            }
        }
        DB::transaction(function()use($campaign,$settings,$request){
            foreach(['draft','live'] as $stage){
                SiteSetting::query()->updateOrCreate(['key'=>$campaign->key($stage)],['value'=>json_encode($settings,JSON_THROW_ON_ERROR),'updated_by'=>$request->user()->id]);
            }
            AuditEvent::record('site.setting.changed',$request->user(),$request);
        });
        return redirect()->route('dashboard.homepage-campaign.index')->with('status',$settings['enabled']?'Homepage campaign saved live.':'Campaign disabled. Existing homepage sections restored.');
    }

    public function reset(Request $request,HomepageCampaign $campaign)
    {
        DB::transaction(function()use($campaign,$request){
            SiteSetting::query()->updateOrCreate(['key'=>$campaign->key('draft')],['value'=>json_encode($campaign->defaults(),JSON_THROW_ON_ERROR),'updated_by'=>$request->user()->id]);
            AuditEvent::record('site.setting.changed',$request->user(),$request);
        });
        return redirect()->route('dashboard.homepage-campaign.index')->with('status','Defaults restored in editor. Select Save Live to apply.');
    }

    public function video(Request $request,HomepageCampaign $campaign,string $publicId): Response
    {
        $published=$campaign->published();
        abort_unless($published,404);
        $asset=$published['assets']->first(fn($asset)=>(string)$asset->public_id===$publicId);
        abort_unless($asset,404);
        return MediaLibraryController::servePreview($request,$asset);
    }
}
