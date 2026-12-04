<?php
namespace App\Support\SocialMedia;

use App\Models\{SocialMediaPage,SocialMediaPost,SocialMediaPublication,User};
use Illuminate\Support\Facades\DB;
use Throwable;

final class PublicationWorker
{
    public function __construct(private PublicationBatch $batch,private ProviderPublisher $provider){}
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
        $id=SocialMediaPublication::where('status','scheduled')->where('scheduled_at','<=',now())->when(config('social_media.scheduled_publishing_enabled')!==true,fn($q)=>$q->where('mode','now'))->orderBy('scheduled_at')->orderBy('id')->value('id');
        if(!$id)return 'idle';
        $claim=DB::transaction(function()use($id){
            $candidate=SocialMediaPublication::findOrFail($id);
            $post=SocialMediaPost::lockForUpdate()->findOrFail($candidate->post_id);
            $row=SocialMediaPublication::lockForUpdate()->findOrFail($id);
            if($row->status!=='scheduled'||$row->claimed_at||$row->scheduled_at->gt(now())||($row->mode==='scheduled'&&config('social_media.scheduled_publishing_enabled')!==true))return null;
            $page=SocialMediaPage::connected()->whereKey($row->page_id)->lockForUpdate()->first();
            if(!$page||!$this->batch->allowed(User::find($row->approved_by))||!$this->batch->allowed(User::find($page->connected_by))||!hash_equals($row->approval_hash,$this->batch->fingerprint($post))){
                $row->update(['status'=>'failed','result_code'=>'approval_or_permission_changed']);
                return [$row,$post,null];
            }
            $row->update(['status'=>'publishing','claimed_at'=>now()]);
            return [$row,$post,$page];
        },3);
        if(!$claim)return 'idle';
        [$row,$post,$page]=$claim;
        if(!$page){$this->batch->refresh($post->id);return 'failed';}
        try{
            $result=$this->provider->publish($post,$page);
        }catch(Throwable){
            // Never expose exception text, request URL, credentials or provider payload.
            $result=['status'=>'unconfirmed','code'=>'request_interrupted'];
        }
        SocialMediaPublication::whereKey($row->id)->where('status','publishing')->update(['status'=>$result['status'],'provider_post_id'=>$result['id']??null,'result_code'=>$result['code'],'published_at'=>$result['status']==='published'?now():null]);
        $this->batch->refresh($post->id);
        return $result['status'];
    }
}
