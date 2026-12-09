<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\{AuditEvent,SocialMediaPage,SocialMediaPost,SocialMediaPublication};
use App\Support\SocialMedia\{PublicationBatch,ProviderPublisher,VideoPublisher};
use Illuminate\Http\Request;
use Throwable;

final class SocialMediaPublicationController extends Controller
{
    public function confirm(Request $request,SocialMediaPost $post,PublicationBatch $batch)
    {
        $data=$request->validate(['fingerprint'=>'required|regex:/^[a-f0-9]{64}$/D','mode'=>'required|in:now,scheduled','telegram_format'=>'nullable|in:caption,separate','scheduled_at'=>'nullable|string|max:16','confirm'=>'accepted','password'=>'required|current_password']);
        $batch->confirm($request,$post,$data);
        return redirect()->route('dashboard.social-media.preview',$post)->with('status',$data['mode']==='scheduled'?'Post scheduled successfully.':'Confirmed for publication.');
    }
    public function reschedule(Request $request,SocialMediaPost $post,PublicationBatch $batch)
    {
        $data=$request->validate(['scheduled_at'=>'required|string|max:16','password'=>'required|current_password']);
        $batch->change($request,$post,false,$data['scheduled_at']);
        return back()->with('status','Publication rescheduled.');
    }
    public function cancel(Request $request,SocialMediaPost $post,PublicationBatch $batch)
    {
        $request->validate(['password'=>'required|current_password']);
        $batch->change($request,$post,true);
        return back()->with('status','Publication cancelled.');
    }
    public function check(Request $request,SocialMediaPost $post,SocialMediaPublication $publication,PublicationBatch $batch,ProviderPublisher $provider,VideoPublisher $video)
    {
        abort_unless(config('social_media.enabled')===true&&$publication->post_id===$post->id,404);
        abort_unless($batch->allowed($request->user()),403);
        $page=SocialMediaPage::connected()->visibleTo($request->user()->id)->whereNotIn('provider',[SocialMediaPage::MEMBER_PROVIDER,SocialMediaPage::TELEGRAM_PROVIDER])->find($publication->page_id);
        if(!$page||(!$publication->provider_post_id&&!$publication->provider_video_id))return back()->with('status','No verified provider identifier available. Do not resend an unconfirmed post.');
        try{$verified=$publication->provider_post_id?$provider->check($page,$publication->provider_post_id):$video->checkVideo($page,$publication->provider_video_id);}catch(Throwable){$verified=false;}
        if($verified)SocialMediaPublication::whereKey($publication->id)->where('status','unconfirmed')->update(['status'=>'published','published_at'=>now(),'result_code'=>'provider_verified']);
        $batch->refresh($post->id);
        AuditEvent::record('social_media.publication.checked',$request->user(),$request);
        return back()->with('status',$verified?'Provider confirms publication.':'Publication not confirmed. No post was resent.');
    }
}
