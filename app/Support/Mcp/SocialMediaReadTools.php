<?php

namespace App\Support\Mcp;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\UserManagementAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Unregistered Phase 7A read adapter. No write or provider calls. */
final class SocialMediaReadTools
{
    private const PROVIDERS=['facebook','linkedin','linkedin_member'];

    public function call(string $name,array $args,User $owner,bool $mayRead): array
    {
        $owner=User::query()->find($owner->id);
        if(config('social_media.enabled')!==true || !$mayRead || !$owner || $owner->role!=='super_admin'
            || !UserManagementAccess::allows($owner,'social_media_manager')){
            throw ValidationException::withMessages(['access'=>'Social media MCP reads are unavailable.']);
        }
        if(!in_array($name,SocialMediaToolContracts::READ,true)){
            throw ValidationException::withMessages(['name'=>'Unsupported social media read tool.']);
        }
        $rules=match($name){
            'bambodia_social_destinations_list'=>['provider'=>'sometimes|string|in:facebook,linkedin,linkedin_member','limit'=>'sometimes|integer|min:1|max:50','page'=>'sometimes|integer|min:1|max:1000'],
            'bambodia_social_posts_list'=>['status'=>'sometimes|string|in:'.implode(',',array_keys(SocialMediaPost::STATUSES)),'limit'=>'sometimes|integer|min:1|max:50','page'=>'sometimes|integer|min:1|max:1000'],
            'bambodia_social_post_get'=>['post_id'=>'required|integer|min:1'],
        };
        if(array_diff(array_keys($args),array_keys($rules)))throw ValidationException::withMessages(['arguments'=>'Unsupported arguments.']);
        $v=Validator::make($args,$rules)->validate();
        $limit=(int)($v['limit']??20);$page=(int)($v['page']??1);
        if($name==='bambodia_social_destinations_list'){
            $q=$this->visible($owner)->whereNotNull('access_token')->whereNotNull('verified_at')->whereNull('disconnected_at')
                ->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()));
            if(isset($v['provider']))$q->where('provider',$v['provider']);
            // Exclude connections whose owner no longer holds native publication authority.
            // Filter before pagination, using the existing permission policy.
            $connectors=$q->clone()->distinct()->pluck('connected_by');
            $authorized=[];
            foreach($connectors->chunk(100) as $chunk){
                foreach(User::query()->whereIn('id',$chunk->all())->get() as $connector){
                    if(UserManagementAccess::allows($connector,'social_media_manager')&&UserManagementAccess::allows($connector,'social_media_publish'))$authorized[]=$connector->id;
                }
            }
            $q->whereIn('connected_by',$authorized);
            $rows=$q->orderBy('id')->paginate($limit,['id','name','provider','verified_at','expires_at','token_expiry_verified'],'page',$page);
            return ['items'=>$rows->getCollection()->map(fn($p)=>$this->destination($p))->all(),'page'=>$page,'has_more'=>$rows->hasMorePages()];
        }
        $q=SocialMediaPost::query()->where('created_by',$owner->id);
        if($name==='bambodia_social_post_get'){
            $p=$q->find($v['post_id']);
            if(!$p)throw ValidationException::withMessages(['post_id'=>'Post unavailable.']);
            return $this->post($p,$owner,true);
        }
        if(isset($v['status']))$q->where('status',$v['status']);
        $rows=$q->orderByDesc('id')->paginate($limit,['*'],'page',$page);
        return ['items'=>$rows->getCollection()->map(fn($p)=>$this->post($p,$owner,false))->all(),'page'=>$page,'has_more'=>$rows->hasMorePages()];
    }

    private function visible(User $owner)
    {
        return SocialMediaPage::query()->visibleTo($owner->id)->whereIn('provider',self::PROVIDERS);
    }

    private function destination(SocialMediaPage $p): array
    {
        return ['id'=>$p->id,'name'=>$p->name,'provider'=>$p->provider,'verified_at'=>$p->verified_at?->toIso8601String(),
            'expires_at'=>$p->expires_at?->toIso8601String(),'token_expiry_verified'=>(bool)$p->token_expiry_verified];
    }

    private function post(SocialMediaPost $p,User $owner,bool $detail): array
    {
        $pages=$this->visible($owner)->whereIn('id',$p->page_ids??[])->orderBy('id')
            ->get(['id','name','provider','verified_at','expires_at','token_expiry_verified']);
        $ids=$pages->pluck('id');
        $rows=$p->publications()->whereIn('page_id',$ids)->orderBy('id')
            ->get(['id','page_id','status','mode','scheduled_at','published_at']);
        $out=['post_id'=>$p->id,'version'=>$p->version,'status'=>$p->status,'body'=>$detail?$p->body:mb_substr($p->body,0,240),
            'destinations'=>$pages->map(fn($page)=>$this->destination($page))->all(),
            'publications'=>$rows->map(fn($row)=>['id'=>$row->id,'destination_id'=>$row->page_id,'status'=>$row->status,'mode'=>$row->mode,'scheduled_at'=>$row->scheduled_at?->toIso8601String(),'published_at'=>$row->published_at?->toIso8601String()])->all()];
        if($detail)$out['attachments']=$p->attachments()->orderBy('position')->get(['id','mime','bytes','position'])->map(fn($a)=>['id'=>$a->id,'mime'=>$a->mime,'bytes'=>$a->bytes,'position'=>$a->position])->all();
        return $out;
    }
}
