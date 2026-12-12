<?php
namespace App\Support\Mcp;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\SocialMedia\{PublicationBatch,PostLinkShortener};
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\ValidationException;

/** Isolated, unregistered schedule preview. No provider calls or publication writes. */
final class SocialMediaSchedulePreview
{
    private function reject(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    public function preview(array $args,User $actor,bool $mayRead): array
    {
        return DB::transaction(function()use($args,$actor,$mayRead){
            $fresh=User::query()->find($actor->id);
            if(!$fresh||!$mayRead)$this->reject('access','Schedule preview is unavailable.');
            return $this->build($args,$fresh,$mayRead,false);
        });
    }

    /** Approval service uses locks in its enclosing transaction; no write here. */
    public function build(array $args,User $actor,bool $mayRead,bool $lock): array
    {
        if(array_key_exists('change',$args)){
            if(array_keys($args)!==['change']||!is_array($args['change']))$this->reject('arguments','Provide only a change object or only schedule items.');
            return app(SocialMediaScheduleChangeTools::class)->build($args['change'],$actor,$mayRead,$lock);
        }
        $batch=app(PublicationBatch::class);
        if(!$mayRead||config('mcp_social.preview_enabled')!==true||config('social_media.enabled')!==true
            ||config('social_media.live_publishing_enabled')!==true||config('social_media.scheduled_publishing_enabled')!==true
            ||$actor->role!=='super_admin'||!$batch->allowed($actor))
            $this->reject('access','Schedule preview is unavailable.');
        if(array_diff(array_keys($args),['items']))$this->reject('arguments','Unsupported arguments.');
        $items=Validator::make($args,['items'=>'required|array|list|min:1|max:30',
            'items.*'=>'required|array:post_id,version,scheduled_at',
            'items.*.post_id'=>'required|integer|min:1|distinct',
            'items.*.version'=>'required|integer|min:1',
            'items.*.scheduled_at'=>['required','string','regex:/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D']])->validate()['items'];
        usort($items,fn($a,$b)=>(int)$a['post_id']<=>(int)$b['post_id']);
        $result=[];$binding=[];
        foreach($items as $item){
            $q=SocialMediaPost::query()->where('created_by',$actor->id);
            if($lock)$q->lockForUpdate();
            $post=$q->find((int)$item['post_id']);
            if(!$post||$post->status!=='draft'||$post->version!==(int)$item['version']||$post->publications()->exists())
                $this->reject('items','Use unchanged owned unpublished drafts.');
            $ids=$post->page_ids??[];
            if(count($ids)<1||count($ids)>30||count(array_unique($ids))!==count($ids))
                $this->reject('items','Select valid destinations.');
            $q=SocialMediaPage::connected()->visibleTo($actor->id)->whereIn('provider',['facebook','linkedin','linkedin_member'])->whereIn('id',$ids)->orderBy('id');
            if($lock)$q->lockForUpdate();
            $pages=$q->get();
            if($pages->count()!==count($ids))$this->reject('items','A destination is unavailable or unsupported.');
            $due=$batch->due('scheduled',$item['scheduled_at']);
            foreach($pages as $page){
                if(!$batch->allowed(User::find($page->connected_by))||($page->expires_at!==null&&$page->expires_at->lte($due)))
                    $this->reject('items','A destination requires renewed authorization.');
                if($page->provider===SocialMediaPage::MEMBER_PROVIDER&&!$batch->memberAllowed($post,$page,$actor->id,'scheduled'))
                    $this->reject('items','LinkedIn profile does not allow this scheduled content.');
            }
            if(!app(PostLinkShortener::class)->readyForPublication($post,$lock))
                $this->reject('items','Saved short links are unavailable.');
            $media=$post->attachments()->orderBy('position')->get();
            if($media->count()>4||($media->contains('mime','video/mp4')&&($media->count()!==1||config('social_media.video_enabled')!==true)))
                $this->reject('items','Media is incompatible with publication settings.');
            if($media->contains(fn($m)=>!in_array($m->mime,['image/jpeg','image/png','video/mp4'],true)||(int)$m->bytes<1))
                $this->reject('items','Invalid saved attachment metadata.');
            $fingerprint=$batch->fingerprint($post);
            $binding[]=['post_id'=>$post->id,'version'=>$post->version,'scheduled_at'=>$due->toIso8601String(),'fingerprint'=>$fingerprint];
            $result[]=['post_id'=>$post->id,'version'=>$post->version,'scheduled_at_local'=>$item['scheduled_at'],
                'scheduled_at_utc'=>$due->toIso8601String(),'body'=>$post->publishingBody(),
                'destinations'=>$pages->map(fn($p)=>['id'=>$p->id,'name'=>$p->name,'provider'=>$p->provider])->values()->all(),
                'attachments'=>$media->map(fn($m)=>['id'=>$m->id,'mime'=>$m->mime,'bytes'=>$m->bytes])->all()];
        }
        $operation=count($items)===1?'schedule':'bulk_schedule';
        $digest=hash('sha256',json_encode(['v1',$actor->id,$operation,$binding],JSON_THROW_ON_ERROR));
        return ['operation'=>$operation,'timezone'=>'Asia/Phnom_Penh','items'=>$result,'preview_digest'=>$digest,
            'approved'=>false,'scheduled'=>false,'requires_dashboard_confirmation'=>true,
            'approval_url'=>route('dashboard.social-media.mcp.index'),
            'approval_items'=>array_map(fn($i)=>['post_id'=>(int)$i['post_id'],'version'=>(int)$i['version'],'scheduled_at'=>$i['scheduled_at']],$items),
            'note'=>'Preview checks saved metadata and authorization; media bytes and state must be revalidated before scheduling.'];
    }
}
