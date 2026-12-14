<?php

namespace App\Support\Mcp;

/** Phase 7A contract catalogue only. Never register the whole catalogue for dispatch. */
final class SocialMediaToolContracts
{
    public const READ = ['bambodia_social_destinations_list','bambodia_social_posts_list','bambodia_social_post_get'];
    public const PREVIEW = ['bambodia_social_schedule_preview'];
    public const WRITE = ['bambodia_social_draft_create','bambodia_social_draft_update','bambodia_social_schedule','bambodia_social_bulk_schedule','bambodia_social_reschedule','bambodia_social_cancel_schedule'];

    public static function definitions(): array
    {
        $id=['type'=>'integer','minimum'=>1];
        $limit=['type'=>'integer','minimum'=>1,'maximum'=>50,'default'=>20];
        $page=['type'=>'integer','minimum'=>1,'maximum'=>1000,'default'=>1];
        $version=$id;
        $body=['type'=>'string','minLength'=>1,'maxLength'=>3000];
        $ids=['type'=>'array','items'=>$id,'uniqueItems'=>true,'maxItems'=>30];
        $media=['type'=>'array','items'=>['type'=>'string','pattern'=>'^[0-9]{9}$'],'uniqueItems'=>true,'maxItems'=>4,'description'=>'Approved Media Library public IDs in order. Up to four photos or one MP4. Omit on update to retain media; empty array clears attachments.'];
        $date=['type'=>'string','pattern'=>'^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$','description'=>'Future local publication time in Asia/Phnom_Penh (UTC+7).'];
        $approval=['type'=>'string','minLength'=>32,'maxLength'=>256,'description'=>'Opaque server-issued approval reference bound to actor, operation, content and time; never a password.'];
        $key=['type'=>'string','minLength'=>16,'maxLength'=>128,'pattern'=>'^[A-Za-z0-9_-]+$'];
        $item=self::schema(['post_id'=>$id,'version'=>$version,'scheduled_at'=>$date],['post_id','version','scheduled_at']);
        $items=['type'=>'array','minItems'=>1,'maxItems'=>30,'items'=>$item];
        $change=self::schema(['operation'=>['type'=>'string','enum'=>['reschedule','cancel_schedule']],'post_id'=>$id,'scheduled_at'=>$date],['operation','post_id']);
        $change['oneOf']=[['properties'=>['operation'=>['const'=>'reschedule']],'required'=>['scheduled_at']],['properties'=>['operation'=>['const'=>'cancel_schedule']],'not'=>['required'=>['scheduled_at']]]];
        $status=['type'=>'string','enum'=>array_keys(\App\Models\SocialMediaPost::STATUSES)];
        $provider=['type'=>'string','enum'=>['facebook','linkedin','linkedin_member']];
        $specs=[
            'bambodia_social_destinations_list'=>['List connected, authorized Facebook and LinkedIn destinations without credentials.',['provider'=>$provider,'limit'=>$limit,'page'=>$page],[]],
            'bambodia_social_posts_list'=>['List your own social media posts and current statuses.',['status'=>$status,'limit'=>$limit,'page'=>$page],[]],
            'bambodia_social_post_get'=>['Inspect your own post, safe destination summaries and publication status.',['post_id'=>$id],['post_id']],
            'bambodia_social_draft_create'=>['Create an unpublished draft only.',['body'=>$body,'destination_ids'=>$ids,'media_public_ids'=>$media,'idempotency_key'=>$key],['body','idempotency_key']],
            'bambodia_social_draft_update'=>['Update an unchanged unpublished draft only; omitted destinations and media are retained.',['post_id'=>$id,'version'=>$version,'body'=>$body,'destination_ids'=>$ids,'media_public_ids'=>$media,'idempotency_key'=>$key],['post_id','version','body','idempotency_key']],
            'bambodia_social_schedule_preview'=>['Preview future draft scheduling or an owned scheduled post change without mutation or provider calls. Supply items or change, never both.',['items'=>$items,'change'=>$change],[]],
            'bambodia_social_schedule'=>['Schedule one explicitly approved future post; never publish now.',['post_id'=>$id,'version'=>$version,'scheduled_at'=>$date,'approval_ref'=>$approval,'idempotency_key'=>$key],['post_id','version','scheduled_at','approval_ref','idempotency_key']],
            'bambodia_social_bulk_schedule'=>['Schedule 2 to 30 explicitly approved future drafts atomically.',['items'=>array_replace($items,['minItems'=>2]),'approval_ref'=>$approval,'idempotency_key'=>$key],['items','approval_ref','idempotency_key']],
            'bambodia_social_reschedule'=>['Change an approved, unclaimed future publication batch.',['post_id'=>$id,'scheduled_at'=>$date,'approval_ref'=>$approval,'idempotency_key'=>$key],['post_id','scheduled_at','approval_ref','idempotency_key']],
            'bambodia_social_cancel_schedule'=>['Cancel an approved, unclaimed future publication batch without deleting content.',['post_id'=>$id,'approval_ref'=>$approval,'idempotency_key'=>$key],['post_id','approval_ref','idempotency_key']],
        ];
        $out=[];
        foreach($specs as $name=>[$description,$properties,$required]){
            $read=in_array($name,[...self::READ,...self::PREVIEW],true);
            $schema=self::schema($properties,$required);
            if($name==='bambodia_social_schedule_preview')$schema['oneOf']=[['required'=>['items']],['required'=>['change']]];
            $out[]=['name'=>$name,'description'=>$description,'inputSchema'=>$schema,
                'annotations'=>['readOnlyHint'=>$read,'destructiveHint'=>!$read && !str_ends_with($name,'draft_create'),'idempotentHint'=>$read,'openWorldHint'=>in_array($name,['bambodia_social_schedule','bambodia_social_bulk_schedule','bambodia_social_reschedule','bambodia_social_cancel_schedule'],true)]];
        }
        return $out;
    }

    public static function readDefinitions(): array
    {
        return array_values(array_filter(self::definitions(),fn($d)=>in_array($d['name'],self::READ,true)));
    }

    private static function schema(array $properties,array $required): array
    {
        return ['type'=>'object','properties'=>$properties,'required'=>$required,'additionalProperties'=>false];
    }
}
