<?php
namespace App\Support\Mcp;

use App\Models\{AuditEvent,MediaAsset,SocialMediaAttachment,SocialMediaPage,SocialMediaPost,User};
use App\Support\SocialMedia\PostLinkShortener;
use App\Support\UserManagementAccess;
use Illuminate\Support\Facades\{DB,Storage,Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Draft-only, unregistered Phase 7B service. */
final class SocialMediaDraftTools
{
    public const TOOLS=['bambodia_social_draft_create','bambodia_social_draft_update'];

    private function reject(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function authorize(?User $actor,bool $mayWrite): void
    {
        if(!$mayWrite || config('social_media.enabled')!==true || config('mcp_social.draft_enabled')!==true
            || !$actor || $actor->role!=='super_admin' || !UserManagementAccess::allows($actor,'social_media_manager')){
            $this->reject('access','Social media MCP draft writes are unavailable.');
        }
    }

    public function call(string $name,array $args,User $owner,bool $mayWrite): array
    {
        $this->authorize($owner,$mayWrite);
        if(!in_array($name,self::TOOLS,true))$this->reject('name','Unsupported draft tool.');
        $update=$name===self::TOOLS[1];
        $rules=['body'=>'required|string|max:3000','destination_ids'=>'sometimes|array|list|max:30',
            'destination_ids.*'=>'required|integer|min:1|distinct','media_public_ids'=>'sometimes|array|list|max:4',
            'media_public_ids.*'=>['required','string','regex:/^[0-9]{9}$/D','distinct'],
            'idempotency_key'=>['required','string','regex:/^[A-Za-z0-9_-]{16,128}$/D']];
        if($update)$rules+=['post_id'=>'required|integer|min:1','version'=>'required|integer|min:1'];
        $allowed=array_filter(array_keys($rules),fn($k)=>!str_contains($k,'.'));
        if(array_diff(array_keys($args),$allowed))$this->reject('arguments','Unsupported arguments.');
        $v=Validator::make($args,$rules)->validate();
        $body=trim($v['body']);
        if($body==='')$this->reject('body','Write post content.');
        $payload=['body'=>$body];
        if($update)$payload+=['post_id'=>(int)$v['post_id'],'version'=>(int)$v['version']];
        if(array_key_exists('destination_ids',$v)){
            $ids=array_map('intval',$v['destination_ids']);sort($ids,SORT_NUMERIC);
            $payload['destination_ids']=$ids;
        }
        if(array_key_exists('media_public_ids',$v))$payload['media_public_ids']=$v['media_public_ids'];
        $hash=hash('sha256',json_encode([$name,$payload],JSON_THROW_ON_ERROR));
        $key=hash('sha256',$v['idempotency_key']);
        $snapshots=[];
        try{
            return DB::transaction(function()use($owner,$mayWrite,$update,$payload,$body,$key,$hash,&$snapshots){
                $actor=User::query()->lockForUpdate()->find($owner->id);
                $this->authorize($actor,$mayWrite);
                $ledger=DB::table('mcp_social_draft_operations');
                $prior=(clone $ledger)->where('actor_id',$actor->id)->where('key_hash',$key)->first();
                if($prior){
                    if(!hash_equals($prior->request_hash,$hash))$this->reject('idempotency_key','Key already used for another request.');
                    return json_decode($prior->receipt,true,512,JSON_THROW_ON_ERROR)+['replayed'=>true];
                }
                $post=null;
                if($update){
                    $post=SocialMediaPost::query()->where('created_by',$actor->id)->lockForUpdate()->find($payload['post_id']);
                    if(!$post||$post->status!=='draft'||$post->publications()->exists()||$post->version!==$payload['version'])
                        $this->reject('version','Only an owned unchanged unpublished draft may be edited.');
                }
                $ids=$payload['destination_ids']??($post?->page_ids??[]);
                $pages=SocialMediaPage::connected()->visibleTo($actor->id)->whereIn('provider',['facebook','linkedin','linkedin_member'])
                    ->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get(['id','connected_by']);
                if($pages->count()!==count($ids))$this->reject('destination_ids','Select available connected Facebook or LinkedIn destinations.');
                foreach($pages as $page){
                    $connector=User::find($page->connected_by);
                    if(!$connector||!UserManagementAccess::allows($connector,'social_media_publish')||!UserManagementAccess::allows($connector,'social_media_manager'))
                        $this->reject('destination_ids','Destination authorization must be renewed.');
                }
                $attributes=['body'=>$body,'page_ids'=>$ids]+app(PostLinkShortener::class)->draftAttributes($actor,$body,$post,null,'save');
                if($post)$post->update($attributes+['version'=>$post->version+1]);
                else $post=SocialMediaPost::create($attributes+['created_by'=>$actor->id,'status'=>'draft','version'=>1]);
                if(array_key_exists('media_public_ids',$payload))$this->replaceMedia($post,$payload['media_public_ids'],$actor,$snapshots);
                AuditEvent::record($update?'social_media.draft.updated':'social_media.draft.created',$actor);
                $receipt=['post_id'=>$post->id,'version'=>$post->version,'status'=>'draft','destination_ids'=>$ids,
                    'attachment_count'=>$post->attachments()->count(),'scheduled'=>false];
                $ledger->insert(['actor_id'=>$actor->id,'key_hash'=>$key,'request_hash'=>$hash,
                    'receipt'=>json_encode($receipt,JSON_THROW_ON_ERROR),'created_at'=>now()]);
                return $receipt+['replayed'=>false];
            },1);
        }catch(\Throwable $e){
            foreach($snapshots as $path){
                try{if(!SocialMediaAttachment::query()->where('path',$path)->exists())Storage::disk('local')->delete($path);}
                catch(\Throwable){/* Retain on uncertain commit state. */}
            }
            throw $e;
        }
    }

    private function replaceMedia(SocialMediaPost $post,array $ids,User $actor,array &$snapshots): void
    {
        $assets=MediaAsset::query()->whereIn('public_id',$ids)->where('review_status','approved')
            ->whereIn('mime_type',['image/jpeg','image/png','video/mp4'])
            ->whereIn('rights_basis',['owned','licensed'])->whereNotNull('rights_holder')
            ->whereHas('owner',fn($q)=>$q->whereIn('role',['admin','super_admin'])->where('account_status','active'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('public_id');
        if($assets->count()!==count($ids))$this->reject('media_public_ids','Use approved rights-cleared site-managed assets.');
        if($assets->contains('mime_type','video/mp4')&&count($ids)!==1)$this->reject('media_public_ids','Use four photos or one MP4, not both.');
        if($post->attachments()->exists()){
            $post->attachments()->delete();
            AuditEvent::record('social_media.attachment.removed',$actor);
        }
        foreach($ids as $i=>$id){
            $asset=$assets->get($id);
            if(trim((string)$asset->rights_holder)==='')$this->reject('media_public_ids','Media rights holder is required.');
            $disk=$asset->storage_disk?:'local';
            if(!in_array($disk,['local','r2'],true))$this->reject('media_public_ids','Unsupported storage.');
            $temp=tmpfile();
            if(!is_resource($temp))$this->reject('media_public_ids','Private storage unavailable.');
            try{
                $max=$asset->mime_type==='video/mp4'?max(1,min(512000,(int)config('social_media.video_max_kb',102400)))*1024:5*1024*1024;
                $input=Storage::disk($disk)->readStream($asset->storage_path);
                if(!is_resource($input))$this->reject('media_public_ids','Media cannot be read.');
                try{$size=stream_copy_to_stream($input,$temp,$max+1);}finally{fclose($input);}
                if(!$size||$size>$max||$size!==(int)$asset->bytes)$this->reject('media_public_ids','Invalid or changed stored media size.');
                $local=stream_get_meta_data($temp)['uri'];
                $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($local);
                if($mime!==$asset->mime_type)$this->reject('media_public_ids','Stored media type changed.');
                if($mime==='video/mp4'){
                    rewind($temp);$header=fread($temp,12);
                    if(strlen($header)<12||substr($header,4,4)!=='ftyp')$this->reject('media_public_ids','Invalid MP4.');
                }else{
                    $d=@getimagesize($local);
                    if(!$d||$d['mime']!==$mime||$d[0]<1||$d[1]<1||$d[0]>8192||$d[1]>8192||$d[0]*$d[1]>36000000)$this->reject('media_public_ids','Invalid photo dimensions.');
                }
                $hash=hash_file('sha256',$local);
                $path='social-media/snapshots/'.Str::uuid();
                $snapshots[]=$path;
                rewind($temp);
                if(!Storage::disk('local')->put($path,$temp,['visibility'=>'private']))$this->reject('media_public_ids','Unable to save private media.');
                $post->attachments()->create(['media_asset_id'=>$asset->id,'disk'=>'local','path'=>$path,'mime'=>$mime,'bytes'=>$size,'sha256'=>$hash,'position'=>$i+1]);
                AuditEvent::record('social_media.attachment.added',$actor);
            }finally{fclose($temp);}
        }
    }
}
