<?php
namespace App\Support\SocialMedia;

use App\Models\{SocialMediaPage,SocialMediaPost,SocialMediaPublication,User};
use Illuminate\Support\Facades\DB;
use Throwable;

final class PublicationWorker
{
    public function __construct(private PublicationBatch $batch,private ProviderPublisher $provider,private VideoPublisher $video){}
    public function runOne(): string
    {
        if(config('social_media.enabled')!==true||config('social_media.live_publishing_enabled')!==true)return 'disabled';
        // A process death after claim can never cause a second public request.
        $stale=SocialMediaPublication::where('status','publishing')->where('claimed_at','<',now()->subMinutes(30))->first();
        if($stale){
            SocialMediaPublication::whereKey($stale->id)->where('status','publishing')->where('claimed_at','<',now()->subMinutes(30))->update(['status'=>'unconfirmed','result_code'=>'interrupted_publication']);
            $this->batch->refresh($stale->post_id);
            return 'unconfirmed';
        }
        $id=SocialMediaPublication::whereIn('status',['scheduled','processing'])->where('scheduled_at','<=',now())->where(fn($q)=>$q->where('status','scheduled')->orWhere('updated_at','<=',now()->subMinute()))->when(config('social_media.scheduled_publishing_enabled')!==true,fn($q)=>$q->where('mode','now'))->orderBy('scheduled_at')->orderBy('id')->value('id');
        if(!$id)return 'idle';
        $claim=DB::transaction(function()use($id){
            $candidate=SocialMediaPublication::findOrFail($id);
            $post=SocialMediaPost::lockForUpdate()->findOrFail($candidate->post_id);
            $row=SocialMediaPublication::lockForUpdate()->findOrFail($id);
            if(!in_array($row->status,['scheduled','processing'],true)||($row->status==='scheduled'&&$row->claimed_at)||$row->scheduled_at->gt(now())||($row->mode==='scheduled'&&config('social_media.scheduled_publishing_enabled')!==true))return null;
            $page=SocialMediaPage::connected()->whereKey($row->page_id)->lockForUpdate()->first();
            if(!$page||($page->provider===SocialMediaPage::TELEGRAM_PROVIDER&&($row->status==='processing'||$this->batch->telegramRejection($post,$row->mode,($row->processing_state['telegram_format']??null)==='separate')!==null))||($page->provider===SocialMediaPage::MEMBER_PROVIDER&&(($row->status==='processing'&&(($row->processing_state['stage']??null)!=='linkedin_wait'||!$post->attachments()->where('mime','video/mp4')->exists()))||!$this->batch->memberAllowed($post,$page,(int)$row->approved_by,$row->mode)))||!$this->batch->allowed(User::find($row->approved_by))||!$this->batch->allowed(User::find($page->connected_by))||!hash_equals($row->approval_hash,$this->batch->rowFingerprint($post,$row))||!app(PostLinkShortener::class)->readyForPublication($post,true)){
                // A Facebook video may already be public after its upload. Never mark it
                // definitely failed or invite a retry when authorization changes mid-processing.
                $uncertain=$row->status==='processing'&&($row->processing_state['stage']??null)==='facebook_wait';
                $row->update(['status'=>$uncertain?'unconfirmed':'failed','result_code'=>'approval_or_permission_changed']);
                return [$row,$post,null,false];
            }
            $wasProcessing=$row->status==='processing';
            if($wasProcessing&&$row->updated_at->gt(now()->subMinute()))return null;
            $row->update(['status'=>'publishing','claimed_at'=>now()]);
            return [$row,$post,$page,$wasProcessing];
        },3);
        if(!$claim)return 'idle';
        [$row,$post,$page,$wasProcessing]=$claim;
        if(!$page){$this->batch->refresh($post->id);return $row->status;}
        try{
            if($wasProcessing)$result=$this->video->advance($post,$page,$row);
            elseif($post->attachments()->where('mime','video/mp4')->exists())$result=$this->video->start($post,$page,$row);
            elseif($page->provider===SocialMediaPage::TELEGRAM_PROVIDER&&($row->processing_state['telegram_format']??null)==='separate')$result=$this->provider->publish($post,$page,$row);
            else $result=$this->provider->publish($post,$page);
        }catch(Throwable){
            // Never expose exception text, request URL, credentials or provider payload.
            $result=['status'=>'unconfirmed','code'=>'request_interrupted'];
        }
        DB::transaction(function()use($row,$result){
            $locked=SocialMediaPublication::lockForUpdate()->findOrFail($row->id);
            if($locked->status!=='publishing')return;
            $locked->update(['status'=>$result['status'],'provider_post_id'=>$result['id']??$locked->provider_post_id,'provider_video_id'=>$result['video_id']??$locked->provider_video_id,'processing_state'=>$result['state']??$locked->processing_state,'result_code'=>$result['code'],'published_at'=>$result['status']==='published'?now():null]);
        });
        $this->batch->refresh($post->id);
        return $result['status'];
    }
}
