<?php
namespace App\Support\SocialMedia;

use App\Models\{AuditEvent,SocialMediaPage,SocialMediaPost,SocialMediaPublication,User};
use App\Support\UserManagementAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

final class PublicationBatch
{
    public function fingerprint(SocialMediaPost $post): string
    {
        $pages=SocialMediaPage::whereIn('id',$post->page_ids??[])->orderBy('id')->get(['id','provider','provider_page_id','name','connected_by','verified_at','disconnected_at','expires_at','updated_at']);
        $attachments=$post->attachments()->orderBy('position')->get(['id','mime','bytes','sha256','position']);
        $payload=[$post->id,$post->version,$post->body,$post->page_ids,$pages->toArray(),$attachments->map(fn($a)=>[$a->id,$a->mime,$a->bytes,$a->sha256,$a->position])->all()];
        // Legacy approval bytes must remain identical.
        if($post->publishing_body!==null)$payload[]=['shortened_content_v1'=>$post->publishingBody()];
        return hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR));
    }
    public function rowFingerprint(SocialMediaPost $post,SocialMediaPublication $row): string
    {
        $hash=$this->fingerprint($post);
        return ($row->processing_state['telegram_format']??null)==='separate'?hash('sha256',$hash.':telegram_separate_v1'):$hash;
    }
    public function allowed(?User $user): bool
    {
        return $user && UserManagementAccess::allows($user,'social_media_manager') && UserManagementAccess::allows($user,'social_media_publish');
    }
    public static function memberVideoMaxBytes(): int
    {
        // Leave multipart overhead below the accepted 50 MiB PHP POST limit.
        return min(45*1024, max(1,(int)config('social_media.video_max_kb')))*1024;
    }
    public function memberMediaRejection(SocialMediaPost $post): ?string
    {
        $items=$post->attachments()->get(['mime','bytes']);
        if($items->count()===1&&$items->first()->mime==='video/mp4'){
            if(config('social_media.video_enabled')!==true||config('social_media.linkedin_member_video_enabled')!==true)
                return 'LinkedIn profile video publishing is not enabled.';
            $bytes=(int)$items->first()->bytes;
            if($bytes<=0)return 'The saved MP4 has an invalid size.';
            if($bytes>self::memberVideoMaxBytes())
                return sprintf('The saved MP4 is %.2f MiB; LinkedIn profile videos may be at most %.2f MiB. Choose a smaller video.',$bytes/1048576,self::memberVideoMaxBytes()/1048576);
            return null;
        }
        return $items->count()<=1&&$items->every(fn($item)=>in_array($item->mime,['image/jpeg','image/png'],true))
            ?null:'LinkedIn profiles support text, one JPEG or PNG photo, or one MP4 without photos.';
    }
    public function memberMediaAllowed(SocialMediaPost $post): bool
    {
        return $this->memberMediaRejection($post)===null;
    }
    public function memberAllowed(SocialMediaPost $post,SocialMediaPage $page,int $actor,string $mode): bool
    {
        return config('social_media.linkedin_member_publishing_enabled')===true
            && $page->provider===SocialMediaPage::MEMBER_PROVIDER
            && (int)$page->connected_by===$actor
            && ($mode==='now'||($mode==='scheduled'&&config('social_media.scheduled_publishing_enabled')===true))
            && $page->expires_at!==null && $page->expires_at->isFuture()
            && $this->memberMediaAllowed($post);
    }
    public function telegramRejection(SocialMediaPost $post,string $mode='now',bool $separate=false): ?string
    {
        if(!app(TelegramListingPublisher::class)->composerAvailable())return 'Telegram composer publishing is disabled.';
        if($mode!=='now')return 'Telegram currently supports Publish now only. Remove Telegram to schedule other destinations.';
        $items=$post->attachments()->get(['mime','bytes']);
        if($items->count()>1||$items->contains(fn($item)=>!in_array($item->mime,['image/jpeg','image/png'],true)||(int)$item->bytes<1||(int)$item->bytes>5*1024*1024))return 'Telegram supports text or one JPEG/PNG photo in this composer.';
        $units=strlen(mb_convert_encoding($post->publishingBody(),'UTF-16LE','UTF-8'))/2;
        if($separate&&$items->count()!==1)return 'Separate Telegram photo and text requires one photo.';
        if($units<1||$units>($items->isEmpty()||$separate?4096:1024))return 'Shorten the saved text or choose separate Telegram photo and text (caption maximum 1024 characters).';
        return null;
    }

    public function due(string $mode,?string $value): Carbon
    {
        if($mode==='now')return now();
        abort_unless(config('social_media.scheduled_publishing_enabled')===true,409,'Automatic scheduling is disabled.');
        abort_unless(is_string($value)&&preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$value),422,'Choose a Cambodia publication time.');
        try{$date=Carbon::createFromFormat('!Y-m-d\TH:i',$value,'Asia/Phnom_Penh');}catch(\Throwable){abort(422,'Invalid publication time.');}
        abort_unless($date&&$date->format('Y-m-d\TH:i')===$value&&$date->gt(now())&&$date->lte(now()->addDays(90)),422,'Choose a time within the next 90 days.');
        return $date->utc();
    }
    public function confirm(Request $request,SocialMediaPost $post,array $data): void
    {
        abort_unless(config('social_media.enabled')===true && config('social_media.live_publishing_enabled')===true,409,'Live publishing is disabled.');
        abort_unless($this->allowed($request->user()),403);
        DB::transaction(function()use($request,$post,$data){
            $locked=SocialMediaPost::lockForUpdate()->findOrFail($post->id);
            abort_unless($locked->status==='draft'&&!$locked->publications()->exists(),409,'This draft was already confirmed.');
            $ids=$locked->page_ids??[];
            abort_unless(count($ids)>0&&count($ids)<=30,422,'Select destination Pages.');
            $pages=SocialMediaPage::connected()->visibleTo($request->user()->id)->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($pages->count()===count($ids),409,'A destination is no longer connected.');
            $separate=($data['telegram_format']??'caption')==='separate';
            abort_if($separate&&!$pages->contains('provider',SocialMediaPage::TELEGRAM_PROVIDER),422,'Select Telegram for separate photo and text.');
            if($pages->contains('provider',SocialMediaPage::TELEGRAM_PROVIDER)){
                $reason=$this->telegramRejection($locked,$data['mode'],$separate);
                abort_unless($reason===null,422,$reason??'Telegram unavailable.');
            }
            $due=$this->due($data['mode'],$data['scheduled_at']??null);
            foreach($pages->where('provider',SocialMediaPage::MEMBER_PROVIDER) as $member){
                abort_unless(config('social_media.linkedin_member_publishing_enabled')===true,409,'LinkedIn profile publishing requires separate provider acceptance.');
                abort_unless($this->memberAllowed($locked,$member,$request->user()->id,$data['mode']),422,$this->memberMediaRejection($locked)??'LinkedIn profile requires your own unexpired connection and an enabled publication mode.');
            }
            abort_unless(hash_equals($this->fingerprint($locked),$data['fingerprint']),409,'The saved content or destination changed. Review again.');
            abort_unless(app(PostLinkShortener::class)->readyForPublication($locked,true),409,'Saved short links are unavailable. Review the draft before publishing.');
            // Video stays independently disabled pending provider and runtime acceptance.
            if($locked->attachments()->where('mime','video/mp4')->exists()){
                abort_unless(config('social_media.video_enabled')===true,422,'Video publishing is not enabled yet.');
                abort_unless($locked->attachments()->count()===1,422,'Use one MP4 video without photos.');
            }
            foreach($pages as $page){
                abort_if($data['mode']==='scheduled'&&$page->expires_at!==null&&$page->expires_at->lte($due),422,'A destination token expires before the selected time. Choose an earlier time or reconnect and review again.');
                abort_unless($this->allowed(User::find($page->connected_by)),409,'Page connection authorization must be renewed.');
                $split=$separate&&$page->provider===SocialMediaPage::TELEGRAM_PROVIDER;
                $locked->publications()->create(['page_id'=>$page->id,'approved_by'=>$request->user()->id,'approval_hash'=>$split?hash('sha256',$data['fingerprint'].':telegram_separate_v1'):$data['fingerprint'],'status'=>'scheduled','mode'=>$data['mode'],'scheduled_at'=>$due]+($split?['processing_state'=>['telegram_format'=>'separate']]:[]));
            }
            $locked->update(['status'=>'scheduled']);
            AuditEvent::record('social_media.publication.confirmed',$request->user(),$request);
        },3);
    }
    public function refresh(int $postId): void
    {
        DB::transaction(function()use($postId){
            $post=SocialMediaPost::lockForUpdate()->findOrFail($postId);
            $states=$post->publications()->pluck('status')->unique()->all();
            if(!$states)return;
            $status=count($states)===1?$states[0]:(in_array('unconfirmed',$states,true)?'unconfirmed':(in_array('publishing',$states,true)?'publishing':(in_array('processing',$states,true)?'processing':(in_array('scheduled',$states,true)?'scheduled':(in_array('failed',$states,true)?'failed':'published')))));
            $post->update(['status'=>$status]);
        },3);
    }
    public function change(Request $request,SocialMediaPost $post,bool $cancel,?string $date=null): void
    {
        abort_unless(config('social_media.enabled')===true && $this->allowed($request->user()),403);
        DB::transaction(function()use($request,$post,$cancel,$date){
            $locked=SocialMediaPost::lockForUpdate()->findOrFail($post->id);
            $rows=$locked->publications()->orderBy('id')->lockForUpdate()->get();
            abort_unless($rows->isNotEmpty()&&$rows->every(fn($row)=>($row->status==='scheduled'&&$row->claimed_at===null)||($cancel&&$row->status==='processing'&&($row->processing_state['stage']??null)==='linkedin_wait')),409,'Only unclaimed batches may be changed.');
            $pages=SocialMediaPage::whereIn('id',$rows->pluck('page_id'))->orderBy('id')->lockForUpdate()->get();
            $members=$pages->where('provider',SocialMediaPage::MEMBER_PROVIDER);
            abort_if($members->contains(fn($member)=>(int)$member->connected_by!==$request->user()->id),403);
            if(!$cancel){
                abort_if($pages->contains('provider',SocialMediaPage::TELEGRAM_PROVIDER),422,'Telegram currently supports Publish now only.');
                abort_unless(config('social_media.live_publishing_enabled')===true,409,'Live publishing is disabled.');
                foreach($rows as $row)abort_unless($row->approved_by===$request->user()->id&&hash_equals($row->approval_hash,$this->fingerprint($locked)),409,'Original approval or destination changed.');
                abort_unless(app(PostLinkShortener::class)->readyForPublication($locked,true),409,'Saved short links are unavailable. Restore short-link availability before rescheduling.');
                $due=$this->due('scheduled',$date);
                abort_unless($pages->count()===$rows->count(),409,'A destination is unavailable.');
                foreach($pages as $page){
                    abort_unless($page->verified_at&&$page->disconnected_at===null&&$page->access_token&&$this->allowed(User::find($page->connected_by)),409,'Page connection authorization must be renewed.');
                    abort_if($page->expires_at!==null&&$page->expires_at->lte($due),422,'A destination token expires before the selected time. Choose an earlier time or reconnect and review again.');
                    if($page->provider===SocialMediaPage::MEMBER_PROVIDER)abort_unless($this->memberAllowed($locked,$page,$request->user()->id,'scheduled'),422,$this->memberMediaRejection($locked)??'LinkedIn profile requires your own unexpired connection and an enabled publication mode.');
                }
            }
            foreach($rows as $row)$row->update($cancel?['status'=>'cancelled']:['mode'=>'scheduled','scheduled_at'=>$due]);
            $locked->update(['status'=>$cancel?'cancelled':'scheduled']);
            AuditEvent::record($cancel?'social_media.publication.cancelled':'social_media.publication.rescheduled',$request->user(),$request);
        },3);
    }
}
