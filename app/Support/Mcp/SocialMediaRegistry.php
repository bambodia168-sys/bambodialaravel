<?php

namespace App\Support\Mcp;

use App\Models\User;
use App\Support\UserManagementAccess;
use Illuminate\Validation\ValidationException;

/** Additive discovery and dispatch boundary. Never issues a grant or approves a post. */
final class SocialMediaRegistry
{
    public static function known(string $name): bool
    {
        return in_array($name,[...SocialMediaToolContracts::READ,...SocialMediaToolContracts::PREVIEW,...SocialMediaToolContracts::WRITE],true);
    }

    private function actor(User $owner,bool $mayRead): ?User
    {
        if(!$mayRead||config('mcp.production_enabled')!==true||config('mcp_social.registry_enabled')!==true
            ||config('mcp_social.read_enabled')!==true||config('social_media.enabled')!==true)return null;
        $fresh=User::query()->find($owner->id);
        return $fresh&&$fresh->role==='super_admin'&&UserManagementAccess::allows($fresh,'social_media_manager')?$fresh:null;
    }

    private function available(string $name,User $actor,bool $mayWrite): bool
    {
        if(in_array($name,SocialMediaToolContracts::READ,true))return true;
        $preview=config('mcp_social.preview_enabled')===true;
        $approval=config('mcp_social.approval_enabled')===true;
        $nativeSchedule=config('social_media.live_publishing_enabled')===true&&config('social_media.scheduled_publishing_enabled')===true;
        $changes=config('mcp_social.change_enabled')===true&&$approval;
        $canPublish=UserManagementAccess::allows($actor,'social_media_publish');
        if($name==='bambodia_social_schedule_preview')return $canPublish&&$preview&&($nativeSchedule||$changes);
        if(!$mayWrite||config('mcp.production_writes_enabled')!==true)return false;
        if(in_array($name,SocialMediaDraftTools::TOOLS,true))return config('mcp_social.draft_enabled')===true;
        if(in_array($name,SocialMediaScheduleTools::TOOLS,true))return $canPublish&&$preview&&$approval&&$nativeSchedule&&config('mcp_social.schedule_enabled')===true;
        if($name==='bambodia_social_cancel_schedule')return $canPublish&&$preview&&$changes;
        if($name==='bambodia_social_reschedule')return $canPublish&&$preview&&$changes&&$nativeSchedule;
        return false;
    }

    public function definitions(User $owner,bool $mayRead,bool $mayWrite): array
    {
        $actor=$this->actor($owner,$mayRead);
        if(!$actor)return [];
        $out=[];
        foreach(SocialMediaToolContracts::definitions() as $definition){
            $name=$definition['name'];
            if(!$this->available($name,$actor,$mayWrite))continue;
            $scopes=in_array($name,SocialMediaToolContracts::WRITE,true)?['mcp:use','mcp.write']:['mcp:use'];
            $definition['securitySchemes']=[['type'=>'oauth2','scopes'=>$scopes]];
            $definition['_meta']=['securitySchemes'=>$definition['securitySchemes']];
            $out[]=$definition;
        }
        return $out;
    }

    public function call(string $name,array $args,User $owner,bool $mayRead,bool $mayWrite): array
    {
        $actor=$this->actor($owner,$mayRead);
        if(!$actor||!self::known($name)||!$this->available($name,$actor,$mayWrite))
            throw ValidationException::withMessages(['access'=>'Social media tool is unavailable or not authorized.']);
        if(in_array($name,SocialMediaToolContracts::READ,true))return app(SocialMediaReadTools::class)->call($name,$args,$actor,$mayRead);
        if($name==='bambodia_social_schedule_preview')return app(SocialMediaSchedulePreview::class)->preview($args,$actor,$mayRead);
        if(in_array($name,SocialMediaDraftTools::TOOLS,true))return app(SocialMediaDraftTools::class)->call($name,$args,$actor,$mayWrite);
        if(in_array($name,SocialMediaScheduleTools::TOOLS,true))return app(SocialMediaScheduleTools::class)->call($name,$args,$actor,$mayWrite);
        return app(SocialMediaScheduleChangeTools::class)->call($name,$args,$actor,$mayWrite);
    }
}
